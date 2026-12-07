<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Drawer\Utils;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Support\ServerOnlyCallGuard;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * Livewire answers a browser call to every public method a component or one of
 * its traits defines. A table host is public for two audiences — the browser,
 * and PHP (the views, the jobs, the test macros, the application's own wire
 * methods) — and only the first may be answered over the wire. Everything else
 * carries #[ServerOnly].
 *
 * So this file is the list of what a browser may call on a table, and a new
 * public method fails here until someone decides which audience it is for.
 * Mark it #[ServerOnly], or add it below with the view or script that calls it.
 */
class WcsHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table;
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

/**
 * The methods this package defines that the browser calls — each one through a
 * view's wire:click, a script's $wire, or a click resolver's string.
 *
 * @return list<string>
 */
function wcsTableOwned(): array
{
    return [
        // filters, search, sort, columns, views
        'applyTableFilters', 'resetTableFilters', 'removeTableFilter', 'resetColumnFilters',
        'removeColumnFilter', 'filterByCellValue', 'queryBuilderAddGroup', 'queryBuilderAddRule',
        'queryBuilderRemove', 'sortTable', 'toggleColumn', 'resetColumns', 'toggleColumnPin',
        'resizeTableColumn', 'saveTableView', 'applyTableView', 'deleteTableView',
        // paging, loading, polling
        'setPage', 'setTableCursor', 'loadTable', 'refreshTable', 'refreshRow', 'invalidateTable',
        'pauseTablePolling', 'resumeTablePolling', 'toggleTablePolling',
        // groups, summaries, sub-rows
        'toggleGroup', 'setSummaryScope', 'toggleRowExpansion', 'toggleAllRowExpansion',
        'expandAllRows', 'collapseAllRows', 'setSubRowsExpandAll', 'showAllSubRows',
        'sortSubRows', 'resetSubRowFilters',
        // selection (the checkbox script writes state; these are its server-side twins)
        'toggleRecordSelection', 'selectAllRecords', 'deselectPageRecords', 'deselectAllRecords',
        'selectAllMatchingRecords', 'selectOnlyPageRecords', 'resetSelectionScope',
        // actions and their modals
        'executeTableAction', 'executeBulkAction', 'executeHeaderAction', 'openActionModal',
        'openBulkActionModal', 'openHeaderActionModal', 'submitActionModal', 'closeActionModal',
        'submitHaltModal', 'closeHaltModal', 'undoTableAction',
        // cells
        'updateTableCell', 'validateTableCell', 'fillTableCells',
        // exports — a documented wire:click target, guarded by the ExportAction
        'exportTable',
    ];
}

/**
 * What the table inherits from the engines it is built on (wire-core's action
 * engine and partial renderer, wire-forms' field endpoints, Livewire's paginator
 * and uploads). Their owners classify them; this list only has to keep up.
 *
 * @return list<string>
 */
function wcsInherited(): array
{
    return [
        '_finishUpload', '_removeUpload', '_startUpload', '_uploadErrored',
        'getPage', 'gotoPage', 'nextPage', 'previousPage', 'resetPage', 'queryStringHandlesPagination',
        'actionStackDepth', 'callInfolistAction', 'callModalFooterAction', 'cancelParentActions',
        'getActionModalData', 'getActionModalFormInstance', 'getActionModalFormInstanceForDepth',
        'getActionModalContent', 'getActionModalInfolistInstance', 'getHaltModalFormInstance', 'getMountedActionModals',
        'getMountedActionStepIndex', 'isActionModalVisible', 'nextActionModalStep',
        'prevActionModalStep', 'replaceMountedAction', 'coverUpdatesWithPartials', 'renderPartial',
        'addBuilderItem', 'addRepeaterItem', 'cloneRepeaterItem', 'moveRepeaterItem',
        'removeRepeaterItem', 'reorderRepeaterItems', 'callFieldAction', 'searchEditorMentions',
        'searchSelectOptions', 'removeUploadedFile', 'mountCreateOption', 'mountEditOption', 'createSelectOption', 'updateSelectOption',
        'unmountCreateOption', 'unmountEditOption', 'validateWizardStep',
    ];
}

/**
 * The public methods a wire call could reach: Livewire's own list, less what
 * Livewire itself refuses (lifecycle hooks) and what #[ServerOnly] refuses.
 *
 * @return list<string>
 */
function wcsReachable(Component $host): array
{
    $lifecycle = ['mount', 'boot', 'booted', 'exception', 'hydrate*', 'dehydrate*', 'updating*', 'updated*', 'rendering', 'rendered', 'scriptSrc', 'render', 'table'];

    foreach (class_uses_recursive($host) as $trait) {
        $lifecycle[] = 'mount'.class_basename($trait);
        $lifecycle[] = 'boot'.class_basename($trait);
        $lifecycle[] = 'booted'.class_basename($trait);
    }

    $reachable = array_filter(
        Utils::getPublicMethodsDefinedBySubClass($host),
        fn (string $method): bool => ! str($method)->is($lifecycle) && ! ServerOnlyCallGuard::isServerOnly($host, $method),
    );

    sort($reachable);

    return array_values(array_unique($reachable));
}

it('answers the browser only for methods someone decided it may call', function () {
    $unclassified = array_values(array_diff(wcsReachable(new WcsHost), wcsTableOwned(), wcsInherited()));

    expect($unclassified)->toBe([], 'Classify each: mark it #[ServerOnly], or allow it in this test.');
});

it('keeps no stale entry for a table method the browser can no longer reach', function () {
    expect(array_values(array_diff(wcsTableOwned(), wcsReachable(new WcsHost))))->toBe([]);
});

it('refuses the debugging helpers and the data getters over the wire', function (string $method, array $params) {
    expect(fn () => Livewire::test(WcsHost::class)->call($method, ...$params))
        ->toThrow(MethodNotFoundException::class);
})->with([
    'raw SQL' => ['getTableRawSql', []],
    'SQL' => ['getTableSql', []],
    'database columns' => ['getTableDatabaseColumns', []],
    'database column info' => ['getTableDatabaseColumnsInfo', []],
    'dump query' => ['dumpTableQuery', []],
    'a record by key' => ['getRecord', [1]],
    'records by key' => ['resolveRecordsByKey', [[1]]],
    'the page of records' => ['getTableRecords', []],
    'the selection' => ['getSelectedRecords', []],
    'row action with data' => ['executeTableActionWithData', ['1', 'edit', [], true]],
    'bulk action with data' => ['executeBulkActionWithData', ['delete', [], true]],
    'header action with data' => ['executeHeaderActionWithData', ['create', [], true]],
    'queued export' => ['queueTableExport', ['csv', 'public']],
    'import from a path' => ['importTable', ['/etc/passwd']],
    'queued import' => ['queueTableImport', ['x.csv', 'local']],
]);
