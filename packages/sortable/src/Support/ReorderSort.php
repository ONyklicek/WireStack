<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Support;

use NyonCode\WireSortable\SortableTable;
use NyonCode\WireTable\Table;

/**
 * Which column reorder mode forces the list into — the one answer to it.
 *
 * Reorder mode orders the list by the order column and nothing else: the
 * sequence on screen is the sequence a drop writes back. Two places apply that,
 * for two different fetches — `SortablePlugin` on the planner's sort, which is
 * what a paginated reorder list reads, and `WithSortable::interceptTableRecords()`
 * on the unpaginated fetch it takes over, after grouping has had its say — and
 * they used to decide it separately, each with its own reading of "is this table
 * being reordered". They now both ask here.
 */
final class ReorderSort
{
    /**
     * The order column, when the table is reorderable and its host is in
     * reorder mode; null otherwise.
     */
    public static function column(Table $table, ?object $host): ?string
    {
        // A plain Table only knows reordering once the provider's macros exist.
        $knowsReordering = $table instanceof SortableTable || Table::hasMacro('isReorderable');

        if (! $knowsReordering || ! $table->isReorderable() || $host === null || ! method_exists($host, 'isTableReordering')) {
            return null;
        }

        return $host->isTableReordering() ? $table->getOrderColumn() : null;
    }
}
