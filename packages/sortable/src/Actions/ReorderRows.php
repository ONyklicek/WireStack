<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Support\RowLock;
use NyonCode\WireSortable\Support\OrderWriter;

/**
 * Write a row drop: the dragged rows, in their new visual order, back into the
 * order column.
 *
 * **The dragged rows exchange the slots they already hold.** Their current
 * order values, sorted ascending, are handed back out in the new sequence, so a
 * row the drop did not include — hidden by a search, by a filter, or sitting on
 * another page — keeps its position. That is what makes a narrowed list safe to
 * drag, and what lets the client send the moved slice rather than the table.
 *
 * **Unless those values are not slots.** A null, a value two dragged rows share,
 * or a value a row outside the slice also holds gives nothing to redistribute:
 * handing it out again either fails outright or leaves a tie that the database
 * breaks some other way than the user dropped. Then the whole scoped set is
 * renumbered `1..n` in the order it is shown — by the order column, then by key —
 * with the dragged rows placed into the positions they occupied between them.
 * Every other row keeps its place relative to the rest. The slice's own `1..n`
 * is never written on its own: for a slice in the middle of the table, that
 * stamped the top of the table's positions onto rows that are not at the top.
 *
 * Everything runs in one transaction, and the slots are read inside it with a
 * row lock, so two drops landing at once cannot both redistribute the same
 * values.
 */
final class ReorderRows
{
    public function __construct(private readonly OrderWriter $writer) {}

    /**
     * @param  Builder<Model>  $scope  The table's base query — the only rows a drop may touch.
     * @param  array<int, int|string>  $keys  The dragged keys, in their new visual order, each once.
     */
    public function execute(Builder $scope, string $orderColumn, string $primaryKey, array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $scope->getModel()->getConnection()->transaction(function () use ($scope, $orderColumn, $primaryKey, $keys): void {
            // RowLock: the table's query may carry a relation's outer join,
            // over which PostgreSQL refuses a plain FOR UPDATE.
            $existing = RowLock::forUpdate((clone $scope)->reorder()->whereIn($primaryKey, $keys))
                ->pluck($orderColumn, $primaryKey);

            // The dragged keys that survived the scope, still in their new
            // visual order. A key outside the scope brings no slot with it.
            $targets = array_values(array_filter($keys, fn (int|string $key): bool => $existing->has($key)));

            if ($targets === []) {
                return;
            }

            $slots = array_map(fn (int|string $key): mixed => $existing->get($key), $targets);

            $writes = $this->ownSlots($scope, $orderColumn, $slots)
                ? $this->redistribute($targets, $slots, $existing->all())
                : $this->renumber($scope, $orderColumn, $primaryKey, $targets);

            $this->writer->write($scope, $orderColumn, $primaryKey, $writes);
        });
    }

    /**
     * Whether the dragged rows' values are theirs alone to hand out: none null,
     * none repeated, and none also held by a row outside the drag.
     *
     * @param  Builder<Model>  $scope
     * @param  array<int, mixed>  $slots
     */
    private function ownSlots(Builder $scope, string $orderColumn, array $slots): bool
    {
        if (in_array(null, $slots, true) || count(array_unique($slots)) !== count($slots)) {
            return false;
        }

        // reorder(): an aggregate over an ordered query is an error on
        // PostgreSQL, and the table's base query may carry a default sort.
        return (clone $scope)->reorder()->whereIn($orderColumn, $slots)->count() === count($slots);
    }

    /**
     * @param  array<int, int|string>  $targets
     * @param  array<int, mixed>  $slots
     * @param  array<array-key, mixed>  $current
     * @return array<array-key, int|string> key => new order value, changed rows only
     */
    private function redistribute(array $targets, array $slots, array $current): array
    {
        sort($slots);

        $writes = [];

        foreach ($targets as $i => $key) {
            if ($current[$key] != $slots[$i]) {
                $writes[$key] = $slots[$i];
            }
        }

        return $writes;
    }

    /**
     * Renumber the whole scoped set `1..n` in the order it is shown, with the
     * dragged rows put into the positions they held between them.
     *
     * @param  Builder<Model>  $scope
     * @param  array<int, int|string>  $targets
     * @return array<array-key, int> key => new order value, changed rows only
     */
    private function renumber(Builder $scope, string $orderColumn, string $primaryKey, array $targets): array
    {
        $current = RowLock::forUpdate((clone $scope)->reorder($orderColumn)->orderBy($primaryKey))
            ->pluck($orderColumn, $primaryKey)
            ->all();

        $dragged = array_flip(array_map('strval', $targets));
        $queue = $targets;
        $writes = [];
        $position = 0;

        foreach ($current as $key => $value) {
            $position++;

            if (isset($dragged[(string) $key])) {
                $key = array_shift($queue);
                $value = $current[$key];
            }

            if ($value === null || (int) $value !== $position) {
                $writes[$key] = $position;
            }
        }

        return $writes;
    }
}
