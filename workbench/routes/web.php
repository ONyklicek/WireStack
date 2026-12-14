<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use NyonCode\WireCore\Core\Resources\Workspace;
use NyonCode\WireCore\Tours\TourLedger;
use Workbench\App\Http\Middleware\ScopeMediaByTenant;
use Workbench\App\Http\Middleware\SignInDemoUser;
use Workbench\App\Http\Middleware\UseBarNavigation;
use Workbench\App\Livewire\Dashboards\ShowOverview;
use Workbench\App\Livewire\Pages\MenuTree;
use Workbench\App\Livewire\Pages\MenuTreeCollapsed;
use Workbench\App\Livewire\Pages\MenuTreeReadOnly;
use Workbench\App\Livewire\Pages\TaskBoard;
use Workbench\App\Livewire\Previews\ActionPreview;
use Workbench\App\Livewire\Previews\AutosavePreview;
use Workbench\App\Livewire\Previews\CorePreview;
use Workbench\App\Livewire\Previews\FieldPreview;
use Workbench\App\Livewire\Previews\FormPreview;
use Workbench\App\Livewire\Previews\GestureLabPreview;
use Workbench\App\Livewire\Previews\InfolistPreview;
use Workbench\App\Livewire\Previews\LayoutPreview;
use Workbench\App\Livewire\Previews\ModalStackingPreview;
use Workbench\App\Livewire\Previews\PanelPreview;
use Workbench\App\Livewire\Previews\PerformanceGridPreview;
use Workbench\App\Livewire\Previews\SalesDashboardPreview;
use Workbench\App\Livewire\Previews\SchemaPreview;
use Workbench\App\Livewire\Previews\SortablePreview;
use Workbench\App\Livewire\Previews\SpaPlainPreview;
use Workbench\App\Livewire\Previews\SpaTablePreview;
use Workbench\App\Livewire\Previews\StatusColorsPreview;
use Workbench\App\Livewire\Previews\TablePreview;
use Workbench\App\Livewire\Previews\WidgetPreview;
use Workbench\App\Livewire\Resources\CreateInvoice;
use Workbench\App\Livewire\Resources\EditInvoice;
use Workbench\App\Livewire\Resources\EditInvoiceWithDraft;
use Workbench\App\Livewire\Resources\EditInvoiceWithPreview;
use Workbench\App\Livewire\Resources\ListDocuments;
use Workbench\App\Livewire\Resources\ListInvoices;
use Workbench\App\Livewire\Resources\ListTasks;
use Workbench\App\Livewire\Resources\ManageTeams;
use Workbench\App\Livewire\Resources\ViewInvoice;
use Workbench\App\Models\Document;
use Workbench\App\Models\Invoice;
use Workbench\App\Models\User as WorkbenchUser;
use Workbench\App\Providers\WorkbenchServiceProvider;

// The one-time code flows, as an application routes them (ADR 0037, 0041): the
// switches are on in WorkbenchServiceProvider, and this places the group, which
// routes the flows that are on — no provider registers any.
Route::wire('auth-codes');

// The icon sprite (`wire-core.icons.sprite`) for one browser at a time: a driver
// sets a raw `wire_sprite=1` cookie over CDP and gets every page — and every
// Livewire update it sends — with the sprite on, so it can compare the same page
// both ways. Read raw because EncryptCookies would refuse a cookie it did not
// encrypt, and here, because this file runs on every request.
if (($_COOKIE['wire_sprite'] ?? null) === '1') {
    config()->set('wire-core.icons.sprite', true);
}

// One source of truth for the preview surface: every entry below registers its
// own route *and* is listed on the /previews index. A new variant needs a line
// here and nothing else — the index cannot fall behind the routes again.
$screens = [
    'autosave' => ['title' => 'Wire Forms Autosave', 'subtitle' => 'A form that saves itself after typing stops, and refuses to overwrite a newer version.', 'component' => AutosavePreview::class, 'variant' => 'default'],
    'forms-overview' => ['title' => 'Wire Forms', 'subtitle' => 'Schema-driven form layout preview.', 'component' => FormPreview::class, 'variant' => 'overview'],
    'forms-tabs' => ['title' => 'Wire Forms Tabs', 'subtitle' => 'Tabbed form layout.', 'component' => FormPreview::class, 'variant' => 'tabs'],
    'forms-wizard' => ['title' => 'Wire Forms Wizard', 'subtitle' => 'Standalone multi-step wizard layout.', 'component' => FormPreview::class, 'variant' => 'wizard'],
    'forms-wizard-live' => ['title' => 'Wire Forms Wizard (Live)', 'subtitle' => 'Per-step validation, dynamic steps, live select with create-option.', 'component' => FormPreview::class, 'variant' => 'wizard-live'],
    'forms-option-wizard' => ['title' => 'Wire Forms Option Wizard', 'subtitle' => 'A wizard inside a create-option modal, its navigation handed to the modal footer.', 'component' => FormPreview::class, 'variant' => 'option-wizard'],
    'forms-repeater' => ['title' => 'Wire Forms Repeater', 'subtitle' => 'Focused nested repeater preview.', 'component' => FormPreview::class, 'variant' => 'repeater'],
    'forms-repeater-table' => ['title' => 'Wire Forms Repeater (table layout)', 'subtitle' => 'The same repeater laid out as rows under one header: one column per schema field, the per-cell label hidden.', 'component' => FormPreview::class, 'variant' => 'repeater-table'],
    'forms-repeater-controls' => ['title' => 'Wire Forms Repeater (row controls)', 'subtitle' => 'Named rows, duplication, keyboard moves, real drag-to-reorder, and only the last row open.', 'component' => FormPreview::class, 'variant' => 'repeater-controls'],
    'forms-builder-blocks' => ['title' => 'Wire Forms Builder — fields that ask the server', 'subtitle' => 'A searchable select inside a block, and a Builder nested in a block.', 'component' => FormPreview::class, 'variant' => 'builder-blocks'],
    'forms-builder' => ['title' => 'Wire Forms Builder', 'subtitle' => 'Heterogeneous content: every item picks its own block type from the add picker and is edited with that block\'s schema.', 'component' => FormPreview::class, 'variant' => 'builder'],
    'forms-enum-defaults' => ['title' => 'Wire Forms Enum Defaults', 'subtitle' => 'Create-mode defaults: an enum-instance default, a clearable enum select, and a numeric default.', 'component' => FormPreview::class, 'variant' => 'enum-defaults'],
    'forms-default-on-null' => ['title' => 'Wire Forms defaultOnNull', 'subtitle' => 'Edit mode with an all-null record: only ->defaultOnNull() fields resurrect their default; a plain default keeps the null.', 'component' => FormPreview::class, 'variant' => 'default-on-null'],
    'table-native-filters' => ['title' => 'Wire Table Native Filters', 'subtitle' => 'A select filter with ->nativeOnMobile(): its label points at the control each screen shows.', 'component' => TablePreview::class, 'variant' => 'native-filters'],
    'table-overview' => ['title' => 'Wire Table', 'subtitle' => 'Live table preview with search, filters, and actions.', 'component' => TablePreview::class, 'variant' => 'overview'],
    'table-record-actions' => ['title' => 'Wire Table Record Actions', 'subtitle' => 'Double-click a row to open it, right-click for the context menu — one delegated controller.', 'component' => TablePreview::class, 'variant' => 'record-actions'],
    'table-record-link' => ['title' => 'Wire Table Record Link', 'subtitle' => 'Every cell links to its record — a right-click on the text still opens the row menu, not the browser\'s link menu.', 'component' => TablePreview::class, 'variant' => 'record-link'],
    'table-record-actions-dual' => ['title' => 'Wire Table Record Actions (click + double-click)', 'subtitle' => 'Both gestures bound: a double-click must run only the double-click action, never the deferred single-click one.', 'component' => TablePreview::class, 'variant' => 'record-actions-dual'],
    'table-record-actions-keyboard' => ['title' => 'Wire Table Record Actions (keyboard)', 'subtitle' => 'Arrow-key navigation: ↑/↓ move the active row, Enter / Shift+Enter run the primary and secondary action, Space and Shift+↑/↓ select, Delete fires an onKey() binding.', 'component' => TablePreview::class, 'variant' => 'record-actions-keyboard'],
    'table-record-actions-lazy-menus' => ['title' => 'Wire Table Record Actions (lazy row menus)', 'subtitle' => 'The record-actions table with lazyRowMenus(): each row menu is put into the page the first time it opens.', 'component' => TablePreview::class, 'variant' => 'record-actions-lazy-menus'],
    'table-record-actions-keyboard-lazy-menus' => ['title' => 'Wire Table Record Actions (keyboard, lazy row menus)', 'subtitle' => 'The keyboard table with lazyRowMenus(): no row menu is in the page until it first opens.', 'component' => TablePreview::class, 'variant' => 'record-actions-keyboard-lazy-menus'],
    'table-selection' => ['title' => 'Wire Table Selection', 'subtitle' => 'Selected-record state with bulk toolbar and active filters.', 'component' => TablePreview::class, 'variant' => 'selection'],
    'table-selection-gestures' => ['title' => 'Wire Table Selection Gestures', 'subtitle' => '40 rows on one page: checkbox anchors, Shift+arrow ranges, mod+A, keyboard-driven record actions.', 'component' => TablePreview::class, 'variant' => 'selection-gestures'],
    'table-selection-gestures-paged' => ['title' => 'Wire Table Selection Gestures (paged)', 'subtitle' => 'The same 40 rows split 20 a page: page-scoped gestures and the select-all-matching escalation.', 'component' => TablePreview::class, 'variant' => 'selection-gestures-paged'],
    'table-gestures-poll' => ['title' => 'Wire Table Gestures + poll()', 'subtitle' => 'The gesture table under a 1s poll that renders every tick: a half-typed search box, an open context menu, and the Stop control — all the client state a morph can stomp.', 'component' => TablePreview::class, 'variant' => 'gestures-poll'],
    'table-gestures-live' => ['title' => 'Wire Table Gestures + live()', 'subtitle' => 'The same table under live(): change detection skips the render, but the tick still carries a snapshot back — the half-typed search box is what that can stomp.', 'component' => TablePreview::class, 'variant' => 'gestures-live'],
    'table-gestures-live-broadcast' => ['title' => 'Wire Table Gestures + live(broadcast)', 'subtitle' => 'live() with the broadcast bridge: the poll wrapper is also an Alpine root, so pausing removes an x-data element wrapped around the whole table.', 'component' => TablePreview::class, 'variant' => 'gestures-live-broadcast'],
    'table-gestures-poll-url' => ['title' => 'Wire Table Gestures + poll() + queryString()', 'subtitle' => 'The everyday shape: paginated, polling, and the search term mirrored into the URL — the one piece of state read back from outside the component.', 'component' => TablePreview::class, 'variant' => 'gestures-poll-url'],
    'table-sticky-header' => ['title' => 'Wire Table Sticky Header', 'subtitle' => '40 rows in a 20rem scroll region: the header pins to the table\'s own scrollport, and the edge gradients say which side there is more table on.', 'component' => TablePreview::class, 'variant' => 'sticky-header'],
    'table-sticky-header-page' => ['title' => 'Wire Table Sticky Header (page)', 'subtitle' => '40 rows, uncapped: scroll the page and the header stays at the top of the window until the last row goes past.', 'component' => TablePreview::class, 'variant' => 'sticky-header-page'],
    'table-sticky-actions' => ['title' => 'Wire Table Sticky Actions', 'subtitle' => 'The actions column pinned to the right edge of a table three screens wide: the columns disappear behind an opaque pane, on striped, hovered and selected rows alike.', 'component' => TablePreview::class, 'variant' => 'sticky-actions'],
    'table-selection-row-delete' => ['title' => 'Wire Table Selection · row delete', 'subtitle' => 'The paged selection fixture with a Remove row action: deleting a row moves the page, so select-all-matching and the keyboard work from the new keys.', 'component' => TablePreview::class, 'variant' => 'selection-row-delete'],
    'table-selection-only' => ['title' => 'Wire Table Selection Only', 'subtitle' => 'Selectable without any record action: the variant that proves grid semantics attach to selectable() itself.', 'component' => TablePreview::class, 'variant' => 'selection-only'],
    'table-list' => ['title' => 'Wire Table List Layout', 'subtitle' => 'layout(\'list\'): the card rendering as the only rendering, at every width — no table, no selection, row verbs behind one trigger.', 'component' => TablePreview::class, 'variant' => 'list'],
    'table-stacked-selection' => ['title' => 'Wire Table Stacked Selection', 'subtitle' => 'Card layout with the always-visible select-all strip, the select-all-matching escalation, and mobile sorting.', 'component' => TablePreview::class, 'variant' => 'stacked-selection'],
    'table-subrows' => ['title' => 'Wire Table Sub-rows', 'subtitle' => 'Expandable invoice line items with sortable headers, row actions, and a subtotal.', 'component' => TablePreview::class, 'variant' => 'subrows'],
    'table-summary' => ['title' => 'Wire Table Summary', 'subtitle' => 'Rollup totals, a multi-aggregate footer, and the page/all scope toggle.', 'component' => TablePreview::class, 'variant' => 'summary'],
    'table-row-color' => ['title' => 'Wire Table Row Color', 'subtitle' => 'Conditional whole-row tint by record status, plus an emphasised row class.', 'component' => TablePreview::class, 'variant' => 'row-color'],
    'table-collapsible-groups' => ['title' => 'Wire Table Collapsible Groups', 'subtitle' => 'Fold a group away: its rows are not rendered at all, so every row gesture still sees one consistent list.', 'component' => TablePreview::class, 'variant' => 'collapsible-groups'],
    'table-saved-views' => ['title' => 'Wire Table Saved Views', 'subtitle' => 'Save the current sort, search, filters and columns under a name, then switch between them.', 'component' => TablePreview::class, 'variant' => 'saved-views'],
    'table-split-columns' => ['title' => 'Wire Table Split Columns', 'subtitle' => 'A split registered under a group name: the header is sortable because a child is, so the click must order by that child and not by the group.', 'component' => TablePreview::class, 'variant' => 'split-columns'],
    'table-column-filters' => ['title' => 'Wire Table Column Filters', 'subtitle' => 'Per-column header filters: text, single-select, multi-select, and boolean.', 'component' => TablePreview::class, 'variant' => 'column-filters'],
    'table-column-filters-popover' => ['title' => 'Wire Table Column Filters · popover', 'subtitle' => 'ColumnFilterLayout::Popover: a funnel beside each filterable label opens its filter — operator, value, Clear — and marks the column while it is filtered.', 'component' => TablePreview::class, 'variant' => 'column-filters-popover'],
    'table-column-filters-row-operators' => ['title' => 'Wire Table Column Filters · row with operators', 'subtitle' => 'The filter row (the default layout) with operator pickers, counts and date presets in the header cells.', 'component' => TablePreview::class, 'variant' => 'column-filters-row-operators'],
    'table-column-filters-value-list' => ['title' => 'Wire Table Column Filters · value list', 'subtitle' => 'filterAsValueList(): the role options read from the data, most common first, each with its count.', 'component' => TablePreview::class, 'variant' => 'column-filters-value-list'],
    'table-filters-above' => ['title' => 'Wire Table Filters · above the rows', 'subtitle' => 'FiltersLayout::AboveContentCollapsible in three columns, deferred behind Apply: an operator picker, a counted status list and date presets.', 'component' => TablePreview::class, 'variant' => 'filters-above'],
    'table-empty-state' => ['title' => 'Wire Table Empty State', 'subtitle' => 'The empty state with a way out of it: a link action, and one that opens a modal form — record-less, and repeated in the stacked card layout.', 'component' => TablePreview::class, 'variant' => 'empty-state'],
    'table-display-columns' => ['title' => 'Wire Table Display Columns', 'subtitle' => 'StackedColumn, IconColumn per state, MetricColumn over a relation count, PollColumn and ButtonColumn.', 'component' => TablePreview::class, 'variant' => 'display-columns'],
    'table-phone-column' => ['title' => 'Wire Table Phone Column', 'subtitle' => 'PhoneColumn: numbers from four countries, each grouped after its own prefix and linked for a dialler.', 'component' => TablePreview::class, 'variant' => 'phone-column'],
    'table-badge-colors' => ['title' => 'Wire Table Badge Colors', 'subtitle' => 'BadgeColumn with one colour per task status.', 'component' => TablePreview::class, 'variant' => 'badge-colors'],
    'table-badge-icons' => ['title' => 'Wire Table Badge Icons', 'subtitle' => 'BadgeColumn with a colour and an icon per priority.', 'component' => TablePreview::class, 'variant' => 'badge-icons'],
    'table-badge-size' => ['title' => 'Wire Table Badge Size', 'subtitle' => 'BadgeColumn at xs beside one at lg.', 'component' => TablePreview::class, 'variant' => 'badge-size'],
    'table-boolean-basic' => ['title' => 'Wire Table Boolean Column', 'subtitle' => 'BooleanColumn over a boolean and over a nullable timestamp.', 'component' => TablePreview::class, 'variant' => 'boolean-basic'],
    'table-boolean-icons' => ['title' => 'Wire Table Boolean Icons', 'subtitle' => 'BooleanColumn with its own icons and colours for each side.', 'component' => TablePreview::class, 'variant' => 'boolean-icons'],
    'table-boolean-labels' => ['title' => 'Wire Table Boolean Labels', 'subtitle' => 'BooleanColumn with a word beside each icon.', 'component' => TablePreview::class, 'variant' => 'boolean-labels'],
    'table-money-column' => ['title' => 'Wire Table Money Column', 'subtitle' => 'MoneyColumn in the default currency, and without one under a heading that names it.', 'component' => TablePreview::class, 'variant' => 'money-column'],
    'table-text-column' => ['title' => 'Wire Table Text Column', 'subtitle' => 'TextColumn sortable and searchable, and one copyable with an icon.', 'component' => TablePreview::class, 'variant' => 'text-column'],
    'table-metric-trend' => ['title' => 'Wire Table Metric Trend', 'subtitle' => 'MetricColumn with a sparkline of what the customer has been billed, invoice by invoice.', 'component' => TablePreview::class, 'variant' => 'metric-trend'],
    'table-poll-progress' => ['title' => 'Wire Table Poll Progress', 'subtitle' => 'PollColumn::forProgress(): a bar per task that polls until it reaches 100.', 'component' => TablePreview::class, 'variant' => 'poll-progress'],
    'table-filter-select' => ['title' => 'Wire Table Select Filter', 'subtitle' => 'SelectFilter over invoice status.', 'component' => TablePreview::class, 'variant' => 'filter-select'],
    'table-filter-text' => ['title' => 'Wire Table Text Filter', 'subtitle' => 'TextFilter over the customer name.', 'component' => TablePreview::class, 'variant' => 'filter-text'],
    'table-filter-date' => ['title' => 'Wire Table Date Filter', 'subtitle' => 'DateFilter with presets over the issue date.', 'component' => TablePreview::class, 'variant' => 'filter-date'],
    'table-undoable-delete' => ['title' => 'Wire Table Undoable Delete', 'subtitle' => 'DeleteBulkAction::undoable(): a soft delete whose notice offers Undo. Every load restores what the last delete took.', 'component' => TablePreview::class, 'variant' => 'undoable-delete'],
    'table-export-defaults' => ['title' => 'Wire Table Export Defaults', 'subtitle' => 'ExportAction in the header, carrying the export configuration.', 'component' => TablePreview::class, 'variant' => 'export-defaults'],
    'table-subrows-grand-total' => ['title' => 'Wire Table Sub-row Grand Total', 'subtitle' => 'A grand total in the main footer summed from a sub-row column, beside the per-invoice subtotal.', 'component' => TablePreview::class, 'variant' => 'subrows-grand-total'],
    'table-ternary-range-filters' => ['title' => 'Wire Table Ternary And Range Filters', 'subtitle' => 'TernaryFilter with its own labels and NumberRangeFilter with bounds and a step.', 'component' => TablePreview::class, 'variant' => 'ternary-range-filters'],
    'table-column-surfaces' => ['title' => 'Wire Table Column Surfaces', 'subtitle' => 'ColorColumn (swatch, and a value it refuses to draw), RatingColumn with halves, TagsColumn with a "+N" overflow chip, and an inline-editable CheckboxColumn.', 'component' => TablePreview::class, 'variant' => 'column-surfaces'],
    'table-trashed-filter' => ['title' => 'Wire Table Trashed Filter', 'subtitle' => 'The soft-delete scope switch: live records, live + deleted, or deleted only.', 'component' => TablePreview::class, 'variant' => 'trashed-filter'],
    'table-image-gallery' => ['title' => 'Wire Table Image Gallery', 'subtitle' => 'ImageColumn: single image, an array as a gallery, and a stacked one capped with a "+N" chip.', 'component' => TablePreview::class, 'variant' => 'image-gallery'],
    'table-editable-errors' => ['title' => 'Wire Table Editable Errors', 'subtitle' => 'A TextInputColumn whose rule fails: the message lies under the input, and above it on the last row, where the scroll box would clip it.', 'component' => TablePreview::class, 'variant' => 'editable-errors'],
    'table-inactive-rows' => ['title' => 'Wire Table Inactive Rows', 'subtitle' => 'A deactivated user: the row is dimmed and struck through, every editable cell on it refuses to open, its checkbox is inert — and the action that reactivates it still works.', 'component' => TablePreview::class, 'variant' => 'inactive-rows'],
    'table-select-cells' => ['title' => 'Wire Table Select Cells', 'subtitle' => 'SelectColumn as the shared combobox: a searchable status, a native priority, an owner with a create-option form, multiple labels. One list per column, cloned on first open.', 'component' => TablePreview::class, 'variant' => 'select-cells'],
    'table-column-layout' => ['title' => 'Wire Table Column Layout', 'subtitle' => 'resizableColumns() and pinnableColumns(): drag a header edge, pin a column from the view menu; Name is pinned by the developer.', 'component' => TablePreview::class, 'variant' => 'column-layout'],
    'table-editable-numeric' => ['title' => 'Wire Table Numeric Cells', 'subtitle' => 'Inline-editable integer and decimal cells beside a text cell: tabbing through them unchanged writes nothing.', 'component' => TablePreview::class, 'variant' => 'editable-numeric'],
    'table-editable-fill' => ['title' => 'Wire Table Editable + Fill', 'subtitle' => 'Inline-editable text, select and toggle cells with the Excel-style fill handle. Email opts out via ->fillable(false).', 'component' => TablePreview::class, 'variant' => 'editable-fill'],
    'table-editable-fill-selectable' => ['title' => 'Wire Table Editable + Fill + Selection', 'subtitle' => 'The editable/fill table with selectable() on: the fill root nests inside the selection root and both gestures drag over the same rows.', 'component' => TablePreview::class, 'variant' => 'editable-fill-selectable'],
    'table-editable-fill-paged' => ['title' => 'Wire Table Editable + Fill + Pagination', 'subtitle' => 'Inline editing next to a page-size select: one Livewire commit carries both a cell edit (which skips the render) and the per-page change (which needs one).', 'component' => TablePreview::class, 'variant' => 'editable-fill-paged'],
    'table-performance-grid' => ['title' => 'Wire Table Wide Editable Grid', 'subtitle' => 'Twenty editable cells a row with keyboard navigation, the fill handle, selection, a sticky header and a pinned actions column. ?rows= sets the page size (100 by default, up to 500).', 'component' => PerformanceGridPreview::class, 'variant' => 'off'],
    'table-performance-grid-on' => ['title' => 'Wire Table Wide Editable Grid (performance mode)', 'subtitle' => 'The same grid with Table::performanceMode(): no transitions inside the table and every row painted on its own layer, so a focus change repaints one row instead of the whole table.', 'component' => PerformanceGridPreview::class, 'variant' => 'on'],
    'table-editable-row-partials' => ['title' => 'Wire Table Row Partials', 'subtitle' => 'Table::rowPartials(): a cell save answers with that row alone, not the data region — the win islands cannot reach, since an island cannot be named per record.', 'component' => TablePreview::class, 'variant' => 'editable-row-partials'],
    'table-scoped-answers' => ['title' => 'Wire Table Scoped Answers', 'subtitle' => 'rowPartials() beyond the cell: a selection tick answers with the footer, an action with the rows it acted on.', 'component' => TablePreview::class, 'variant' => 'scoped-answers'],
    'table-lean-rows' => ['title' => 'Wire Table Lean Rows', 'subtitle' => 'leanRows(): a row carries no Livewire attribute but its key — its buttons, menu items and links carry their calls as data, and one listener on the page makes them.', 'component' => TablePreview::class, 'variant' => 'lean-rows'],
    'table-lean-rows-classic' => ['title' => 'Wire Table Lean Rows (classic)', 'subtitle' => 'The lean-rows table without leanRows(), for a driver to compare against.', 'component' => TablePreview::class, 'variant' => 'lean-rows-classic'],
    'table-row-scoped-saves' => ['title' => 'Wire Table Row-Scoped Saves', 'subtitle' => 'rowPartials() over every editable cell type: a save answers with its row and the footer total, the row stays where it stands, and a refused value comes back as an error in the cell.', 'component' => TablePreview::class, 'variant' => 'row-scoped-saves'],
    'table-editable-live' => ['title' => 'Wire Table Live (multi-user)', 'subtitle' => 'live(broadcast: true): the poll keeps other sessions current, the broadcast bridge decides how soon. A stubbed window.Echo is what a driver can hold on to.', 'component' => TablePreview::class, 'variant' => 'editable-live'],
    'table-subrows-flatten' => ['title' => 'Wire Table Flatten', 'subtitle' => 'Flatten mode rendering every child as a regular row.', 'component' => TablePreview::class, 'variant' => 'subrows-flatten'],
    'table-subrows-limit' => ['title' => 'Wire Table Show More', 'subtitle' => 'Limited child rows with the "show more" affordance.', 'component' => TablePreview::class, 'variant' => 'subrows-limit'],
    'table-subrows-fixed' => ['title' => 'Wire Table Fixed Sub-Rows', 'subtitle' => 'Always-open child rows with no toggle, only on invoices that have items and are not overdue.', 'component' => TablePreview::class, 'variant' => 'subrows-fixed'],
    'table-subrows-filter' => ['title' => 'Wire Table Sub-row Filters', 'subtitle' => 'Per-child interactive filter bar above the sub-row table.', 'component' => TablePreview::class, 'variant' => 'subrows-filter'],
    'table-modal-form' => ['title' => 'Wire Table Action Modal', 'subtitle' => 'Header-action form modal (default responsive dialog).', 'component' => TablePreview::class, 'variant' => 'modal-form'],
    'table-modal-slideover-mobile' => ['title' => 'Wire Table Modal · slideOverOnMobile', 'subtitle' => 'Form modal that renders as a bottom-sheet on mobile.', 'component' => TablePreview::class, 'variant' => 'modal-slideover-mobile'],
    'table-modal-slideover-mobile-tablet' => ['title' => 'Wire Table Modal · slideOverOnMobile · tablet', 'subtitle' => 'Same modal as a sheet up to md (tablet breakpoint).', 'component' => TablePreview::class, 'variant' => 'modal-slideover-mobile-tablet'],
    'table-modal-slideover-compose' => ['title' => 'Wire Table Modal · slideOver + slideOverOnMobile', 'subtitle' => 'Desktop slide-over that becomes a mobile bottom-sheet.', 'component' => TablePreview::class, 'variant' => 'modal-slideover-compose'],
    'table-modal-slideover-compose-tablet' => ['title' => 'Wire Table Modal · compose · tablet', 'subtitle' => 'Compose slide-over as a sheet up to md.', 'component' => TablePreview::class, 'variant' => 'modal-slideover-compose-tablet'],
    'table-modal-fullscreen-mobile' => ['title' => 'Wire Table Modal · fullScreenOnMobile', 'subtitle' => 'Form modal that fills the viewport on mobile.', 'component' => TablePreview::class, 'variant' => 'modal-fullscreen-mobile'],
    'table-modal-wizard' => ['title' => 'Wire Table Wizard Modal', 'subtitle' => 'Multi-step action modal with step indicator and wizard footer.', 'component' => TablePreview::class, 'variant' => 'modal-wizard'],
    'table-modal-nested' => ['title' => 'Wire Table Nested Modal', 'subtitle' => 'A footer action stacks a second modal on top of the first.', 'component' => TablePreview::class, 'variant' => 'modal-nested'],
    'table-actions-quiet' => ['title' => 'Wire Table Quiet Actions', 'subtitle' => 'Quiet row actions: neutral at rest, colour on hover/focus, a solid Approve, and a legible Delete.', 'component' => TablePreview::class, 'variant' => 'actions-quiet'],
    'table-actions-group' => ['title' => 'Wire Table Action Group', 'subtitle' => 'Row actions collapsed into a dropdown group.', 'component' => TablePreview::class, 'variant' => 'actions-group'],
    'table-actions-group-lazy' => ['title' => 'Wire Table Action Group · lazy', 'subtitle' => 'Action group whose menu is built client-side on first open (lazyMenu()).', 'component' => TablePreview::class, 'variant' => 'actions-group-lazy'],
    'table-actions-group-tablet' => ['title' => 'Wire Table Action Group · tablet', 'subtitle' => 'Action group as a sheet up to md (tablet breakpoint).', 'component' => TablePreview::class, 'variant' => 'actions-group-tablet'],
    'table-stacked-actions-collapse' => ['title' => 'Wire Table Stacked · collapse actions', 'subtitle' => 'Mobile stacked cards that collapse three row actions into one dropdown (collapseActionsOnMobile).', 'component' => TablePreview::class, 'variant' => 'stacked-actions-collapse'],
    'table-stacked-actions-collapse-two' => ['title' => 'Wire Table Stacked · collapse two actions (lazy)', 'subtitle' => 'Lazy-loaded stacked cards with only two row actions, collapsed at threshold 1 — guards the Alpine bundles reaching a lazy() table.', 'component' => TablePreview::class, 'variant' => 'stacked-actions-collapse-two'],
    'table-header-actions-many' => ['title' => 'Wire Table Toolbar · many header actions', 'subtitle' => 'Six labelled header actions beside search, filters and the column menu: the toolbar wraps at tablet width instead of squeezing the search or clipping a button.', 'component' => TablePreview::class, 'variant' => 'header-actions-many'],
    'table-header-actions-collapse' => ['title' => 'Wire Table Toolbar · collapse header actions', 'subtitle' => 'Three toolbar header actions folded into one dropdown below the mobile breakpoint (collapseHeaderActionsOnMobile).', 'component' => TablePreview::class, 'variant' => 'header-actions-collapse'],
    'table-paginated' => ['title' => 'Wire Table Pagination', 'subtitle' => 'Paginated table with per-page selector and page links.', 'component' => TablePreview::class, 'variant' => 'paginated'],
    'sortable-overview' => ['title' => 'Wire Sortable', 'subtitle' => 'Full reorderable task table preview.', 'component' => SortablePreview::class, 'variant' => 'overview'],
    'sortable-detail' => ['title' => 'Wire Sortable Detail', 'subtitle' => 'Closer reorder-surface preview.', 'component' => SortablePreview::class, 'variant' => 'detail'],
    'sortable-columns' => ['title' => 'Wire Sortable Columns', 'subtitle' => 'Drag a header to reorder columns, on a table that also has a selection column and row handles.', 'component' => SortablePreview::class, 'variant' => 'columns'],
    'sortable-morph' => ['title' => 'Wire Sortable Morph', 'subtitle' => 'A column-reorderable table with a search box and an editable cell — what the drag controller is allowed to keep a Livewire morph from doing.', 'component' => SortablePreview::class, 'variant' => 'morph'],
    'forms-field-partials' => ['title' => 'Wire Forms', 'subtitle' => 'A live field under Form::fieldPartials(): a plain commit answers with nothing, a dependent sibling comes back as a region, and a field appearing falls back to a full render.', 'component' => FormPreview::class, 'variant' => 'field-partials'],
    'forms-grid-spans' => ['title' => 'Wire Forms · Column spans', 'subtitle' => 'A two-, three- and four-column layout, each holding fields that span more than one column: what the grid actually draws at every breakpoint, which is the one thing a span can get wrong without failing.', 'component' => FormPreview::class, 'variant' => 'grid-spans'],
    'sortable-partials' => ['title' => 'Wire Sortable Partials', 'subtitle' => 'Row reordering and rowPartials() on one table: an inline save answers with the row alone, morphed by a path that never reaches the hook the drag handles are rebuilt from.', 'component' => SortablePreview::class, 'variant' => 'partials'],
    'sortable-grid-partials' => ['title' => 'Wire Sortable · grid, row partials', 'subtitle' => 'Draggable headers over two editable columns with rowPartials(): the save of one cell comes back while the next is being typed into, and must not take its focus.', 'component' => SortablePreview::class, 'variant' => 'grid-partials'],
    'sortable-grid-region' => ['title' => 'Wire Sortable · grid, data region', 'subtitle' => 'The same grid without rowPartials(): the save answers with the data region, through Livewire\'s own morph.', 'component' => SortablePreview::class, 'variant' => 'grid-region'],
    'sortable-subrows' => ['title' => 'Wire Sortable · sub-rows', 'subtitle' => 'An always-reorderable table whose rows open a nested sub-row table, with draggable, resizable headers and a 10s poll: only the record rows get a handle, only their keys reach the server, and the poll stands still during a drag.', 'component' => SortablePreview::class, 'variant' => 'subrows'],
    'sortable-everything' => ['title' => 'Wire Sortable · every control', 'subtitle' => 'Row handles, draggable headers, search, pagination and a 3s poll on one table: search and paging stay live inside reorder mode, and a drag on page two only permutes page two.', 'component' => SortablePreview::class, 'variant' => 'everything'],
    'gesture-lab' => ['title' => 'Gesture Lab', 'subtitle' => 'Every selection gesture, record action, the shortcut help and column reordering on one table, with a live state read-out.', 'component' => GestureLabPreview::class, 'variant' => 'lab'],
    'gesture-lab-paged' => ['title' => 'Gesture Lab (paged)', 'subtitle' => 'The same lab over 20 rows a page — what "select all matching" needs to mean anything.', 'component' => GestureLabPreview::class, 'variant' => 'paged'],
    'gesture-lab-click' => ['title' => 'Gesture Lab (single click)', 'subtitle' => 'A table whose only record action is a single click opening a modal.', 'component' => GestureLabPreview::class, 'variant' => 'click-only'],
    'gesture-lab-default' => ['title' => 'Gesture Lab (shipped default)', 'subtitle' => 'The same table with no gestures() call at all — what a consumer gets out of the box: checkboxes, the declared record actions and the right-click menu, but no keyboard grid, no ranges and no sweep.', 'component' => GestureLabPreview::class, 'variant' => 'default'],
    'gesture-lab-plain' => ['title' => 'Gesture Lab (gestures off)', 'subtitle' => 'The same table with gestures(false): no keyboard grid, no ranges, no sweep, no right-click menu, no ? help — the declared record actions and the checkboxes stay.', 'component' => GestureLabPreview::class, 'variant' => 'plain'],
    'spa-navigate' => ['title' => 'SPA Navigation · page A', 'subtitle' => 'A page with no table, no dropdown and no sortable surface — none of the package bundles are in this document. It links to page B with wire:navigate.', 'component' => SpaPlainPreview::class, 'variant' => 'plain'],
    'spa-navigate-pinned' => ['title' => 'SPA Navigation · pinned columns', 'subtitle' => 'A table with a pinned column and resizable headers, first arriving on a wire:navigate: the pinned offsets have to survive the first sort.', 'component' => SpaTablePreview::class, 'variant' => 'pinned'],
    'spa-navigate-table' => ['title' => 'SPA Navigation · page B', 'subtitle' => 'Selection, record actions, the fill handle, the context menu and column reordering on one table — every client-side controller at once, first arriving on a wire:navigate.', 'component' => SpaTablePreview::class, 'variant' => 'table'],
    'actions-modal-stacking' => ['title' => 'Wire Actions · Nested Modal Stacking', 'subtitle' => 'Six live configurations of the nested-modal frame stack — create-and-select ($setParent), deep $setFrame, inline registerActions, slide-over, and a stacked wizard.', 'component' => ModalStackingPreview::class, 'variant' => 'gallery'],
    'core-overview' => ['title' => 'Wire Core', 'subtitle' => 'Stats, actions, and shared primitives.', 'component' => CorePreview::class, 'variant' => 'overview'],
    'core-modal' => ['title' => 'Wire Core Modal', 'subtitle' => 'Real modal surface from the core runtime.', 'component' => CorePreview::class, 'variant' => 'modal'],
    'core-dropdown' => ['title' => 'Wire Core Dropdown', 'subtitle' => 'Generic dropdown that becomes a bottom sheet on mobile.', 'component' => CorePreview::class, 'variant' => 'dropdown'],
    'core-toasts' => ['title' => 'Wire Core Toasts', 'subtitle' => 'Toast countdown bar, actions, collapsible stack, max-visible cap, and a11y support.', 'component' => CorePreview::class, 'variant' => 'toasts'],
    'core-open-on' => ['title' => 'Wire Core openOn Modals', 'subtitle' => 'Modal, confirmation, and slide-over opened by a window event — no wire:model binding.', 'component' => CorePreview::class, 'variant' => 'open-on'],
    'core-action-icon-button' => ['title' => 'Wire Core Action · icon button', 'subtitle' => 'iconButton() with a tooltip beside hideLabel(): the square icon button and the label-less one.', 'component' => ActionPreview::class, 'variant' => 'icon-button'],
    'core-action-sizes' => ['title' => 'Wire Core Action · outlined & sizes', 'subtitle' => 'An outlined gray action, then the size scale xs → lg.', 'component' => ActionPreview::class, 'variant' => 'sizes'],
    'core-modal-confirmation' => ['title' => 'Wire Core Modal · confirmation', 'subtitle' => 'requiresConfirmation() with a heading, description, icon and submit label — open.', 'component' => ActionPreview::class, 'variant' => 'confirmation'],
    'core-modal-slide-over' => ['title' => 'Wire Core Modal · slide-over', 'subtitle' => 'A slide-over with a form, sticky header and footer — open.', 'component' => ActionPreview::class, 'variant' => 'slide-over'],
    'core-modal-infolist' => ['title' => 'Wire Core Modal · infolist', 'subtitle' => 'ViewAction as a slide-over showing the record through an infolist — open.', 'component' => ActionPreview::class, 'variant' => 'infolist'],
    'core-modal-footer-actions' => ['title' => 'Wire Core Modal · footer actions', 'subtitle' => 'modalFooterActions(): Save and Save & Close beside the modal\'s own buttons — open.', 'component' => ActionPreview::class, 'variant' => 'footer-actions'],
    'core-toasts-only' => ['title' => 'Wire Core Toasts · containers only', 'subtitle' => 'The three toast containers and nothing else: the toasts are fired by the capture.', 'component' => CorePreview::class, 'variant' => 'toasts-only'],
    'core-semantic-roles' => ['title' => 'Wire Core Semantic Roles', 'subtitle' => 'Buttons and badges in every role, with wire-core.colors re-pointed to teal / rose / amber / cyan.', 'component' => CorePreview::class, 'variant' => 'semantic-roles'],
    'widgets-polling' => ['title' => 'Wire Core Widgets', 'subtitle' => 'A four-widget dashboard where one widget polls: the tick must answer with that widget alone, not with the grid around it.', 'component' => WidgetPreview::class, 'variant' => 'polling'],
    'widgets-progress-list' => ['title' => 'Wire Core Progress &amp; List Widgets', 'subtitle' => 'The two pure-CSS widget types: a fill against a target and a short feed of records, with header actions, a filter and an empty state.', 'component' => WidgetPreview::class, 'variant' => 'progress-list'],
    'widgets-editable' => ['title' => 'Wire Core Widgets · Customisable', 'subtitle' => 'A dashboard the user rearranges: an explicit edit mode, drag to reorder through Livewire\'s own x-sort, size steppers, and save / cancel / reset.', 'component' => WidgetPreview::class, 'variant' => 'editable'],
    'widgets-editable-filtered' => ['title' => 'Wire Core Widgets · Customisable, filtered', 'subtitle' => 'A customisable dashboard under a dashboard filter: the "not filtered" mark and the edit toolbar beside a card header that carries a link.', 'component' => WidgetPreview::class, 'variant' => 'editable-filtered'],
    'widgets-interactive' => ['title' => 'Wire Core Widgets · Interactive', 'subtitle' => 'A filtered list, a deferred progress board and a filtered chart on one grid: the three things a widget can do that only a browser can prove.', 'component' => WidgetPreview::class, 'variant' => 'interactive'],
    'widgets-overview' => ['title' => 'Wire Core Widgets', 'subtitle' => 'Stats overview and a chart widget composed into a dashboard grid.', 'component' => WidgetPreview::class, 'variant' => 'overview'],
    'widgets-chart' => ['title' => 'Wire Core Chart Widget', 'subtitle' => 'A single interactive Chart.js widget with heading and filter.', 'component' => WidgetPreview::class, 'variant' => 'chart'],
    'widgets-bar-chart' => ['title' => 'Wire Core Bar Chart Widget', 'subtitle' => 'Pure-CSS bar chart with finance, system, and horizontal progress modes.', 'component' => WidgetPreview::class, 'variant' => 'bar-chart'],
    'widgets-progress' => ['title' => 'Wire Core Progress Widget', 'subtitle' => 'Two progress widgets: values against targets with a header action, and bars only.', 'component' => WidgetPreview::class, 'variant' => 'progress'],
    'widgets-list' => ['title' => 'Wire Core List Widget', 'subtitle' => 'A short feed of records with a filter and a header action, beside an empty one.', 'component' => WidgetPreview::class, 'variant' => 'list'],
    'widgets-table' => ['title' => 'Wire Core Table Widget', 'subtitle' => 'A TableWidget over the real invoices: the newest five, through the same column classes a full table uses.', 'component' => WidgetPreview::class, 'variant' => 'table'],
    'widgets-custom' => ['title' => 'Wire Core Custom Widget', 'subtitle' => 'A CustomWidget that is its own Blade view.', 'component' => WidgetPreview::class, 'variant' => 'custom'],
    'widgets-dashboard-page' => ['title' => 'Wire Core Customisable Dashboard Page', 'subtitle' => 'A real DashboardPage over a customisable() dashboard: the page draws its own Customise / Save / Cancel / Reset controls.', 'component' => SalesDashboardPreview::class, 'variant' => 'sales'],
    'infolists-text' => ['title' => 'Wire Core Infolist · TextEntry', 'subtitle' => 'Every TextEntry format on one record: money, numeric, date, since, badge, copyable, limit, weight, prose and the two list forms.', 'component' => InfolistPreview::class, 'variant' => 'text'],
    'infolists-icon' => ['title' => 'Wire Core Infolist · IconEntry', 'subtitle' => 'Boolean icons, overridden boolean icons, and a value-to-icon map.', 'component' => InfolistPreview::class, 'variant' => 'icon'],
    'infolists-html' => ['title' => 'Wire Core Infolist · HtmlEntry', 'subtitle' => 'Stored editor markup printed as markup.', 'component' => InfolistPreview::class, 'variant' => 'html'],
    'infolists-changes' => ['title' => 'Wire Core Infolist · ChangesEntry', 'subtitle' => 'A before-and-after diff as one table.', 'component' => InfolistPreview::class, 'variant' => 'changes'],
    'infolists-overview' => ['title' => 'Wire Core Infolist', 'subtitle' => 'Read-only record display with sections, a column grid, and formatted entries.', 'component' => InfolistPreview::class, 'variant' => 'overview'],
    'infolists-entries' => ['title' => 'Wire Core Infolist Entries', 'subtitle' => 'Gallery of every built-in infolist entry type bound to one record.', 'component' => InfolistPreview::class, 'variant' => 'entries'],
    'infolists-order' => ['title' => 'Wire Core Infolist Order Detail', 'subtitle' => 'A real order detail: Flex layout, badge/boolean/list entries, and header/entry/per-row actions.', 'component' => InfolistPreview::class, 'variant' => 'order'],
    'core-callout-colors' => ['title' => 'Wire Core Callout · colours', 'subtitle' => 'One callout per shortcut: info, success, warning, danger.', 'component' => SchemaPreview::class, 'variant' => 'callout-colors'],
    'core-callout-dismissible' => ['title' => 'Wire Core Callout · dismissible', 'subtitle' => 'A danger callout the user can close, client-side.', 'component' => SchemaPreview::class, 'variant' => 'callout-dismissible'],
    'core-empty-state' => ['title' => 'Wire Core Empty State', 'subtitle' => 'Icon, heading, description and the action that gets the user out of it.', 'component' => SchemaPreview::class, 'variant' => 'empty-state'],
    'core-section' => ['title' => 'Wire Core Section', 'subtitle' => 'A section with a label, a description, an icon and two columns.', 'component' => SchemaPreview::class, 'variant' => 'section'],
    'core-section-settings' => ['title' => 'Wire Core Section · settings page', 'subtitle' => 'A plain section, an aside section and one that starts folded.', 'component' => SchemaPreview::class, 'variant' => 'section-settings'],
    'core-fieldset' => ['title' => 'Wire Core Fieldset', 'subtitle' => 'A fieldset with a legend and three columns, the first field spanning the row.', 'component' => SchemaPreview::class, 'variant' => 'fieldset'],
    'core-flex' => ['title' => 'Wire Core Flex', 'subtitle' => 'A filter bar: three controls sharing one row, bottom edges aligned.', 'component' => SchemaPreview::class, 'variant' => 'flex'],
    'core-blade-tabs' => ['title' => 'Wire Core Tabs tag', 'subtitle' => 'The standalone tabs tag in a plain Blade view.', 'component' => LayoutPreview::class, 'variant' => 'blade-tabs'],
    'core-blade-wizard' => ['title' => 'Wire Core Wizard tag', 'subtitle' => 'The standalone wizard tag in a plain Blade view.', 'component' => LayoutPreview::class, 'variant' => 'blade-wizard'],
    'core-icons' => ['title' => 'Wire Core Icons', 'subtitle' => 'The same names from the default solid set and the outline: set.', 'component' => LayoutPreview::class, 'variant' => 'icons'],
    'panels-editable' => ['title' => 'Wire Core Editable Panel', 'subtitle' => 'A Model-backed record panel: toggle, select, and text edits write straight to the row with optimistic UI. Read-only email entry mixed in.', 'component' => PanelPreview::class, 'variant' => 'default'],
];

$fieldPreviews = [
    'text-input' => 'Text Input',
    'textarea' => 'Textarea',
    'tiptap' => 'TipTap (core)',
    'tiptap-mentions' => 'TipTap · mentions (@ and #)',
    'tiptap-tables' => 'TipTap (with tables)',
    'tiptap-default' => 'TipTap · default document',
    'tiptap-extensions' => 'TipTap · application extension (nexusLink)',
    'tiptap-extensions-missing' => 'TipTap · declared extension that never loads',
    'tiptap-extensions-undeclared' => 'TipTap · server-allowed node the editor does not know',
    'rich-editor' => 'Rich Editor',
    'markdown-editor' => 'Markdown Editor',
    'select' => 'Select',
    'select-long' => 'Select · a long list in a sheet (detents)',
    'select-long-search' => 'Select · a long list with a search in a sheet',
    'select-floating' => 'Select · floating on mobile (opt-out)',
    'select-grouped' => 'Select · multiple, grouped, with descriptions',
    'select-many' => 'Select · 5 000 options, searchable',
    'select-bp-lg' => 'Select · per-component breakpoint lg',
    'native-on-mobile' => 'Native control on a phone only',
    'time-wheel' => 'Wheel picker on a phone',
    'touch-select' => 'Touch select on a phone',
    'checkbox-list-responsive' => 'CheckboxList · per-breakpoint columns',
    'checkbox' => 'Checkbox',
    'checkbox-list' => 'Checkbox List',
    'checkbox-list-permissions' => 'CheckboxList · search, groups & chosen chips',
    'radio' => 'Radio',
    'radio-disabled' => 'Radio · disabled option',
    'checkbox-list-disabled' => 'Checkbox List · disabled option',
    'radio-color' => 'Radio Color',
    'radio-sizes' => 'Radio Sizes',
    'icon-sizes' => 'Icon sizes',
    'radio-segmented' => 'Radio Segmented',
    'radio-buttons' => 'Radio Buttons',
    'toggle' => 'Toggle',
    'color-picker' => 'Color Picker',
    'radio-no-indicator' => 'Radio · cards without indicators',
    'radio-inline' => 'Radio · inline',
    'radio-descriptions' => 'Radio · descriptions',
    'radio-option-colors' => 'Radio · per-option colours',
    'radio-boolean' => 'Radio · boolean',
    'toggle-colours' => 'Toggle · colours and icons',
    'slider-color' => 'Slider · colour',
    'slider-no-value' => 'Slider · no value badge',
    'rating-half' => 'Rating · half stars',
    'rating-scale' => 'Rating · three stars',
    'rating-colour' => 'Rating · colour',
    'otp-masked' => 'OTP · masked',
    'signature-ink' => 'Signature · size and ink',
    'signature-canvas' => 'Signature · painted canvas',
    'markdown-live' => 'Markdown · live preview',
    'code-no-lines' => 'Code editor · no line numbers',
    'file-upload-avatar' => 'File upload · avatar',
    'select-multiple' => 'Select · multiple',
    'tiptap-toolbar' => 'TipTap · custom toolbar',
    'tiptap-no-toolbar' => 'TipTap · no toolbar',
    'color-picker-swatches' => 'Color Picker · swatches',
    'slider' => 'Slider',
    'tags' => 'Tags',
    'rating' => 'Rating',
    'checkbox-list-choices' => 'Checkbox List · segmented & buttons',
    'otp-input' => 'OTP Input',
    'code-editor' => 'Code Editor',
    'morph-to-select' => 'Morph To Select',
    'key-value' => 'Key-Value',
    'money-input' => 'Money Input',
    'phone-input' => 'Phone Input',
    'signature-pad' => 'Signature Pad',
    'date-range-picker' => 'Date Range Picker',
    'date-range-picker-hours' => 'Date Range Picker · with time, working hours',
    'pickers-touch' => 'Date & time pickers · touch on a phone',
    'date-time-picker' => 'Date-Time Picker',
    'date-time-picker-bounds' => 'Date-Time Picker · min/max bounds',
    'date-time-picker-hours' => 'Date-Time Picker · daily time window',
    'time-picker' => 'Time Picker',
    'file-upload' => 'File Upload',
    'file-upload-auto' => 'File Upload (centre crop)',
    'file-upload-document' => 'File Upload · documents',
    'alert' => 'Alert',
    'button' => 'Button',
    'placeholder' => 'Placeholder',
    'html' => 'Html',
];

// Pages that are not a captured component preview but still belong on the index.
$utilityPages = [
    'mobile' => ['Live mobile index', 'Curated phone/tablet walkthrough — open it over the LAN on a real device.'],
    'palette' => ['Colour palette', 'The full Tailwind palette rendered through the canonical HasColor resolvers.'],
    'status-colors' => ['Status colours', 'Rejected fields and banners, drawn in the roles wire-core.colors names.'],
    'layout-tags' => ['Layout Blade tags', 'Standalone <x-wire::grid|split|section|fieldset|callout|empty-state>.'],
    'layout-live' => ['Layout tags · live', 'Interactive standalone Tabs + Wizard on a Livewire host.'],
];

// The owner layer on a real entity. Their own routes rather than a $screens
// entry because the capture view mounts every preview with `['variant' => …]`,
// and an edit or view page takes a record key instead — which is the point:
// these are the framework's real pages, not something the workbench wraps.
$resourcePages = [
    'resource-list' => ['Invoices (list)', 'A resource\'s ListPage: columns, search and sort declared once on the resource.', ListInvoices::class, []],
    'resource-create' => ['Invoice (create)', 'CreatePage over the same form() the edit page uses.', CreateInvoice::class, []],
    'resource-edit' => ['Invoice (edit)', 'EditPage seeded from the record, with the line-items relation manager embedded.', EditInvoice::class, ['record' => 1]],
    'resource-edit-draft' => ['Invoice (edit, draft kept)', 'The same EditPage with remembersDraft(): unsaved input is offered back after a reload.', EditInvoiceWithDraft::class, ['record' => 1]],
    'resource-edit-preview' => ['Invoice (edit, previewed)', 'The same EditPage with its record previewed in a frame: a section under the form and a PreviewAction slide-over.', EditInvoiceWithPreview::class, ['record' => 1]],
    'resource-view' => ['Invoice (view)', 'ViewPage: a read-only infolist plus the same relation manager.', ViewInvoice::class, ['record' => 1]],
    'resource-manage' => ['Teams (manage)', 'ManagePage: the list, with create and edit in modals over it.', ManageTeams::class, []],
    'task-board' => ['Tasks (board)', 'A Page composing WithBoard: the tasks in lanes by status, dragged between them.', TaskBoard::class, []],
    'menu-tree' => ['Site menu (tree)', 'A Page composing WithTree: a three-level menu, dragged up, down, in and out, with the keyboard moves and open/close.', MenuTree::class, []],
    'menu-tree-collapsed' => ['Site menu (tree, first level open)', 'The same tree with expandedDepth(1): the roots open, a node below them closed with its child count.', MenuTreeCollapsed::class, []],
    'menu-tree-readonly' => ['Site menu (tree, not reorderable)', 'The same tree with reorderable(false): no drag handles and no keyboard moves.', MenuTreeReadOnly::class, []],
];

// The workspace shell: one sidebar built from Workspace::navigation() over every
// registered resource, and the selected resource's list page beside it. Keyed by
// resource key, because that is what the navigation entries are keyed by and
// what the sidebar turns into a link.
$workspacePages = [
    // Keyed by what the menu keys its entries by — which since V2.6 step 3 is
    // not only resource keys: a dashboard is registered in its own registry and
    // reaches the same menu through the same contract.
    'overview' => ShowOverview::class,
    'invoices' => ListInvoices::class,
    'tasks' => ListTasks::class,
    'documents' => ListDocuments::class,
];

// Pages the workbench serves that are neither a captured component preview nor a
// resource page. They were missing from the index for as long as they existed —
// the palette and all four resource pages — while the index page claimed "every
// route registered by the workbench is listed here", so they are collected here
// rather than left to a route call further down.
$standalonePages = [
    'workspace' => ['Workspace navigation', 'The sidebar an application builds from Workspace::navigation(): declared groups with their own heading, icon and order, sorted entries, badges, and wire:navigate between three resources and a dashboard.'],
    'global-search' => ['Global search palette', 'The ⌘K command palette over every registered resource.'],
    'zones' => ['Zones · one menu, two mount points', 'The same navigation resolved in two zones, each shown as registered and with linkedOnly — what a zone routes is what it links, and what it cannot reach is either greyed out or gone.'],
];

// Index sections in display order. A screen lands in the first section whose
// prefix its slug matches, so new slugs group themselves.
$previewSections = [
    'forms-' => 'Wire Forms',
    'field-' => 'Form fields',
    'table-' => 'Wire Table',
    'sortable-' => 'Wire Sortable',
    'gesture-lab' => 'Gesture lab',
    'spa-' => 'SPA navigation',
    'actions-' => 'Actions & modals',
    'core-' => 'Wire Core',
    'widgets-' => 'Widgets',
    'infolists-' => 'Infolists',
    'panels-' => 'Panels',
    'resource-' => 'Resources (owner layer)',
    'workspace' => 'Resources (owner layer)',
    'global-search' => 'Wire Core',
    'zones' => 'Resources (owner layer)',
    'layout-' => 'Utility pages',
    'palette' => 'Utility pages',
    'status-colors' => 'Utility pages',
    'mobile' => 'Utility pages',
];

Route::get('/', function (): RedirectResponse {
    return redirect('/previews');
});

Route::get('/previews', function () use ($screens, $fieldPreviews, $utilityPages, $resourcePages, $standalonePages, $previewSections) {
    $rows = [];

    foreach ($screens as $slug => $screen) {
        $rows[$slug] = ['label' => $screen['title'], 'copy' => $screen['subtitle']];
    }

    foreach ($fieldPreviews as $field => $label) {
        $rows['field-'.$field] = [
            'label' => $label,
            'copy' => 'Single '.$label.' field rendered through the Wire Forms runtime.',
        ];
    }

    foreach ($resourcePages as $slug => [$label, $copy]) {
        $rows[$slug] = ['label' => $label, 'copy' => $copy];
    }

    foreach ([...$standalonePages, ...$utilityPages] as $slug => [$label, $copy]) {
        $rows[$slug] = ['label' => $label, 'copy' => $copy];
    }

    $sections = array_fill_keys([...array_values($previewSections), 'Other'], []);

    foreach ($rows as $slug => $row) {
        $section = 'Other';

        foreach ($previewSections as $prefix => $candidate) {
            if (str_starts_with($slug, $prefix)) {
                $section = $candidate;

                break;
            }
        }

        $sections[$section][] = $row + ['slug' => $slug];
    }

    return view('previews.index', [
        'sections' => array_filter($sections),
        'total' => count($rows),
    ]);
});

// Curated live index of every mobile/tablet preview (open on a phone via LAN).
Route::get('/previews/mobile', fn () => view('previews.mobile-index', [
    'lanUrl' => 'http://192.168.0.218:8085/previews/mobile',
]));

// Standalone layout Blade tags (<x-wire::grid|split|section|fieldset|callout|empty-state>).
Route::get('/previews/layout-tags', fn () => view('previews.layout-tags'));

// Full Tailwind palette rendered through the canonical HasColor resolvers.
// The application script a TipTap preview declares through ->extensions(..., scripts:).
Route::get('/previews/assets/tiptap-nexus-link.js', fn () => response(
    file_get_contents(dirname(__DIR__).'/resources/js/tiptap-nexus-link.js'),
    200,
    ['Content-Type' => 'text/javascript'],
));

Route::get('/previews/palette', fn () => view('previews.palette'));

// The chrome that reports a state — rejected fields, banners — drawn through the
// status palette, so re-pointing a role in `wire-core.colors` is visible here.
Route::get('/previews/status-colors', function () {
    // `?danger=rose&warning=violet` re-points a role for this one render, so the
    // page shows a role moving without editing the workbench's config.
    foreach (['success', 'danger', 'warning', 'info'] as $role) {
        if (is_string($hue = request()->query($role))) {
            config()->set("wire-core.colors.{$role}", $hue);
        }
    }

    return view('previews.capture', [
        'component' => StatusColorsPreview::class,
        'variant' => 'all',
        'title' => 'Status colours',
        'subtitle' => 'Rejected fields and banners, in the roles wire-core.colors names',
    ]);
});

// Interactive standalone Tabs + Wizard (Livewire host → Alpine + core JS bundle).
Route::get('/previews/layout-live', fn () => view('previews.capture', [
    'component' => LayoutPreview::class,
    'variant' => 'tabs-wizard',
    'title' => 'Layout tags · live',
    'subtitle' => 'Standalone Tabs + Wizard',
]));

foreach ($screens as $slug => $screen) {
    Route::get('/previews/'.$slug, fn () => view('previews.capture', $screen));
}

// The command palette is mounted in a layout, not as a variant of a preview
// component, so it gets a page of its own with the trigger an application would
// write beside it.
Route::get('/previews/global-search', fn () => view('previews.global-search'));

// The autosave driver's two hands: what is stored, and a save made by somebody
// else, which the page must then refuse to overwrite.
Route::get('/previews/autosave/state', fn () => response()->json(
    Document::query()->orderBy('id')->first(['title', 'updated_at']),
));
Route::get('/previews/autosave/touch', function () {
    $document = Document::query()->orderBy('id')->firstOrFail();
    $document->forceFill(['title' => 'Changed elsewhere', 'updated_at' => now()->addMinute()])->save();

    return 'ok';
});

// Two endpoints the browser driver reads, because a command that "just runs" has
// no visible outcome to assert against. `InvoiceResource::commands()` writes to
// the cache; these let the driver clear that mark and then watch it appear, which
// is the difference between proving the action ran and proving `select()` did not
// throw on the way to doing nothing.
Route::get('/previews/global-search/recounted', fn (): string => cache()->get('workbench.invoices.recounted') ? 'yes' : 'no');
Route::get('/previews/global-search/forget-recount', function (): string {
    cache()->forget('workbench.invoices.recounted');

    return 'ok';
});

// One route for every resource in the shell, plus the bare /previews/workspace
// the index links to.
//
// The key→page map above is the *shell's*, and stays hand-written for the reason
// it always had: this URL scheme chooses what renders beside the sidebar, while
// `wire.{key}.index` is a standalone page in the application's own layout, so
// taking the menu's URLs from the router here would navigate out of the shell.
// What changed with ADR 0026 is that an application without a shell needs no map
// at all — `Workspace` fills each entry's URL from `ResolvesPageUrls`, which the
// blade falls back to for any key this array does not cover.
Route::get('/previews/workspace/{resource?}', function (?string $resource = null) use ($workspacePages, $standalonePages) {
    $resource ??= array_key_first($workspacePages);

    abort_unless(isset($workspacePages[$resource]), 404);

    return view('previews.workspace', [
        'title' => $standalonePages['workspace'][0],
        'subtitle' => $standalonePages['workspace'][1],
        'groups' => app(Workspace::class)->navigation(),
        'urls' => array_combine(
            array_keys($workspacePages),
            array_map(fn (string $key): string => '/previews/workspace/'.$key, array_keys($workspacePages)),
        ),
        'active' => $resource,
        'component' => $workspacePages[$resource],
    ]);
});

foreach ($resourcePages as $slug => [$title, $subtitle, $component, $params]) {
    Route::get('/previews/'.$slug, fn () => view('previews.resource', [
        'title' => $title,
        'subtitle' => $subtitle,
        'component' => $component,
        'params' => $params,
    ]));
}

// The two-factor challenge, reachable.
//
// Fortify serves that screen from a **half**-authenticated session — the
// password was right, the second factor has not been given — and it redirects
// anyone without one straight back to the login form. So a driver that simply
// visits the URL asserts nothing, and looks like it asserted six things.
//
// This is the only way into that state from a browser without knowing somebody's
// password: put Fortify's own session key in place and hand over. Nothing here
// belongs in an application, for the same reason `SignInDemoUser` does not — and
// note it is deliberately *outside* that middleware, because a signed-in visitor
// is a `guest`-middleware redirect away from the screen this exists to show.
// The two code screens that are only reachable from a state, reachable.
//
// The same problem as the two-factor challenge below, twice: a mailed second
// factor is served from a half-authenticated session, and the address
// confirmation from a signed-in account whose address is not confirmed yet.
// Visiting either URL cold is a redirect, and a driver that took the redirect
// for the screen would assert nothing while looking thorough.
//
// Both hand over to the **real** routes rather than rendering the views, because
// what these previews exist to show is the controller's answer — and the
// verification one leaves the demo user unverified, which nothing else in this
// workbench reads and `migrate-fresh` puts back.
Route::get('previews/auth/second-factor-code', function (Request $request): RedirectResponse {
    $user = WorkbenchUser::query()->orderBy('id')->first();

    abort_if($user === null, 404, 'No seeded user to stand in for a pending sign-in.');

    $request->session()->put('login.id', $user->getKey());
    $request->session()->put('login.remember', false);

    return redirect()->route('wire-auth.second-factor');
})->name('workbench.second-factor-code-preview');

Route::get('previews/auth/verify-email', function (): RedirectResponse {
    $user = WorkbenchUser::query()->orderBy('id')->first();

    abort_if($user === null, 404, 'No seeded user to stand in for an unconfirmed address.');

    $user->forceFill(['email_verified_at' => null])->save();

    Auth::login($user);

    return redirect()->route('verification.notice');
})->name('workbench.verify-email-preview');

Route::get('previews/auth/verify-email-code', function (): RedirectResponse {
    $user = WorkbenchUser::query()->orderBy('id')->first();

    abort_if($user === null, 404, 'No seeded user to stand in for an unconfirmed address.');

    $user->forceFill(['email_verified_at' => null])->save();

    Auth::login($user);

    return redirect()->route('wire-auth.verify-email-code');
})->name('workbench.verify-email-code-preview');

Route::get('previews/auth/two-factor', function (Request $request): RedirectResponse {
    $user = WorkbenchUser::query()->orderBy('id')->first();

    abort_if($user === null, 404, 'No seeded user to stand in for a pending sign-in.');

    $request->session()->put('login.id', $user->getKey());
    $request->session()->put('login.remember', false);

    return redirect()->route('two-factor.login');
})->name('workbench.two-factor-preview');

// A second device for the profile's browser-sessions card, reachable.
//
// The card lists rows of the `sessions` table, and a preview server browsed by
// one headless Chrome has exactly one of them — so the interesting half, a
// session that is *not* this one and a button that ends it, never appears. This
// puts one there and hands over to the real page, the way the auth previews
// above put a half-signed-in session in place before handing over to Fortify's.
//
// Re-runnable: the row is replaced rather than added to, so a driver that runs
// twice sees two sessions both times.
Route::get('previews/profile/browser-sessions', function (): RedirectResponse {
    $user = Auth::user();

    abort_if($user === null, 404, 'Nobody signed in to own a second session.');

    $table = (string) config('session.table', 'sessions');

    // Everything but the session asking, so a preview server that has been
    // browsed before shows two rows rather than a pile of abandoned ones.
    DB::table($table)
        ->where('user_id', $user->getAuthIdentifier())
        ->where('id', '!=', session()->getId())
        ->delete();
    DB::table($table)->insert([
        'id' => 'preview-other-device',
        'user_id' => $user->getAuthIdentifier(),
        'ip_address' => '203.0.113.7',
        'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
        'payload' => '',
        'last_activity' => now()->subMinutes(42)->getTimestamp(),
    ]);

    return redirect('/previews/routed/users/profile');
})->middleware(SignInDemoUser::class)->name('workbench.browser-sessions-preview');

// The route helper, on the real thing. Four Route::get() lines per resource used
// to be written by hand here; a resource now declares its pages and this
// registers them inside whatever group it is called in — the prefix, and any
// middleware or domain an application adds, stay the application's.
//
//   GET previews/routed/invoices                → wire.invoices.index
//   GET previews/routed/invoices/create         → wire.invoices.create
//   GET previews/routed/invoices/{record}       → wire.invoices.view
//   GET previews/routed/invoices/{record}/edit  → wire.invoices.edit  (can:invoices.update)
Route::middleware(SignInDemoUser::class)->prefix('previews/routed')->group(function (): void {
    Route::wireResources();
});

// Zones (ADR 0027), on the one resource that has pages. The same invoices
// mounted twice, and the only thing that makes them two mount points instead of
// one collision is `Route::name()`:
//
//   GET previews/zoned/business/invoices  → business.wire.invoices.index
//   GET previews/zoned/admin/invoices     → admin.wire.invoices.index
//
// What the driver is here to see is not the routes — a unit test reads those —
// but the palette in the layout above. It derives its zone while the page
// renders, keeps it across the Livewire search request, and must still send the
// user back into the zone they were in. `Zone::current()` answers nothing on
// that request, so a version that re-derived would land in the wrong zone while
// looking identical.
// Deliberately different membership, because that is the whole question a menu
// asks in a zone: `business` reaches invoices, `admin` reaches invoices and
// tasks, and neither reaches documents, which declares no pages at all. So the
// same four menu entries have a different number of live links in each.
//
// `overview` is in both, and it is each zone's landing page: the dashboard
// declares `routePrefix()` of ROOT, so its index adds no segment and lands on
// `previews/zoned/{zone}` itself rather than leaving the bare prefix a 404.
$zoneMembership = [
    'business' => ['overview', 'invoices'],
    'admin' => ['overview', 'invoices', 'tasks', 'setup', 'general', 'appearance'],
];

// Open to a guest on purpose — the drivers here read the menu, not the sign-in —
// so the panel's own `auth` is dropped by name, the one way to drop it.
foreach ($zoneMembership as $zone => $only) {
    Route::name($zone.'.')->prefix('previews/zoned/'.$zone)->withoutMiddleware('auth')->group(function () use ($only): void {
        Route::wireResources(only: $only);
    });
}

// A tenant zone, for verify-tenants and verify-tenant-onboarding (ADR 0040):
// companies in the path, the bare address sending the demo user to their first
// company, the projects of the company in the URL, and wire-module-tenants'
// profile and members screens beside them.
// One call: `tenant: 'path'` puts `{tenant}` after the prefix, adds the
// middleware that finds it and registers the bare address beside it.
Route::prefix('previews/tenants')->middleware(SignInDemoUser::class)->group(
    fn () => Route::wire('panel', zone: 'tenants', tenant: 'path', only: ['projects', 'company', 'members']),
);
// Registering a company and accepting an invitation: outside any company, and
// in a group with no name, since the invitation e-mail links to them by theirs.
Route::prefix('tenants')->middleware([SignInDemoUser::class, 'auth'])->group(fn () => Route::wire('tenants'));

// The page verify-record-preview frames: an application's frontend, standing in.
// Each serve is remembered, so the driver can tell a reload served what was saved
// — the frame itself is sandboxed into an opaque origin the host cannot read.
Route::get('previews/fixtures/invoice-frame/{invoice}', function (Invoice $invoice) {
    cache()->put('workbench.invoice-frame.served', $invoice->number);
    cache()->increment('workbench.invoice-frame.hits');

    return view('previews.fixtures.invoice-frame', ['invoice' => $invoice]);
});
Route::get('previews/fixtures/invoice-frame-served', fn () => response()->json([
    'number' => cache()->get('workbench.invoice-frame.served'),
    'hits' => (int) cache()->get('workbench.invoice-frame.hits', 0),
]));

// The invoices verify-unsaved-changes creates to prove a create page's save
// redirects, removed again so every other driver finds the seeded rows as they
// were. A fixture endpoint, not an application route: DELETE, no CSRF — the
// drivers call it with fetch() before and after the step.
Route::delete('previews/fixtures/unsaved-invoices', fn () => response()->json([
    'deleted' => Invoice::query()->where('number', 'like', 'UNSAVED-%')->delete(),
]))->withoutMiddleware(ValidateCsrfToken::class);

// The media library kept per tenant and opened outside every tenant, for
// verify-media-no-tenant: the admin zone of an application whose tenants live in
// a zone of their own. The library, the picker and the invoice form's media
// field each say there is no tenant here, instead of drawing an empty library.
Route::name('media-no-tenant.')->prefix('previews/media-no-tenant')->middleware([SignInDemoUser::class, ScopeMediaByTenant::class])->group(function (): void {
    Route::wireResources(only: ['media', 'invoices']);
});

// The admin zone's menu drawn as a bar under the header, for verify-topnav. Not
// in $zoneMembership: it is the same zone's pages in the other shape, not a
// third set of pages, and the zones preview below is about membership.
Route::name('bar.')->prefix('previews/zoned/bar')->middleware(UseBarNavigation::class)->withoutMiddleware('auth')->group(function () use ($zoneMembership): void {
    Route::wireResources(only: $zoneMembership['admin']);
});

// The demo, from the top: the dashboard in the admin shell, with its tour.
//
// One address to hand to somebody. It turns the demo tour on (a cookie, so it
// survives every navigation after this one — see WorkbenchServiceProvider::
// bootTours()) and forgets that the tour was ever finished, because the demo user
// is shared: without that, the second person to open the link would get a
// dashboard and no walkthrough, and the link would look broken.
//
// Lands on `admin`, not `business`: the admin zone is the one with the full
// sidebar, and the tour's first step points at the dashboard's entry in it.
Route::get('/previews/demo', function (): RedirectResponse {
    app(TourLedger::class)->forget(WorkbenchServiceProvider::demoTour(), Auth::user());

    return redirect('/previews/zoned/admin')->withCookie(cookie()->forever('wire-demo-tour', '1'));
})->name('workbench.demo');

// The menu of both zones, side by side (ADR 0027 open question 2). One catalogue,
// one set of entries, and the only difference is where each one points — which is
// what makes "should a zone hide what it cannot reach?" a question you can look
// at rather than argue about.
Route::get('/previews/zones', fn () => view('previews.zones', [
    'title' => $standalonePages['zones'][0],
    'subtitle' => $standalonePages['zones'][1],
    // Both zones in both modes, because the flag is the subject: the left column
    // is every registered entry with the ones this zone cannot reach greyed
    // out, the right is `linkedOnly` — the menu Filament would have shown,
    // reached without registering the resource twice.
    'menus' => collect(array_keys($zoneMembership))
        ->flatMap(fn (string $zone): array => [
            $zone.' · as registered' => app(Workspace::class)->navigation(zone: $zone),
            $zone.' · linkedOnly' => app(Workspace::class)->navigation(zone: $zone, linkedOnly: true),
        ])
        ->all(),
]));

foreach ($fieldPreviews as $field => $label) {
    Route::get('/previews/field-'.$field, fn () => view('previews.capture', [
        'title' => $label.' field',
        'subtitle' => 'Single '.$label.' field rendered through the Wire Forms runtime.',
        'component' => FieldPreview::class,
        'variant' => $field,
    ]));
}

// Two tables listing the same records on one page. Not in the capture list:
// it mounts three components rather than one, which is the point of it.
Route::get('/previews/table-two-tables', fn () => view('previews.two-tables', [
    'title' => 'Wire Table · three tables, one page',
    'subtitle' => 'The same users in three tables: a right-click opens the menu of the row it was on, never another table\'s menu for the same record, and the cell filter menu is not put off by a menu another table owns.',
]));

Route::redirect('/previews/forms', '/previews/forms-overview');
Route::redirect('/previews/table', '/previews/table-overview');
Route::redirect('/previews/sortable', '/previews/sortable-overview');
Route::redirect('/previews/core', '/previews/core-overview');
Route::redirect('/previews/widgets', '/previews/widgets-overview');
Route::redirect('/previews/infolists', '/previews/infolists-overview');

// The bundled Laravel Echo client, served only when the workbench is running
// with a Reverb behind it. Workbench-only: Echo is an application's dependency,
// never the package's, so no wire-* asset route carries it.
Route::get('/workbench/echo-bootstrap.js', function () {
    $file = dirname(__DIR__).'/resources/dist/echo-bootstrap.js';

    abort_unless(is_file($file), 404);

    return response()->file($file, ['Content-Type' => 'application/javascript']);
})->name('workbench.echo-bootstrap');
