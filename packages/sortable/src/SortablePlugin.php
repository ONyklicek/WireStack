<?php

declare(strict_types=1);

namespace NyonCode\WireSortable;

use NyonCode\WireCore\Core\Plugin\Contracts\HasDependencies;
use NyonCode\WireCore\Core\Plugin\Contracts\Plugin;
use NyonCode\WireCore\Core\Plugin\Hooks\TableComposingPayload;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireTable\Table;

/**
 * Plugin for reorderable tables.
 *
 * Two hooks:
 *
 * - `table.composing` puts the columns into the order the user saved, on every
 *   build of the table — including the data region's, which renders as an island
 *   on its own and never passes through the wrapper view.
 * - `table.querying` forces ordering by the order column while the table is in
 *   reorder mode.
 */
class SortablePlugin implements HasDependencies, Plugin
{
    public function getId(): string
    {
        return 'sortable';
    }

    /**
     * @return array<int, string>
     */
    public function dependencies(): array
    {
        return [];
    }

    public function register(PluginManager $manager): void
    {
        $manager->hook(Hook::TableComposing, function (TableComposingPayload $payload): void {
            $host = $payload->target?->host;
            $table = $payload->table;

            if (
                ! $table instanceof Table
                || ! is_object($host)
                || ! method_exists($host, 'applyReorderableColumnOrder')
                || ! ($table instanceof SortableTable || Table::hasMacro('isColumnReorderable'))
                || ! $table->isColumnReorderable()
            ) {
                return;
            }

            $payload->columns = $host->applyReorderableColumnOrder($payload->columns);
        });

        $manager->hook('table.querying', function (array $payload) {
            $table = $payload['table'] ?? null;

            if (! $table instanceof Table) {
                return $payload;
            }

            $hasMethod = $table instanceof SortableTable || Table::hasMacro('isReorderable');

            if (! $hasMethod || ! $table->isReorderable()) {
                return $payload;
            }

            // Check if the component is in reorder mode
            $component = $table->getLivewireComponent();

            if ($component !== null && method_exists($component, 'isTableReordering') && $component->isTableReordering()) {
                $payload['force_sort_column'] = $table->getOrderColumn();
                $payload['force_sort_direction'] = 'asc';
            }

            return $payload;
        });
    }

    public function boot(PluginManager $manager): void
    {
        //
    }
}
