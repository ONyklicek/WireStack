<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireTable\Columns\Column;

/**
 * What the table knows about its whole filtered set — how many rows it holds,
 * and the footer's totals over them — read once per render.
 *
 * Both are aggregates over the same FROM and WHERE, and a render of a paginated
 * table with totals asked the database for them separately: a COUNT for the
 * paginator, a SUM/AVG/… batch for the footer, and a third COUNT when "every
 * matching row" was selected. Each is a pass over the filtered set — on a
 * table without an index to answer the COUNT, two full scans where one does.
 * Here the first reader that needs both runs them as one statement, and every
 * later reader in the request takes the answer from the memo.
 *
 * **Keyed by the query.** A filter, a search or a scope that changes the set
 * changes the SQL or its bindings, and a memo for another query is never
 * served: it is simply replaced. The ORDER BY is left out of the key, because
 * no aggregate here depends on it.
 *
 * **Forgotten on a write.** A write leaves the SQL as it was and the answer
 * stale, so the host forgets the memo wherever it drops its records — see
 * `WithTable::forgetResultSetStats()`.
 *
 * **One statement only where it is the same answer.** The COUNT folded into
 * the totals' SELECT is `COUNT(*)` over the same rows, which is the
 * paginator's own count exactly when nothing collapses or repeats a row: no
 * GROUP BY, HAVING, DISTINCT, UNION, LIMIT or OFFSET. Anything else counts the
 * way the paginator always has, and the totals run on their own.
 *
 * **Totals only when they are drawn.** Folding the totals into a COUNT that
 * would otherwise run alone is a pass the request did not need wherever the
 * footer is not drawn — a poll tick that finds nothing changed reads the page
 * and draws nothing. The caller says whether this render draws them.
 */
final class ResultSetStats
{
    private ?string $key = null;

    private ?int $total = null;

    /** @var array<string, array<int, mixed>>|null */
    private ?array $aggregates = null;

    public function __construct(private readonly SummaryBatch $batch) {}

    /**
     * How many rows the query matches — the paginator's count.
     *
     * @param  Builder<Model>  $query
     * @param  array<int, Column>  $columns  The footer's columns, read only when `$withTotals`.
     * @param  bool  $withTotals  This render draws the query-scope totals.
     */
    public function total(Builder $query, array $columns = [], bool $withTotals = false): int
    {
        $this->keyTo($query);

        if ($this->total !== null) {
            return $this->total;
        }

        if ($withTotals && $this->aggregates === null && self::countsInOneStatement($query)) {
            $this->readBoth($query, $columns);

            return (int) $this->total;
        }

        return $this->total = $query->toBase()->getCountForPagination();
    }

    /**
     * The footer's query-scope totals, as {@see SummaryBatch::compute()} returns
     * them.
     *
     * @param  Builder<Model>  $query
     * @param  array<int, Column>  $columns
     * @return array<string, array<int, mixed>>
     */
    public function aggregates(Builder $query, array $columns): array
    {
        $this->keyTo($query);

        if ($this->aggregates !== null) {
            return $this->aggregates;
        }

        if ($this->total === null && self::countsInOneStatement($query)) {
            $this->readBoth($query, $columns);

            return (array) $this->aggregates;
        }

        return $this->aggregates = $this->batch->compute($columns, $query, ['query']);
    }

    /** Drop what is known — the set may have changed under the same query. */
    public function forget(): void
    {
        $this->key = null;
        $this->total = null;
        $this->aggregates = null;
    }

    /**
     * Whether `COUNT(*)` beside the totals is the paginator's count.
     *
     * @param  Builder<Model>  $query
     */
    public static function countsInOneStatement(Builder $query): bool
    {
        $base = $query->getQuery();

        return ! $base->groups && ! $base->havings && ! $base->distinct
            && ! $base->unions && $base->limit === null && $base->offset === null;
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<int, Column>  $columns
     */
    private function readBoth(Builder $query, array $columns): void
    {
        [$this->aggregates, $this->total] = $this->batch->computeWithCount($columns, $query);
    }

    /**
     * Point the memo at this query, forgetting it if it was another one's.
     *
     * @param  Builder<Model>  $query
     */
    private function keyTo(Builder $query): void
    {
        $base = (clone $query)->toBase();
        $base->reorder();

        $key = hash('xxh128', $base->toSql().serialize($base->getBindings()));

        if ($key !== $this->key) {
            $this->forget();
            $this->key = $key;
        }
    }
}
