<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Data;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Query\Expression;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use NyonCode\WireCore\Core\Capabilities\Capability;
use NyonCode\WireCore\Core\Capabilities\CapabilitySet;
use NyonCode\WireCore\Core\Data\DataSource;
use NyonCode\WireCore\Core\Data\EloquentRecord;
use NyonCode\WireCore\Core\Data\PagingMode;
use NyonCode\WireCore\Core\Data\PagingRequest;
use NyonCode\WireCore\Core\Data\RecordContract;
use NyonCode\WireCore\Core\Query\QueryPlan;

/**
 * The default data source: an Eloquent builder that has already been narrowed.
 *
 * **Why it lives in wire-table and not in core.** The contract is core's; this
 * is not. Everything `TableQueryService::buildQuery()` does after
 * `QueryExecutor::execute()` — the extra eager loads from
 * `Column::getEagerLoadRelations()`, `AggregateSubqueries`, the sub-row presence
 * subquery, `Column::applyFilter()` and the user's own sort/filter closures —
 * needs `Column` objects, and core may not see wire-table (ADR 0025, and the
 * package graph before it). Putting the source here keeps every one of those
 * steps exactly where it is, so the Eloquent path does not change at all.
 *
 * **It takes a built query, not a plan to build one.** That is deliberate for
 * V2.0.a: this owns the *list, count and change-token* half of the read path,
 * and `buildQuery()` stays the plan→builder step. `QueryPlan` still arrives on
 * every call, because that is what {@see capabilities()} is checked against and
 * what a non-Eloquent source will have to honour on its own.
 *
 * @see DataSource
 */
final class EloquentDataSource implements DataSource
{
    /**
     * @param  Builder<Model>  $query  A query already narrowed by TableQueryService.
     * @param  bool  $resolvesTrashed  Find a soft-deleted record by its key too. What a
     *                                 table that lists trashed records asks for: its
     *                                 restore button sits on a row the base query's
     *                                 soft-delete scope would never find again.
     */
    public function __construct(
        private readonly Builder $query,
        private readonly bool $resolvesTrashed = false,
    ) {}

    public function paginate(QueryPlan $plan, PagingRequest $paging): LengthAwarePaginator|PaginatorContract|CursorPaginator
    {
        $perPage = $paging->perPage;

        if ($paging->mode !== PagingMode::Cursor && $this->pagesByKeys()) {
            return $this->paginateByKeys($paging);
        }

        return match ($paging->mode) {
            PagingMode::Simple => $this->query->simplePaginate($perPage, ['*'], $paging->pageName, $paging->page),
            // The cursor is handed in rather than read from the request:
            // Livewire's pagination is page-based and has no cursor of its own.
            PagingMode::Cursor => $this->query->cursorPaginate($perPage, ['*'], $paging->pageName, $paging->cursor),
            PagingMode::LengthAware => $this->query->paginate($perPage, ['*'], $paging->pageName, $paging->page, $paging->total),
        };
    }

    /**
     * Whether the page is picked by key first and its rows loaded second.
     *
     * A rollup column (`counts()`, `sums()`…) is a correlated subquery in the
     * select list, and the database evaluates it for every row it walks past —
     * the skipped ones included. Page 2,000 of a table sorted by an unindexed
     * column paid four subqueries for each of 50,000 rows it then threw away:
     * 2.35 s for one page at 100k. Picking the 25 keys with the same WHERE and
     * ORDER BY and no select list, then loading those 25 rows, pays them 25
     * times.
     *
     * Only where the two answers are provably the same rows in the same order:
     * the ORDER BY is a total order (it ends on the qualified primary key, as
     * the table's own tie-break does) over plain qualified columns of the base
     * table — never a select alias, a raw expression or a subquery, which the
     * key query would not have — and nothing changes what a row is: no join,
     * group, having, distinct, union, lock, limit or offset. Anything else pages
     * as it always did.
     */
    private function pagesByKeys(): bool
    {
        $base = $this->query->getQuery();

        $rollups = array_filter($base->columns ?? [], fn (mixed $column): bool => $column instanceof Expression);

        if ($rollups === []
            || $base->joins || $base->groups || $base->havings || $base->distinct
            || $base->unions || $base->lock !== null
            || $base->limit !== null || $base->offset !== null
            || $base->orders === null || $base->orders === []) {
            return false;
        }

        $model = $this->query->getModel();
        $prefix = $model->getTable().'.';

        foreach ($base->orders as $order) {
            if (! isset($order['column']) || ! is_string($order['column']) || ! str_starts_with($order['column'], $prefix)) {
                return false;
            }
        }

        // The last ORDER BY being the key is what makes the order total.
        $last = end($base->orders);

        return $last['column'] === $model->getQualifiedKeyName();
    }

    /**
     * The page by key: the same paginator Eloquent builds, with its count and
     * its page computed on a query that selects only the key.
     *
     * @return LengthAwarePaginator<int, Model>|PaginatorContract<int, Model>
     */
    private function paginateByKeys(PagingRequest $paging): LengthAwarePaginator|PaginatorContract
    {
        $model = $this->query->getModel();
        $key = $model->getQualifiedKeyName();

        $keys = (clone $this->query)->setEagerLoads([])->select($key);
        $rowsQuery = clone $this->query;

        // The builder is left where Eloquent's own paginate leaves it.
        $current = $paging->page ?: Paginator::resolveCurrentPage($paging->pageName);

        if ($paging->mode === PagingMode::Simple) {
            $page = $keys->simplePaginate($paging->perPage, ['*'], $paging->pageName, $paging->page);
            $this->query->offset(($current - 1) * $paging->perPage)->limit($paging->perPage + 1);
        } else {
            $page = $keys->paginate($paging->perPage, ['*'], $paging->pageName, $paging->page, $paging->total);

            if ($page->total() > 0) {
                $this->query->forPage($current, $paging->perPage);
            }
        }

        $pageKeys = array_map(fn (Model $row): mixed => $row->getKey(), $page->items());

        $rows = $pageKeys === []
            ? $model->newCollection()
            : $rowsQuery->whereIn($key, $pageKeys)->get();

        return $page->setCollection($rows);
    }

    /**
     * @return Collection<int, mixed>
     */
    public function get(QueryPlan $plan): Collection
    {
        return $this->query->get();
    }

    /**
     * Every row once, in the query's order — see {@see OrderedChunks} for why
     * that is not what `chunkById()` gives a sorted query.
     *
     * @param  callable(Collection<int, mixed>): mixed  $callback
     */
    public function chunk(QueryPlan $plan, int $size, callable $callback): void
    {
        app(OrderedChunks::class)->each($this->query, $size, $callback);
    }

    public function count(QueryPlan $plan): int
    {
        return $this->query->count();
    }

    public function resolveRecord(int|string $key): ?RecordContract
    {
        $model = $this->keyedQuery()->find($key);

        return $model === null ? null : new EloquentRecord($model);
    }

    /**
     * The base query a key is looked up in, with the soft-delete scope lifted
     * when this source was asked to find trashed records.
     *
     * @return Builder<Model>
     */
    private function keyedQuery(): Builder
    {
        $query = clone $this->query;

        return $this->resolvesTrashed ? $query->withoutGlobalScope(SoftDeletingScope::class) : $query;
    }

    /**
     * @param  array<int, int|string>  $keys
     * @return Collection<int, covariant RecordContract>
     */
    public function resolveRecords(array $keys): Collection
    {
        if ($keys === []) {
            // Not merely an optimisation: whereIn() with an empty list is
            // `where 0 = 1` on some grammars and a syntax error on others.
            return new Collection;
        }

        $query = $this->keyedQuery();
        $model = $query->getModel();

        // Qualified, because a selection over a joined query is the ordinary
        // case and both tables commonly have an `id`. Applied as a statement
        // rather than chained, so the builder keeps its Eloquent type.
        $query->whereIn($model->qualifyColumn($model->getKeyName()), $keys);

        return $query->get()
            ->map(fn (Model $record): RecordContract => new EloquentRecord($record))
            ->values();
    }

    /**
     * Everything an Eloquent builder can be asked for.
     *
     * Flat and unconditional on purpose. A source that narrows this — a
     * collection, an API — is the reason the set exists, and the engine refusing
     * an undeclared aspect is only meaningful if the default source declares the
     * full range to refuse against.
     */
    public function capabilities(): CapabilitySet
    {
        return new CapabilitySet(
            Capability::Searchable,
            Capability::Sortable,
            Capability::Filterable,
            Capability::Aggregateable,
            Capability::SqlExpression,
            Capability::Joinable,
            Capability::Paginable,
            Capability::SubRows,
            Capability::ChangeToken,
        );
    }

    /**
     * The data half of change detection: how many rows match, and the newest
     * timestamp among them.
     *
     * Extracted from `WithTable::computePollChecksum()` rather than rewritten
     * beside it — every guard below is one that method already had, and a
     * reimplementation lost two of them before this was caught. `null` means
     * the source cannot answer cheaply, which is a real answer: the caller
     * compares rows itself.
     *
     * Deliberately *not* the whole token the table polls on. `WithTable` appends
     * a write generation counter, which is a fact about the application — writes
     * this process made and has not yet seen come back — and no data source can
     * answer for that. `updated_at` is stored to the second, so an edit landing
     * in the same second as the tick that took the last token is otherwise
     * invisible for good, not merely late.
     */
    public function changeToken(QueryPlan $plan): ?string
    {
        $query = clone $this->query;
        // The ordering is irrelevant to an aggregate and only costs a sort.
        // Called as a statement, not chained: reorder() forwards to the base
        // query builder, so chaining loses the Eloquent builder's type.
        $query->reorder();

        $model = $query->getModel();

        if (! $model->usesTimestamps() || $model->getUpdatedAtColumn() === null) {
            return null;
        }

        // Qualified before it is wrapped: once a column sorts or filters through
        // a relation the query carries a join, and two tables both having
        // updated_at is the ordinary case, not the exotic one.
        $updatedAt = $query->getQuery()->getGrammar()->wrap(
            $query->qualifyColumn($model->getUpdatedAtColumn()),
        );

        $base = $query->toBase();
        // Whatever the caller selected is not what an aggregate selects.
        $base->select([]);
        $base->selectRaw("COUNT(*) as wt_count, MAX({$updatedAt}) as wt_max");

        $row = $base->first();

        // Defensive only: an aggregate select with no GROUP BY always comes back
        // with a row — an empty table answers `0|`, not nothing — so this arm is
        // unreachable through Eloquent and exists for a driver that disagrees.
        // @codeCoverageIgnoreStart
        if ($row === null) {
            return null;
        }
        // @codeCoverageIgnoreEnd

        return ($row->wt_count ?? 0).'|'.($row->wt_max ?? '');
    }
}
