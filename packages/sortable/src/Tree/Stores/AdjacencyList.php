<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Tree\Stores;

use NyonCode\WireSortable\Contracts\MovesTreeNodes;
use NyonCode\WireSortable\Support\OrderWriter;
use NyonCode\WireSortable\Tree\TreeMove;

/**
 * The default tree store: a parent column and an order column.
 *
 * The node takes its new parent and its place; the siblings it joins are
 * numbered `1..n` around it and, when it changed parent, the siblings it left
 * close the gap the same way — so every sibling list stays contiguous whatever
 * it held before, and gaps or ties written by something else are repaired the
 * first time that list is touched. Only rows whose number changes are written.
 *
 * The node is `save()`d, so its own events fire — the place an application
 * recomputes a page's URL when its parent changes. The siblings go out in one
 * statement, or one `save()` apiece when something listens to the model's saves
 * ({@see OrderWriter::writeSiblings()}).
 */
final class AdjacencyList implements MovesTreeNodes
{
    public function __construct(private readonly OrderWriter $writer) {}

    public function move(TreeMove $move): void
    {
        $tree = $move->tree;
        $record = $move->record;
        $column = $tree->getOrderColumn();
        $scope = $tree->getQuery();

        $touched = [...$move->siblings, ...$move->previousSiblings];

        /** @var array<array-key, mixed> $current key => order value */
        $current = (clone $scope)->reorder()
            ->whereKey($touched)
            ->pluck($column, $record->getKeyName())
            ->all();

        $writes = [];

        foreach ([$move->siblings, $move->previousSiblings] as $list) {
            foreach ($list as $index => $key) {
                $position = $index + 1;

                if ($key === (string) $record->getKey()) {
                    $record->setAttribute($column, $position);

                    continue;
                }

                $value = $current[$key] ?? null;

                if ($value === null || (int) $value !== $position) {
                    $writes[$key] = $position;
                }
            }
        }

        $record->setAttribute($tree->getParentColumn(), $move->parent?->getKey());
        $record->save();

        $this->writer->writeSiblings($scope, $record, $column, $writes);
    }
}
