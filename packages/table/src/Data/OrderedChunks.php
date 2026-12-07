<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Data;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Reads an Eloquent query in chunks — every row once, in the query's own order.
 *
 * `chunkById()` moves a cursor by key, which is only a correct way to read a
 * query that is *ordered* by key: over a query sorted by anything else the rows
 * arrive in one order and the cursor advances in another, and rows are skipped
 * and repeated with no error (2 500 rows sorted by name came out as 2 406, only
 * 1 373 of them distinct). Offset paging keeps the order but shifts under a
 * callback that writes to the rows it is reading, which a bulk action does.
 *
 * So a sorted query is read in two steps: its keys first, in its order, then
 * those keys a chunk at a time — a fixed list no write can move. An unsorted
 * query keeps the cursor by key, which is the order it then has anyway. A query
 * whose rows are not records (DISTINCT, GROUP BY, a UNION) has no key to list,
 * and falls back to offset paging over its order.
 */
final class OrderedChunks
{
    /** The alias the key is read under, clear of anything a table selects. */
    private const KEY_ALIAS = '__wire_chunk_key';

    /**
     * @param  Builder<Model>  $query
     * @param  callable(Collection<int, Model>): mixed  $callback
     */
    public function each(Builder $query, int $size, callable $callback): void
    {
        $model = $query->getModel();
        $base = $query->getQuery();

        if (($base->orders ?? []) === []) {
            // Qualified: a relation-sorted or -filtered query carries a join, and
            // both tables commonly have an `id`.
            $query->chunkById($size, $callback, $model->getQualifiedKeyName(), $model->getKeyName());

            return;
        }

        if (! $this->rowsAreRecords($base)) {
            $query->chunk($size, $callback);

            return;
        }

        foreach (array_chunk($this->orderedKeys($query), max(1, $size)) as $keys) {
            $callback($this->fetch($query, $keys));
        }
    }

    private function rowsAreRecords(\Illuminate\Database\Query\Builder $base): bool
    {
        return ($base->groups ?? []) === [] && $base->distinct === false && ($base->unions ?? []) === [];
    }

    /**
     * The query's keys in the query's order, each once.
     *
     * The select keeps its expressions — a sort by an aggregate names the alias
     * a subquery selects, and dropping the subquery would drop what it sorts
     * by — and loses only the plain columns, so what travels is a key per row
     * rather than a row.
     *
     * @param  Builder<Model>  $query
     * @return list<int|string>
     */
    private function orderedKeys(Builder $query): array
    {
        $base = (clone $query)->toBase();
        $expressions = array_values(array_filter(
            $base->columns ?? [],
            static fn (mixed $column): bool => $column instanceof Expression,
        ));

        $base->columns = null;
        $base->select([$query->getModel()->getQualifiedKeyName().' as '.self::KEY_ALIAS, ...$expressions]);

        $keys = [];

        foreach ($base->pluck(self::KEY_ALIAS) as $key) {
            // A to-many join repeats a row; the first place it appears is its place.
            $keys[(string) $key] ??= $key;
        }

        return array_values($keys);
    }

    /**
     * One chunk of records, back in the order their keys were listed.
     *
     * @param  Builder<Model>  $query
     * @param  list<int|string>  $keys
     * @return Collection<int, Model>
     */
    private function fetch(Builder $query, array $keys): Collection
    {
        $chunk = clone $query;
        $base = $chunk->getQuery();
        // The list already reflects any limit; within a chunk it would cut it.
        $base->limit = null;
        $base->offset = null;
        $chunk->whereIn($chunk->getModel()->getQualifiedKeyName(), $keys);

        $position = array_flip(array_map('strval', $keys));

        return $chunk->get()
            ->sortBy(static fn (Model $record): int => $position[(string) $record->getKey()])
            ->values();
    }
}
