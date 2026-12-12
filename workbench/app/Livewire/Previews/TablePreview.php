<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Previews;

use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\DeleteAction;
use NyonCode\WireCore\Actions\DeleteBulkAction;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireCore\Actions\ModalFooterAction;
use NyonCode\WireCore\Actions\ModalStep;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\Toggle;
use NyonCode\WireTable\Columns\BadgeColumn;
use NyonCode\WireTable\Columns\BooleanColumn;
use NyonCode\WireTable\Columns\ButtonColumn;
use NyonCode\WireTable\Columns\CheckboxColumn;
use NyonCode\WireTable\Columns\ColorColumn;
use NyonCode\WireTable\Columns\IconColumn;
use NyonCode\WireTable\Columns\ImageColumn;
use NyonCode\WireTable\Columns\MetricColumn;
use NyonCode\WireTable\Columns\MoneyColumn;
use NyonCode\WireTable\Columns\PhoneColumn;
use NyonCode\WireTable\Columns\PollColumn;
use NyonCode\WireTable\Columns\RatingColumn;
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Columns\SplitColumn;
use NyonCode\WireTable\Columns\StackedColumn;
use NyonCode\WireTable\Columns\TagsColumn;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Columns\ToggleColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Enums\ColumnFilterLayout;
use NyonCode\WireTable\Enums\FiltersLayout;
use NyonCode\WireTable\Export\ExportAction;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Export\TableExport;
use NyonCode\WireTable\Filters\DateFilter;
use NyonCode\WireTable\Filters\NumberRangeFilter;
use NyonCode\WireTable\Filters\QueryBuilderFilter;
use NyonCode\WireTable\Filters\SelectFilter;
use NyonCode\WireTable\Filters\TernaryFilter;
use NyonCode\WireTable\Filters\TextFilter;
use NyonCode\WireTable\Filters\TrashedFilter;
use NyonCode\WireTable\Support\InactiveRow;
use NyonCode\WireTable\Support\RecordAction;
use NyonCode\WireTable\Support\TableGestures;
use NyonCode\WireTable\Table;
use Workbench\App\Models\Document;
use Workbench\App\Models\GestureRow;
use Workbench\App\Models\GridLine;
use Workbench\App\Models\Invoice;
use Workbench\App\Models\InvoiceItem;
use Workbench\App\Models\Task;
use Workbench\App\Models\User;

class TablePreview extends Component
{
    use WithTable;

    public string $variant = 'overview';

    /** Variants backed by the Invoice → InvoiceItem relationship. */
    private const INVOICE_VARIANTS = [
        'subrows', 'summary', 'row-color',
        'subrows-flatten', 'subrows-limit', 'subrows-filter', 'subrows-fixed',
    ];

    /** Variants that expand only the first invoice (a single drill-down). */
    private const EXPAND_FIRST_VARIANTS = ['subrows', 'subrows-limit', 'subrows-filter', 'subrows-grand-total'];

    /** Whether the one-off expansion seed above has already been applied. */
    public bool $expansionSeeded = false;

    /**
     * A record-action variant with its row menus mounted on first open
     * (`Table::lazyRowMenus()`): the `-lazy-menus` suffix, stripped in mount().
     */
    public bool $lazyMenus = false;

    /** Whether the one-off modal auto-open below has already been applied. */
    public bool $modalSeeded = false;

    /**
     * Variants that exist to be the screenshot under one docs section: each
     * builds exactly the code printed above its marker, nothing more.
     */
    private const DOCS_VARIANTS = [
        'phone-column', 'badge-colors', 'badge-icons', 'badge-size',
        'boolean-basic', 'boolean-icons', 'boolean-labels', 'money-column',
        'text-column', 'metric-trend', 'poll-progress', 'filter-select',
        'filter-text', 'filter-date', 'undoable-delete', 'export-defaults',
        'subrows-grand-total',
    ];

    /** Variants that auto-open the header-action form modal for visual QA. */
    private const MODAL_VARIANTS = ['modal-form', 'modal-slideover-mobile', 'modal-slideover-compose', 'modal-fullscreen-mobile', 'modal-wizard', 'modal-nested'];

    /** Variants backed by the GestureRow selection-gesture fixtures. */
    private const GESTURE_VARIANTS = ['selection-gestures', 'selection-gestures-paged', 'selection-only', 'gestures-poll', 'gestures-live', 'gestures-live-broadcast', 'gestures-poll-url', 'sticky-header', 'sticky-header-page', 'sticky-actions', 'selection-row-delete'];

    /**
     * Variants of the users table that exist to show whole-row interaction, and
     * therefore ask for the (opt-in) gesture layer. Every other users-table
     * variant stays on the shipped default on purpose — a preview of an
     * ordinary table should look like one.
     */
    private const RECORD_ACTION_VARIANTS = ['record-actions', 'record-actions-dual', 'record-actions-keyboard'];

    public function mount(string $variant = 'overview'): void
    {
        $this->variant = $variant;

        // The undo screenshot deletes two documents. Bring back whatever an
        // earlier capture left in the bin, so every load starts from the same
        // four — the two seeded as archived stay where the seeder put them.
        if ($variant === 'undoable-delete') {
            Document::onlyTrashed()
                ->whereNotIn('title', ['Legacy onboarding', 'Old pricing sheet'])
                ->restore();
        }

        if (str_ends_with($this->variant, '-lazy-menus')) {
            $this->lazyMenus = true;
            $this->variant = str_replace('-lazy-menus', '', $this->variant);
        }

        // Verification aid: the *-tablet variants raise the mobile-sheet
        // breakpoint to md so tablet-width screenshots show the sheet.
        if (str_ends_with($variant, '-tablet')) {
            config(['wire-core.mobile.breakpoint' => 'md']);
            $this->variant = str_replace('-tablet', '', $variant);
        }
    }

    /**
     * Seed expand/selection state after WithTable boots its state container,
     * so each variant renders in the state the screenshot needs.
     */
    public function booted(): void
    {
        if (in_array($this->variant, ['selection', 'stacked-selection'], true)) {
            $this->tableState->set('selection.records', User::query()
                ->orderBy('id')
                ->limit(3)
                ->pluck('id')
                ->map(fn (int $id): string => (string) $id)
                ->all());

            return;
        }

        if (in_array($this->variant, self::MODAL_VARIANTS, true)) {
            // booted() runs on every request; seed the auto-open exactly once.
            // Counting open frames instead would re-open the modal on the very
            // request that opens it by hand — close it, click "Invite user",
            // and booted() would stack a second copy under the one the click
            // mounts. A flag survives the roundtrip; the frame count does not
            // say whether the seed already happened.
            if (! $this->modalSeeded) {
                $this->modalSeeded = true;

                $this->openHeaderActionModal('invite');
            }

            return;
        }

        if (in_array($this->variant, self::EXPAND_FIRST_VARIANTS, true)) {
            // booted() runs on every request; seed once, or the screenshot state
            // is re-applied on each roundtrip and the preview cannot be clicked
            // (every expand/collapse would be undone before it renders).
            if ($this->expansionSeeded) {
                return;
            }

            $this->expansionSeeded = true;

            $this->tableState->set('rows.expanded', Invoice::query()
                ->orderBy('id')
                ->limit(1)
                ->pluck('id')
                ->map(fn (int $id): string => (string) $id)
                ->all());
        }
    }

    public function table(Table $table): Table
    {
        if ($this->variant === 'editable-numeric') {
            return $this->numericCellsTable($table);
        }

        if (in_array($this->variant, self::DOCS_VARIANTS, true)) {
            return $this->docsSectionTable($table);
        }

        if (in_array($this->variant, self::INVOICE_VARIANTS, true)) {
            return match ($this->variant) {
                'summary' => $this->summaryTable($table),
                'row-color' => $this->rowColorTable($table),
                default => $this->subRowsTable($table),
            };
        }

        if ($this->variant === 'column-filters') {
            return $this->columnFiltersTable($table);
        }

        if ($this->variant === 'column-filters-popover') {
            return $this->columnFiltersPopoverTable($table);
        }

        if ($this->variant === 'column-filters-row-operators') {
            return $this->columnFiltersPopoverTable($table)->columnFilterLayout(ColumnFilterLayout::Row);
        }

        if ($this->variant === 'column-filters-value-list') {
            return $this->columnFiltersTable($table)
                ->columnFilterLayout(ColumnFilterLayout::Popover)
                ->columns([
                    TextColumn::make('name')->label('Name')->filterable()->filterOperators(),
                    BadgeColumn::make('role')->label('Role')->filterAsValueList(),
                ]);
        }

        if ($this->variant === 'filters-above') {
            return $this->filtersAboveTable($table);
        }

        if ($this->variant === 'split-columns') {
            return $this->splitColumnsTable($table);
        }

        if ($this->variant === 'saved-views') {
            return $this->savedViewsTable($table);
        }

        if ($this->variant === 'collapsible-groups') {
            return $this->collapsibleGroupsTable($table);
        }

        if ($this->variant === 'empty-state') {
            return $this->emptyStateTable($table);
        }

        if ($this->variant === 'image-gallery') {
            return $this->imageGalleryTable($table);
        }

        if (in_array($this->variant, ['editable-fill', 'editable-fill-selectable', 'editable-fill-paged', 'editable-live', 'editable-row-partials'], true)) {
            return $this->editableFillTable($table);
        }

        if ($this->variant === 'editable-errors') {
            // A cell whose rule fails on purpose, with a message long enough to
            // wrap: where it lands — under the input, as wide as it, with the
            // row grown around it and nothing in the row moved — is a browser
            // fact, so verify-editable-error-placement.mjs drives it. The second
            // input is the neighbour that must stay where it is.
            return $table
                ->model(User::class)
                ->columns([
                    TextColumn::make('name')->label('Name'),
                    TextInputColumn::make('email')->label('Email')
                        ->rules(['numeric'])
                        ->liveValidation()
                        ->validationMessages(['numeric' => 'Enter a year (2026), a month and year (4.2026) or a valid date (15.03.2026).']),
                    TextInputColumn::make('bio')->label('Bio'),
                ])
                ->searchable(false)
                ->paginated(false);
        }

        if ($this->variant === 'inactive-rows') {
            return $this->inactiveRowsTable($table);
        }

        if ($this->variant === 'row-scoped-saves') {
            return $this->rowScopedSavesTable($table);
        }

        if ($this->variant === 'scoped-answers') {
            return $this->scopedAnswersTable($table);
        }

        if (in_array($this->variant, ['lean-rows', 'lean-rows-classic'], true)) {
            return $this->leanRowsTable($table)->leanRows($this->variant === 'lean-rows');
        }

        if ($this->variant === 'select-cells') {
            return $this->selectCellsTable($table);
        }

        if ($this->variant === 'column-layout') {
            // Wider than the page on purpose, so pinning has something to scroll
            // past: drag a header's edge, pin a column from the view menu.
            return $table
                ->model(User::class)
                ->selectable()
                ->columns([
                    TextColumn::make('name')->label('Name')->pinned(),
                    TextColumn::make('email')->label('Email')->width('320px'),
                    TextColumn::make('role')->label('Role')->width('260px'),
                    TextColumn::make('bio')->label('Bio')->width('480px'),
                    TextColumn::make('created_at')->label('Joined')->width('260px'),
                ])
                ->rememberColumns('preview-column-layout')
                ->resizableColumns()
                ->pinnableColumns()
                ->searchable(false)
                ->paginated(false);
        }

        if (in_array($this->variant, ['column-surfaces', 'trashed-filter', 'ternary-range-filters'], true)) {
            return $this->documentsTable($table);
        }

        if ($this->variant === 'display-columns') {
            return $this->displayColumnsTable($table);
        }

        if (in_array($this->variant, self::GESTURE_VARIANTS, true)) {
            return $this->gestureTable($table);
        }

        $table = $this->usersTable($table);

        if ($this->variant === 'paginated') {
            $table->paginated()->perPage(3);
        }

        // `layout('list')` — the card rendering as the *only* rendering, at every
        // width, rather than the mobile half of a stacked table. Selection off
        // and the row verbs folded behind one trigger, because that is the shape
        // the layout is for: a list you read and act on one item at a time.
        //
        // `bulkActions([])` as well as `selectable(false)`: `isSelectable()` is
        // true while either is set, so turning the flag off on a table that
        // declares bulk actions turns nothing off.
        if ($this->variant === 'list') {
            $table
                ->layout('list')
                ->selectable(false)
                ->bulkActions([])
                ->collapseActionsOnMobile(threshold: 1);
        }

        // Stacked cards + selection + more rows than one page: what the card
        // select-all strip, the "select all matching" escalation and the mobile
        // sort control need in order to be visible at all. Applied after
        // usersTable(), whose chain ends with ->paginated(false).
        if ($this->variant === 'stacked-selection') {
            // Sorted by id so the first page is the same two records the
            // pre-seeded selection in booted() picks. Without it the page order
            // comes from timestamps the seeder generates relative to today, and
            // whether the strip starts fully checked or mixed changes with the
            // day the database was rebuilt.
            $table->stackedOnMobile()->paginated()->perPage(2)->defaultSort('id', 'asc');
        }

        return $table;
    }

    /**
     * One table per docs section, written as the code the section prints —
     * labels, values, colours and icons — so the screenshot under it is what
     * that code draws. Change one side and change the other.
     */
    private function docsSectionTable(Table $table): Table
    {
        return match ($this->variant) {
            // docs/table/columns/phone.md — Basic Usage
            'phone-column' => $table
                ->model(User::class)
                ->columns([
                    TextColumn::make('name')->label('Name'),
                    PhoneColumn::make('phone')->label('Phone'),
                ])
                ->searchable(false)
                ->paginated(false),

            // docs/table/columns/badge.md — Basic Usage
            'badge-colors' => $table
                ->model(Task::class)
                ->columns([
                    TextColumn::make('title')->label('Task'),
                    BadgeColumn::make('status')
                        ->label('Status')
                        ->colors([
                            'todo' => 'gray',
                            'in_progress' => 'info',
                            'review' => 'primary',
                            'blocked' => 'danger',
                            'done' => 'success',
                        ]),
                ])
                ->searchable(false)
                ->paginated(false),

            // docs/table/columns/badge.md — With Icons
            'badge-icons' => $table
                ->model(Task::class)
                ->columns([
                    TextColumn::make('title')->label('Task'),
                    BadgeColumn::make('priority')
                        ->label('Priority')
                        ->colors([
                            'high' => 'danger',
                            'medium' => 'warning',
                            'low' => 'gray',
                        ])
                        ->icons([
                            'high' => 'arrow-up',
                            'medium' => 'minus',
                            'low' => 'arrow-down',
                        ]),
                ])
                ->searchable(false)
                ->paginated(false),

            // docs/table/columns/badge.md — Size
            'badge-size' => $table
                ->model(Task::class)
                ->columns([
                    TextColumn::make('title')->label('Task'),
                    BadgeColumn::make('status')->label('Status')->size('xs'),
                    BadgeColumn::make('priority')->label('Priority')->size('lg'),
                ])
                ->searchable(false)
                ->paginated(false),

            // docs/table/columns/boolean.md — Basic Usage
            'boolean-basic' => $table
                ->model(User::class)
                ->columns([
                    TextColumn::make('name')->label('Name'),
                    BooleanColumn::make('is_active')->label('Active'),
                    BooleanColumn::make('email_verified_at')->label('Verified'),
                ])
                ->searchable(false)
                ->paginated(false),

            // docs/table/columns/boolean.md — Custom Icons & Colors
            'boolean-icons' => $table
                ->model(Task::class)
                ->columns([
                    TextColumn::make('title')->label('Task'),
                    BooleanColumn::make('completed')
                        ->label('Completed')
                        ->trueIcon('check-circle')
                        ->falseIcon('x-circle')
                        ->trueColor('success')
                        ->falseColor('danger'),
                ])
                ->searchable(false)
                ->paginated(false),

            // docs/table/columns/boolean.md — With Labels
            'boolean-labels' => $table
                ->model(Document::class)
                ->columns([
                    TextColumn::make('title')->label('Document'),
                    BooleanColumn::make('is_published')
                        ->label('State')
                        ->labels('Published', 'Draft'),
                ])
                ->searchable(false)
                ->paginated(false),

            // docs/table/columns/money.md — Basic Usage
            'money-column' => $table
                ->model(InvoiceItem::class)
                ->columns([
                    TextColumn::make('product')->label('Product'),
                    MoneyColumn::make('unit_price')->label('Unit price'),
                    MoneyColumn::make('line_total')->label('Line total (CZK)')->withoutCurrency(),
                ])
                ->searchable(false)
                ->paginated()
                ->perPage(5),

            // docs/table/columns/text.md — Basic Usage
            'text-column' => $table
                ->model(User::class)
                ->columns([
                    TextColumn::make('name')
                        ->sortable()
                        ->searchable(),
                    TextColumn::make('email')
                        ->searchable()
                        ->copyable()
                        ->copyMessage('Copied!')
                        ->icon('mail'),
                ])
                ->paginated(false),

            // docs/table/columns/metric.md — Adding a trend
            'metric-trend' => $table
                ->model(Invoice::class)
                ->columns([
                    TextColumn::make('number')->label('Invoice')->sortable(),
                    TextColumn::make('customer')->label('Customer'),
                    MetricColumn::make('items_total')
                        ->sums('items', 'line_total')
                        ->numeric(0)
                        ->label('Invoiced')
                        ->trend(fn (Invoice $record): array => $record->monthly_totals),
                ])
                ->searchable(false)
                ->defaultSort('number', 'desc')
                ->paginated()
                ->perPage(5),

            // docs/table/columns/poll.md — Progress Bar Preset
            'poll-progress' => $table
                ->model(Task::class)
                ->columns([
                    TextColumn::make('title')->label('Task'),
                    PollColumn::make('progress')
                        ->label('Progress')
                        ->forProgress()
                        ->intervalSeconds(2)
                        ->stopWhen(fn ($record) => $record->progress >= 100),
                ])
                ->searchable(false)
                ->paginated(false),

            // docs/table/filters/select.md, text.md, date.md — one filter each,
            // over the same invoice list.
            'filter-select', 'filter-text', 'filter-date' => $this->invoiceFilterTable($table),

            // docs/table/actions.md — Taking A Delete Back
            'undoable-delete' => $table
                ->model(Document::class)
                ->columns([
                    TextColumn::make('title')->label('Document'),
                    TagsColumn::make('tags')->label('Tags'),
                ])
                ->bulkActions([
                    DeleteBulkAction::make()
                        ->undoable()
                        ->action(fn ($records) => $records->each->delete()),
                ])
                ->searchable(false)
                ->paginated(false),

            // docs/table/exports.md — Configure Export Defaults
            'export-defaults' => $table
                ->model(User::class)
                ->columns([
                    TextColumn::make('name')->label('Name')->searchable()->sortable(),
                    TextColumn::make('email')->label('Email')->searchable(),
                    TextColumn::make('role')->label('Role'),
                ])
                ->headerActions([
                    ExportAction::makeExport()
                        ->formats([ExportFormat::Csv, ExportFormat::Excel])
                        ->exportConfig(
                            TableExport::make()
                                ->fileName('users')
                                ->delimiter(';')
                                ->withHeadings()
                        ),
                ])
                ->paginated(false),

            // docs/table/summaries.md — Grand Totals From Sub-Row Columns
            'subrows-grand-total' => $table
                ->model(Invoice::class)
                ->columns([
                    TextColumn::make('number')->label('Invoice'),
                    TextColumn::make('customer')->label('Customer'),
                    BadgeColumn::make('status')
                        ->label('Status')
                        ->colors(['paid' => 'success', 'pending' => 'warning', 'overdue' => 'danger']),
                ])
                ->subRows('items')
                ->subRowColumns([
                    TextColumn::make('product')->label('Product'),
                    TextColumn::make('line_total')
                        ->label('Line total')
                        ->suffix(' Kč')
                        ->summaryDecimals(0)
                        ->summarizeSum('Subtotal', scope: 'subRows')
                        ->summarizeSum('Grand total'),
                ])
                ->searchable(false)
                ->paginated()
                ->perPage(3),
        };
    }

    /**
     * Numeric inline cells: an integer, a fixed-decimal step and a plain text
     * cell beside them. Focusing one and leaving it unchanged must write
     * nothing (verify-editable-numeric.mjs).
     */
    private function numericCellsTable(Table $table): Table
    {
        return $table
            ->model(InvoiceItem::class)
            ->columns([
                TextInputColumn::make('product')->label('Product'),
                TextInputColumn::make('quantity')->label('Qty')->numeric(),
                TextInputColumn::make('unit_price')->label('Unit price')->decimal(2),
            ])
            ->selectable()
            ->gestures()
            ->rowPartials()
            ->searchable(false)
            ->paginated()
            ->perPage(5);
    }

    /**
     * The invoice list the filter pages photograph with the panel open. Each
     * variant carries the one filter its page prints, so the panel in the shot
     * holds exactly that filter.
     */
    private function invoiceFilterTable(Table $table): Table
    {
        return $table
            ->model(Invoice::class)
            ->columns([
                TextColumn::make('number')->label('Invoice'),
                TextColumn::make('customer')->label('Customer'),
                BadgeColumn::make('status')->label('Status')->colors($this->statusColors()),
                TextColumn::make('issued_at')->label('Issued')->date(),
            ])
            ->filters(match ($this->variant) {
                'filter-select' => [
                    SelectFilter::make('status')
                        ->options([
                            'paid' => 'Paid',
                            'pending' => 'Pending',
                            'overdue' => 'Overdue',
                        ]),
                ],
                'filter-text' => [
                    TextFilter::make('customer'),
                ],
                default => [
                    DateFilter::make('issued_at')
                        ->label('Issued')
                        ->presets(),
                ],
            })
            ->searchable(false)
            ->defaultSort('number', 'asc')
            ->paginated()
            ->perPage(5);
    }

    /**
     * Sub-rows showcase. Variant tweaks: flatten, limit (show-more), and
     * filterable child rows.
     */
    private function subRowsTable(Table $table): Table
    {
        $filterable = $this->variant === 'subrows-filter';
        $searchable = $this->variant === 'subrows-fixed';

        $table
            ->model(Invoice::class)
            ->columns([
                TextColumn::make('number')->label('Invoice')->sortable()->searchable($searchable),
                TextColumn::make('customer')->label('Customer')->searchable($searchable),
                BadgeColumn::make('status')->label('Status')->colors($this->statusColors()),
                $this->invoiceTotalColumn(),
            ])
            ->defaultSort('number', 'asc')
            ->paginated()
            ->perPage(4)
            ->stackedOnMobile()
            ->subRows('items')
            ->subRowColumns($this->invoiceItemColumns($filterable))
            ->subRowsSortable(default: 'line_total', direction: 'desc')
            ->subRowActions([
                Action::make('edit')->label('Edit')->icon('pencil')->color('primary'),
                DeleteAction::make()->action(fn ($record) => $record->delete()),
            ]);

        if ($this->variant === 'subrows-flatten') {
            $table->subRowsDefaultExpanded();
        }

        if ($this->variant === 'subrows-limit') {
            $table->subRowsLimit(2);
        }

        // Always open, no toggle — and only on invoices that have items and are
        // not overdue. Searching "Acme" (the overdue one) leaves a page where no
        // row has sub-rows, which drops the expander column altogether.
        if ($this->variant === 'subrows-fixed') {
            $table->subRowsExpandable(false)
                ->subRowsHideWhenEmpty()
                ->subRowsVisible(fn (Invoice $invoice) => $invoice->status !== 'overdue');
        }

        if ($filterable) {
            $table->subRowsFilterable();
        }

        return $table;
    }

    /**
     * Summary showcase: rollup totals per invoice, a multi-aggregate footer
     * (sum + average), and the page/all scope toggle.
     */
    private function summaryTable(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->model(Invoice::class)
            ->columns([
                TextColumn::make('number')->label('Invoice')->sortable(),
                TextColumn::make('customer')->label('Customer'),
                BadgeColumn::make('status')->label('Status')->colors($this->statusColors()),
                TextColumn::make('items_count')
                    ->label('Items')
                    ->counts('items')
                    ->numeric(0)
                    ->alignment('right')
                    ->summarizeSum('Total items'),
                $this->invoiceTotalColumn()
                    ->summarizeAvg('Average'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'paid' => 'Paid',
                        'pending' => 'Pending',
                        'overdue' => 'Overdue',
                    ]),
            ])
            ->defaultSort('number', 'asc')
            ->searchable()
            ->paginated()
            ->perPage(4);
    }

    /**
     * Conditional whole-row coloring: each invoice row is tinted by its status
     * (overdue → danger, pending → warning, paid → success) via a rowColor()
     * Closure, plus a rowClass() Closure emphasising overdue rows.
     */
    private function rowColorTable(Table $table): Table
    {
        return $table
            ->model(Invoice::class)
            ->columns([
                TextColumn::make('number')->label('Invoice')->sortable(),
                TextColumn::make('customer')->label('Customer'),
                BadgeColumn::make('status')->label('Status')->colors($this->statusColors()),
                $this->invoiceTotalColumn(),
            ])
            ->rowColor(fn (Invoice $record) => match ($record->status) {
                'overdue' => 'danger',
                'pending' => 'warning',
                'paid' => 'success',
                default => null,
            })
            ->rowClass(fn (Invoice $record) => $record->status === 'overdue' ? 'font-semibold' : null)
            ->defaultSort('number', 'asc')
            ->striped()
            ->stackedOnMobile()
            ->paginated(false);
    }

    /**
     * The empty state with a way out of it. Three surfaces in one preview: a
     * link action (static url), an inline one, and one that opens a modal form
     * — all record-less, and all repeated in the stacked card layout, which is
     * what the phone width shows.
     */
    private function emptyStateTable(Table $table): Table
    {
        return $table
            // No user has this role, so the table is genuinely empty rather
            // than emptied by a filter — the state the actions belong to.
            ->query(User::query()->whereRaw('1 = 0'))
            ->columns([
                TextColumn::make('name')->label('Name'),
                TextColumn::make('email')->label('Email'),
            ])
            ->searchable(false)
            ->paginated(false)
            ->stackedOnMobile()
            ->emptyState(
                heading: 'No users yet',
                description: 'Invite the first one to get started.',
                icon: 'outline:users',
            )
            ->emptyStateActions([
                Action::make('docs')
                    ->label('Read the guide')
                    ->icon('outline:book-open')
                    ->outlined()
                    ->url('/docs'),
                Action::make('inviteFirst')
                    ->label('Invite a user')
                    ->icon('outline:plus')
                    ->form(fn () => [
                        TextInput::make('name')->label('Name')->required(),
                        TextInput::make('email')->label('Email')->email()->required(),
                    ])
                    ->modalHeading('Invite a user')
                    ->action(fn () => null),
            ]);
    }

    /**
     * Per-column header filters showcase: a text filter, a single-select, the
     * new multi-select (checkbox dropdown), and a boolean filter — each rendered
     * inline in the header row.
     */
    /**
     * Saved views on a real table: searchable, sortable, filterable, with
     * toggleable columns — everything a view carries, so a saved one has
     * something to restore that a driver test cannot show.
     */
    /**
     * V2.5 LT: grouped rows a user can fold away.
     *
     * On a real grouping — invoices by customer — because the point is what
     * happens to the rows under a header, and that needs more than one group
     * with more than one row in it.
     */
    private function collapsibleGroupsTable(Table $table): Table
    {
        return $table
            ->model(Invoice::class)
            ->paginated(false)
            ->defaultSort('number')
            ->columns([
                TextColumn::make('number')->label('Number')->sortable(),
                BadgeColumn::make('status')->label('Status'),
            ])
            ->groupBy('customer')
            ->collapsibleGroups();
    }

    private function savedViewsTable(Table $table): Table
    {
        return $table
            ->model(User::class)
            ->searchable()
            ->paginated()
            ->perPage(5)
            ->columns([
                TextColumn::make('name')->label('Name')->sortable()->toggleable(),
                TextColumn::make('email')->label('Email')->toggleable(),
                BadgeColumn::make('role')->label('Role')->sortable()->toggleable(),
            ])
            ->rememberColumns('preview-saved-views')
            ->savedViews();
    }

    /**
     * A split column registered under a name for the group it draws.
     *
     * `identity` is not an attribute of User, which is the whole point: the
     * header is clickable because a *child* is sortable, so the click has to
     * order by that child. Ordering by the header's own name reached SQL as
     * `order by users.identity` and raised "no such column" — with no preview
     * for a split anywhere in the workbench, only a unit test could see it.
     *
     * It also carries the two settings a vertical split could not previously
     * express: `gap('sm')` used to build `gap-sm`, a class Tailwind never
     * generates, and `alignStart()` was dropped entirely by the partial's
     * vertical branch.
     */
    private function splitColumnsTable(Table $table): Table
    {
        return $table
            ->model(User::class)
            ->columns([
                SplitColumn::split([
                    TextColumn::make('name')->label('Name')->sortable(),
                    TextColumn::make('email')->label('Email')->textSize('sm')->textColor('muted'),
                ], 'identity')->vertical()->gap('sm')->alignStart()->label('Identity'),
                BadgeColumn::make('role')->label('Role'),
            ])
            ->searchable(false)
            ->paginated(false);
    }

    /**
     * The filter panel above the rows (collapsible), in two columns, deferred
     * behind Apply — with an operator picker, a counted status list and date
     * presets inside it.
     */
    private function filtersAboveTable(Table $table): Table
    {
        return $table
            ->model(Invoice::class)
            ->columns([
                TextColumn::make('number')->label('Invoice')->sortable(),
                TextColumn::make('customer')->label('Customer'),
                BadgeColumn::make('status')->label('Status')->colors($this->statusColors()),
                TextColumn::make('issued_at')->label('Issued')->date(),
            ])
            ->filters([
                TextFilter::make('customer')->label('Customer')->operators(),
                SelectFilter::make('status')->label('Status')->multiple()
                    ->options(['paid' => 'Paid', 'pending' => 'Pending', 'overdue' => 'Overdue'])
                    ->operators()
                    ->withCounts(),
                DateFilter::make('issued_at')->label('Issued')->presets(),
                QueryBuilderFilter::make('conditions')->label('Conditions')->constraints([
                    TextFilter::make('customer')->label('Customer'),
                    TextFilter::make('number')->label('Invoice'),
                    SelectFilter::make('status')->label('Status')
                        ->options(['paid' => 'Paid', 'pending' => 'Pending', 'overdue' => 'Overdue']),
                    DateFilter::make('issued_at')->label('Issued'),
                ]),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(3)
            ->deferFilters()
            ->defaultSort('number', 'asc')
            ->searchable()
            ->paginated(false);
    }

    /**
     * ColumnFilterLayout::Popover: a funnel per filterable column, the filter in
     * a panel of its own, with the operator picker on the text and role filters.
     */
    private function columnFiltersPopoverTable(Table $table): Table
    {
        return $this->columnFiltersTable($table)
            ->columnFilterLayout(ColumnFilterLayout::Popover)
            ->cellFilterMenu()
            ->columns([
                TextColumn::make('name')->label('Name')->sortable()
                    ->filterable()
                    ->filterOperators(),
                TextColumn::make('email')->label('Email')
                    ->filterable()
                    ->filterOperators(['contains', 'not_contains', 'ends_with', 'is_empty', 'is_not_empty']),
                BadgeColumn::make('role')
                    ->label('Role')
                    ->colors([
                        'admin' => 'primary',
                        'manager' => 'info',
                        'editor' => 'warning',
                        'viewer' => 'gray',
                    ])
                    ->filterAsMultiSelect([
                        'admin' => 'Administrator',
                        'manager' => 'Manager',
                        'editor' => 'Editor',
                        'viewer' => 'Viewer',
                    ], 'Any role')
                    ->filterOperators()
                    ->filterWithCounts(),
                BooleanColumn::make('is_active')->label('Active')
                    ->filterAsBoolean('Active', 'Inactive'),
                TextColumn::make('created_at')->label('Joined')
                    ->date()
                    ->filterPresets(),
            ]);
    }

    private function columnFiltersTable(Table $table): Table
    {
        return $table
            ->model(User::class)
            ->columns([
                TextColumn::make('name')->label('Name')->sortable()
                    ->filterable(), // text filter (LIKE)
                TextColumn::make('email')->label('Email')
                    ->filterable(),
                BadgeColumn::make('role')
                    ->label('Role')
                    ->colors([
                        'admin' => 'primary',
                        'manager' => 'info',
                        'editor' => 'warning',
                        'viewer' => 'gray',
                    ])
                    ->filterAsMultiSelect([
                        'admin' => 'Administrator',
                        'manager' => 'Manager',
                        'editor' => 'Editor',
                        'viewer' => 'Viewer',
                    ], 'Any role'), // NEW: pick several roles → whereIn
                BooleanColumn::make('is_active')->label('Active')
                    ->filterAsBoolean('Active', 'Inactive'),
            ])
            ->searchable(false)
            ->paginated(false);
    }

    /**
     * Original users table (overview + selection variants).
     */
    /**
     * ImageColumn gallery: an array state renders every image, stacked ones
     * overlap and a stackLimit summarises the rest as a "+N" chip.
     */
    private function imageGalleryTable(Table $table): Table
    {
        // Deterministic, dependency-free avatars — an <svg> data URI, so the
        // preview never waits on (or is broken by) a remote image host.
        $avatar = static fn (string $hue): string => 'data:image/svg+xml;utf8,'.rawurlencode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect width="40" height="40" fill="'.$hue.'"/></svg>'
        );

        $palette = ['#6366f1', '#10b981', '#f59e0b', '#ef4444', '#06b6d4', '#a855f7'];

        return $table
            ->model(User::class)
            ->columns([
                TextColumn::make('name')->label('Name'),
                ImageColumn::make('single')
                    ->label('Single')
                    ->circular()
                    ->state(fn ($record) => $avatar($palette[0])),
                ImageColumn::make('gallery')
                    ->label('Gallery')
                    ->state(fn ($record) => array_map($avatar, array_slice($palette, 0, 3))),
                ImageColumn::make('team')
                    ->label('Stacked (limit 3)')
                    ->circular()
                    ->stacked()
                    ->stackLimit(3)
                    // 6 avatars against a limit of 3 => three images plus "+3".
                    ->state(fn ($record) => array_map($avatar, $palette)),
            ])
            ->searchable(false)
            ->paginated(false);
    }

    /**
     * Inline editing plus the Excel-style fill handle.
     *
     * Every editable column type is present because each dehydrates its state
     * differently and the drag must survive all three; `email` opts out with
     * ->fillable(false), so the handle must never appear on it.
     *
     * The `editable-fill-selectable` variant adds `selectable()` on top. It is a
     * fixture in its own right, not a nicer version of the other one: the fill
     * handle wraps the table in an x-data INSIDE the selection root, so every
     * selection expression on this table evaluates in a scope stack whose
     * innermost component is the fill handle — and both gestures drag over the
     * same rows with the same pointer. Nothing but a browser can tell whether
     * the two stay out of each other's way.
     *
     * The `editable-fill-paged` variant adds pagination, which no other editable
     * fixture had. Inline editing and a page-size select are what makes one
     * Livewire commit carry both a state change and a call that answers with no
     * HTML: `updateTableCell()` skips the render on purpose, and a per-page
     * change riding along in that same commit used to be swallowed with it.
     */
    /**
     * The display/edit column surfaces that need their own fixture: a stored CSS
     * color, a numeric score, a tag list, an inline-editable checkbox — and, in
     * the trashed-filter variant, the soft-delete scope switch.
     */
    private function documentsTable(Table $table): Table
    {
        $table
            ->model(Document::class)
            ->columns([
                TextColumn::make('title')->label('Document')->sortable(),
                ColorColumn::make('brand_color')->label('Brand')->copyable(),
                RatingColumn::make('score')->label('Score')->allowHalf()->showValue(),
                TagsColumn::make('tags')->label('Tags')->limitList(3)->colors([
                    'design' => 'primary',
                    'sales' => 'success',
                    'archive' => 'gray',
                ]),
                CheckboxColumn::make('is_published')->label('Published'),
            ])
            ->searchable(false)
            ->paginated(false)
            ->defaultSort('id', 'asc');

        if ($this->variant === 'trashed-filter') {
            $table->filters([
                TrashedFilter::make('trashed')->label('Records'),
            ]);
        }

        if ($this->variant === 'ternary-range-filters') {
            $table->filters([
                TernaryFilter::make('is_published')
                    ->label('Published')
                    ->trueLabel('Published only')
                    ->falseLabel('Drafts only'),
                NumberRangeFilter::make('score')
                    ->label('Score')
                    ->min(0)
                    ->max(5)
                    ->step(0.5),
            ]);
        }

        return $table;
    }

    /**
     * The read-only columns that draw something other than text: a stacked
     * name over a detail, a state as an icon, a count
     * from a relation, a state that polls, and a button per row.
     */
    private function displayColumnsTable(Table $table): Table
    {
        return $table
            ->model(Invoice::class)
            ->columns([
                StackedColumn::make('customer_stack')
                    ->label('Customer')
                    ->primary('customer')
                    ->secondary('number'),
                IconColumn::make('status')
                    ->label('Paid')
                    ->icons([
                        'paid' => 'check-circle',
                        'pending' => 'clock',
                        'overdue' => 'exclamation-triangle',
                    ])
                    ->colors([
                        'paid' => 'success',
                        'pending' => 'warning',
                        'overdue' => 'danger',
                    ]),
                MetricColumn::make('items_count')->counts('items')->label('Lines'),
                PollColumn::make('status')
                    ->label('Payment')
                    ->badge()
                    ->intervalSeconds(30)
                    ->stateDisplays([
                        'pending' => 'Waiting for payment',
                        'paid' => 'Settled',
                        'overdue' => 'Reminder sent',
                    ])
                    ->colors([
                        'pending' => 'warning',
                        'paid' => 'success',
                        'overdue' => 'danger',
                    ]),
                ButtonColumn::make('open')
                    ->label('')
                    ->buttonLabel('Open')
                    ->buttonIcon('outline:eye')
                    ->buttonColor('primary')
                    ->actionUrl(fn () => '#'),
            ])
            ->searchable(false)
            ->paginated()
            ->perPage(5)
            ->defaultSort('id', 'asc');
    }

    /**
     * SelectColumn in each of its shapes: the searchable combobox (a touch list
     * on a phone), the browser's own <select>, a list the user can add to, and
     * a multiple one that writes as its list closes.
     */
    private function selectCellsTable(Table $table): Table
    {
        return $table
            ->model(Task::class)
            ->columns([
                TextColumn::make('title')->label('Task'),
                SelectColumn::make('status')
                    ->label('Status')
                    ->options(['todo' => 'To do', 'in_progress' => 'In progress', 'review' => 'Review', 'done' => 'Done', 'blocked' => 'Blocked'])
                    ->searchableOptions()
                    ->touchOnMobile(),
                SelectColumn::make('priority')
                    ->label('Priority (native)')
                    ->options(['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'])
                    ->native(),
                SelectColumn::make('owner_name')
                    ->label('Owner')
                    ->options(fn () => Task::query()->distinct()->orderBy('owner_name')->pluck('owner_name', 'owner_name')->all())
                    ->searchableOptions()
                    ->createOptionForm([TextInput::make('name')->label('Name')->required()->maxLength(60)])
                    ->createOptionUsing(fn (array $data): string => trim($data['name'])),
                SelectColumn::make('labels')
                    ->label('Labels')
                    ->multiple()
                    ->selectablePlaceholder()
                    ->options(['bug' => 'Bug', 'feature' => 'Feature', 'docs' => 'Docs', 'ops' => 'Ops']),
            ])
            ->searchable(false)
            ->paginated(false);
    }

    private function editableFillTable(Table $table): Table
    {
        $table
            ->model(User::class)
            ->gestures()
            ->fillHandle()
            ->columns([
                TextColumn::make('name')->label('Name'),
                TextInputColumn::make('email')->label('Email (not fillable)')->fillable(false),
                SelectColumn::make('role')
                    ->label('Role')
                    ->options(['admin' => 'Administrator', 'manager' => 'Manager', 'editor' => 'Editor', 'viewer' => 'Viewer']),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->searchable(false)
            ->paginated(false);

        if ($this->variant === 'editable-row-partials') {
            // The one variant with Table::rowPartials(): a cell save answers with
            // that record's row AND its card, instead of the data region. Stacked
            // on purpose — both renderings of the record are in the document and
            // a write has to move both, which is the half that came last.
            // Stacked AND summarised on purpose: a write has to answer with the
            // row, the same record's card, and the totals that moved with it —
            // the three regions that had to grow anchors before this shape could
            // use partials at all.
            $table->rowPartials()->stackedOnMobile();

            foreach ($table->getColumns() as $column) {
                if ($column->getName() === 'email') {
                    $column->summarizeCount('Rows');
                }
            }

            // A second text input in the row, after the first: the control the
            // focus moves to while the first cell's save is out. Its wrapper sits
            // behind the view's prefix `@if`, which is where a full render and a
            // partial used to disagree by a pair of morph-marker comments — and
            // the morph swapped the wrapper, focus and all.
            $table->columns([
                ...$table->getColumns(),
                TextInputColumn::make('bio')->label('Bio'),
            ]);
        }

        if ($this->variant === 'editable-fill-paged') {
            // Two page sizes over the four seeded users, so switching visibly
            // doubles the rows on screen — a driver can tell the change landed
            // apart from anything else that might re-render the table.
            $table
                ->paginated()
                ->perPage(2)
                ->perPageOptions([2, 4])
                ->defaultSort('id', 'asc');
        }

        if ($this->variant === 'editable-live') {
            // live(broadcast: true) on top of the editable fixture: the poll keeps
            // other sessions current on its own, and the broadcast bridge only
            // decides how soon. A driver stubs window.Echo to fire the event, which
            // is the only half of the push that belongs to this repo — the socket
            // itself is the app's.
            $table->live('2s', broadcast: true);
        }

        if ($this->variant === 'editable-fill-selectable') {
            $table
                ->selectable()
                ->bulkActions([
                    BulkAction::make('activate')->label('Activate')->icon('check')->color('success'),
                    BulkAction::make('archive')->label('Archive')->icon('outline:archive-box')->color('warning'),
                ]);
        }

        return $table;
    }

    /**
     * A record that stays in the list and stops being writable.
     *
     * The deactivated user is the fixture: `rowInactive()` dims and strikes that
     * row, locks every editable cell on it, and withholds its checkbox — while
     * the row action that would reactivate it stays live, which is the whole
     * reason the actions are not locked by default.
     *
     * Every one of those is a browser fact rather than a markup one. Pest can
     * see that the cell carries a disabled flag; only a driver can say whether
     * clicking it opens an editor anyway, whether the `inert` checkbox still
     * answers a click, and whether the action beside it still works.
     *
     * Editable columns on purpose, and all three kinds: each renders its own
     * editor, and each has to refuse for the same reason.
     *
     * `gestures()` on purpose too: Space, a Shift range and the sweep reach a
     * row through the row controller and never touch its inert checkbox, so a
     * fixture without the keyboard layer cannot show whether they respect it.
     */
    private function inactiveRowsTable(Table $table): Table
    {
        return $table
            ->model(User::class)
            ->columns([
                TextColumn::make('name')->label('Name'),
                TextInputColumn::make('email')->label('Email'),
                SelectColumn::make('role')
                    ->label('Role')
                    ->options(['admin' => 'Administrator', 'manager' => 'Manager', 'editor' => 'Editor', 'viewer' => 'Viewer']),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->actions([
                Action::make('reactivate')
                    ->label('Reactivate')
                    ->icon('check')
                    ->color('success')
                    ->visible(fn (User $record) => ! $record->is_active)
                    ->action(fn (User $record) => $record->update(['is_active' => true])),
            ])
            ->selectable()
            ->bulkActions([
                BulkAction::make('archive')->label('Archive')->icon('outline:archive-box')->color('warning'),
            ])
            ->rowInactive(
                fn (User $record) => ! $record->is_active,
                fn (InactiveRow $row) => $row
                    ->strikethrough()
                    ->color('danger')
                    ->selectable(false),
            )
            ->searchable(false)
            ->defaultSort('id', 'asc')
            ->stackedOnMobile()
            ->gestures()
            ->paginated(false);
    }

    /**
     * `rowPartials()` over every editable cell type: a cell save answers with its
     * row and the footer total, and nothing else. Each part of the row a write
     * can move is here — a validated text, a summed and sortable number, a
     * select that closes the line (which the table draws inactive), a toggle, a
     * checkbox, and a row action shown per status. All forty lines on one page,
     * so a write that would move a line under the sort leaves it on the page,
     * where the row stays put until the next full render — and is drawn for the
     * place it stands at: the stripes and the keyboard grid's one tab stop are
     * counted from it.
     */
    private function rowScopedSavesTable(Table $table): Table
    {
        return $table
            ->model(GridLine::class)
            ->rowPartials()
            ->striped()
            ->gestures(fn (TableGestures $gestures) => $gestures->keyboard())
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextInputColumn::make('name')->label('Name')->rules(['required', 'max:16']),
                TextInputColumn::make('amount')->label('Amount')->numeric()->sortable()->summarizeSum('Total'),
                SelectColumn::make('status')
                    ->label('Status')
                    ->options(['open' => 'Open', 'held' => 'Held', 'closed' => 'Closed']),
                ToggleColumn::make('approved')->label('Approved'),
                CheckboxColumn::make('paid')->label('Paid'),
            ])
            ->actions([
                Action::make('hold')
                    ->label('Hold')
                    ->icon('outline:archive-box')
                    ->visible(fn (GridLine $record) => $record->status === 'open')
                    ->action(fn (GridLine $record) => $record->update(['status' => 'held'])),
            ])
            ->rowInactive(
                fn (GridLine $record) => $record->status === 'closed',
                fn (InactiveRow $row) => $row->strikethrough()->editing(),
            )
            ->searchable(false)
            ->defaultSort('id', 'asc')
            ->paginated()
            ->perPage(50)
            ->perPageOptions([50]);
    }

    /**
     * `rowPartials()` beyond the cell: a selection tick on a table with totals
     * answers with the footer alone, and a row action, a row's modal and a bulk
     * action with the rows they acted on. Ten lines a page out of forty, so "every
     * line the filter matches" reaches past the page, with a summed amount whose
     * scope toggle grows a "selection" option at the first tick, and cards for
     * the narrow width so both footers are in the page.
     */
    private function scopedAnswersTable(Table $table): Table
    {
        return $table
            ->model(GridLine::class)
            ->rowPartials()
            ->selectable()
            ->striped()
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('name')->label('Name')->searchable(),
                TextColumn::make('amount')->label('Amount')->sortable()->summarizeSum('Total'),
                TextColumn::make('status')->label('Status'),
                BooleanColumn::make('approved')->label('Approved'),
            ])
            ->actions([
                Action::make('bump')->label('Add 10')->icon('plus')
                    ->action(fn (GridLine $record) => $record->increment('amount', 10)),
                Action::make('rename')->label('Rename')->icon('outline:pencil')
                    ->form(fn () => [TextInput::make('name')->label('Name')->required()])
                    ->action(fn (GridLine $record, array $data) => $record->update(['name' => $data['name']])),
                Action::make('remove')->label('Delete')->icon('outline:trash')->color('danger')
                    ->action(fn (GridLine $record) => $record->delete()),
            ])
            ->bulkActions([
                BulkAction::make('approve')
                    ->label('Approve')
                    ->icon('outline:check')
                    ->action(fn ($records) => GridLine::query()->whereKey($records->modelKeys())->update(['approved' => true])),
                BulkAction::make('pay')
                    ->label('Mark paid')
                    ->icon('outline:banknotes')
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(fn ($records) => GridLine::query()->whereKey($records->modelKeys())->increment('amount', 1)),
            ])
            ->defaultSort('id', 'asc')
            ->paginated()
            ->perPage(10)
            ->perPageOptions([10, 40]);
    }

    /**
     * Lean rows, and the same table without them (`lean-rows-classic`), so a
     * driver can do the same thing on both and compare what went to the server
     * and what the page became. Every way a row reaches its host is here: a
     * plain action, one with a modal, a link that navigates, an action group
     * holding all three and a disabled item, a context menu and a double click.
     */
    private function leanRowsTable(Table $table): Table
    {
        return $table
            ->model(GridLine::class)
            ->gestures()
            ->rowPartials()
            ->selectable()
            ->striped()
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('name')->label('Name')->searchable(),
                TextColumn::make('amount')->label('Amount')->sortable()->summarizeSum('Total'),
                TextColumn::make('status')->label('Status'),
                // HTML content that copies what a lean row's buttons carry, with a
                // guessed seal: the driver clicks it and expects nothing.
                TextColumn::make('note')->label('Note')->html()->state(fn (GridLine $record) => '<span data-testid="forged-call" data-wire-action="bump" data-wire-record="'.$record->getKey().'" data-wire-seal="00000000000000000000">note</span>'),
            ])
            ->actions([
                Action::make('open')->label('Open')->icon('outline:eye')->iconButton()
                    ->url(fn (GridLine $record) => '/previews/table-lean-rows?opened='.$record->getKey()),
                Action::make('bump')->label('Add 10')->icon('plus')
                    ->action(fn (GridLine $record) => $record->increment('amount', 10)),
                Action::make('rename')->label('Rename')->icon('outline:pencil')
                    ->form(fn () => [TextInput::make('name')->label('Name')->required()])
                    ->action(fn (GridLine $record, array $data) => $record->update(['name' => $data['name']])),
                ActionGroup::make([
                    Action::make('halve')->label('Halve')->icon('outline:scissors')
                        ->action(fn (GridLine $record) => $record->update(['amount' => intdiv((int) $record->amount, 2)])),
                    Action::make('note')->label('Note')->icon('outline:chat-bubble-left')
                        ->form(fn () => [TextInput::make('status')->label('Status')->required()])
                        ->action(fn (GridLine $record, array $data) => $record->update(['status' => $data['status']])),
                    Action::make('locked')->label('Locked')->icon('outline:lock-closed')->disabled(),
                    Action::make('visit')->label('Visit')->icon('outline:link')
                        ->url(fn (GridLine $record) => '/previews/table-lean-rows?visited='.$record->getKey()),
                ]),
            ])
            ->recordActions([
                RecordAction::make('rename')->onDoubleClick()->onContextMenu(),
                RecordAction::make('bump')->onContextMenu(),
                RecordAction::make('open')->onContextMenu(),
            ])
            ->bulkActions([
                BulkAction::make('approve')->label('Approve')->icon('outline:check')
                    ->action(fn ($records) => GridLine::query()->whereKey($records->modelKeys())->update(['approved' => true])),
            ])
            ->defaultSort('id', 'asc')
            ->paginated()
            ->perPage(10);
    }

    /**
     * Selection-gesture fixtures: 40 deterministic rows, checkboxes, a bulk bar
     * and mobile cards. `selection-gestures` shows every row on one page (the
     * document scrolls), `selection-gestures-paged` splits them 20 a page, and
     * `selection-only` is selectable *without* record actions — the variant
     * that proves grid semantics attach to `selectable()` itself, not to the
     * record actions every other selectable preview happens to carry.
     *
     * All of them call `gestures()`: the layer is opt-in, and these fixtures are
     * what the drivers point at to prove it works when asked for.
     */
    private function gestureTable(Table $table): Table
    {
        $table
            ->gestures()
            ->model(GestureRow::class)
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                BadgeColumn::make('status')
                    ->label('Status')
                    ->colors([
                        'new' => 'info',
                        'active' => 'success',
                        'paused' => 'warning',
                        'archived' => 'gray',
                    ]),
                TextColumn::make('amount')->label('Amount')->sortable(),
            ])
            ->searchable()
            ->selectable()
            ->stackedOnMobile()
            ->bulkActions([
                BulkAction::make('activate')->label('Activate')->icon('check')->color('success'),
                BulkAction::make('archive')->label('Archive')->icon('outline:archive-box')->color('warning'),
                BulkAction::make('export')->label('Export selected')->icon('outline:arrow-down-tray')->color('gray'),
                DeleteBulkAction::make()->action(fn ($records) => $records->each->delete()),
            ])
            ->defaultSort('name');

        if ($this->variant === 'selection-gestures-paged') {
            $table->paginated()->perPage(20);
        } else {
            $table->paginated(false);
        }

        // The paged fixture with row actions that answer from inside the data
        // region: one deletes its row — the page's keys and the matching count
        // move, so the answer has to be the whole table — and one only changes
        // the row, which stays the island's answer.
        if ($this->variant === 'selection-row-delete') {
            $table->paginated()->perPage(20)->actions([
                Action::make('remove')
                    ->label('Remove')
                    ->icon('outline:trash')
                    ->color('danger')
                    ->action(fn (GestureRow $record) => $record->delete()),
                Action::make('pause')
                    ->label('Pause')
                    ->icon('outline:pause')
                    ->action(fn (GestureRow $record) => $record->update(['status' => 'paused'])),
            ]);
        }

        // Two fixtures for the two halves of polling, because they take
        // different paths through the request and stomp different things.
        //
        // `poll()` renders on every tick: the morph is the hazard, and what it
        // can reach is the open context menu.
        //
        // `live()` adds change detection, so a tick over unchanged data answers
        // with NO html at all — and that is the more interesting case, because a
        // skipped render still carries a full snapshot back to the browser. Any
        // client state Livewire syncs from that snapshot (the half-typed search
        // box) is stomped with nothing on screen to explain it.
        if ($this->variant === 'gestures-poll') {
            $table->poll('1s');
        }

        if ($this->variant === 'gestures-live') {
            $table->live('1s');
        }

        // The shape an ordinary application table has: paginated, and with the
        // search term mirrored into the URL. queryString() is the one thing that
        // reads state back from somewhere other than the component — worth a
        // fixture of its own, because a stale read there would land on the
        // search box precisely while it is being typed into.
        if ($this->variant === 'gestures-poll-url') {
            $table->poll('1s')->queryString()->paginated()->perPage(10);
        }

        // The third shape, and the one most people actually write: broadcast on
        // top. It puts an Alpine root (`wireTableLive`) on the poll wrapper, so
        // pausing does not just drop an attribute — it removes an x-data element
        // wrapping the whole table, and the morph has to re-home everything
        // inside it.
        if ($this->variant === 'gestures-live-broadcast') {
            $table->live('1s', broadcast: true);
        }

        // 40 rows under a pinned header, in a region short enough to have to
        // scroll for them: the header pins to the table's own scrollport, so a
        // preview that fits on screen would prove nothing.
        if ($this->variant === 'sticky-header') {
            return $table->stickyHeader(maxHeight: '20rem');
        }

        // The default: the same 40 rows, uncapped, with the header following the
        // page scroll — the case CSS `sticky` cannot reach from inside the
        // wrapper, and the one the script exists for.
        if ($this->variant === 'sticky-header-page') {
            return $table->stickyHeader();
        }

        // The same argument on the other axis, and the reason the widths are
        // declared rather than left to the viewport: a pinned actions column is
        // invisible until the table is wider than the region holding it, and a
        // driver that has to guess whether there is anything to scroll proves
        // nothing. Striped, selectable and summarised on purpose — the pane has
        // to stay opaque over every one of those, and pinned on both axes at
        // once is where the two z tiers are decided.
        if ($this->variant === 'sticky-actions') {
            return $table
                ->columns([
                    TextColumn::make('name')->label('Name')->width('20rem')->searchable()->sortable(),
                    BadgeColumn::make('status')
                        ->label('Status')
                        ->width('20rem')
                        ->colors([
                            'new' => 'info',
                            'active' => 'success',
                            'paused' => 'warning',
                            'archived' => 'gray',
                        ]),
                    TextColumn::make('amount')->label('Amount')->width('20rem')->sortable()->summarizeSum('Total'),
                ])
                ->actions([
                    Action::make('open')->label('Open')->icon('outline:eye')->action(fn () => null),
                    // A dropdown inside the pinned cell, because pinning creates a
                    // stacking context and the panel is teleported out of it: this
                    // is the combination the layering floor in dropdown.js exists
                    // for, and the one a driver has to open to believe.
                    ActionGroup::make([
                        Action::make('duplicate')->label('Duplicate')->icon('outline:document-duplicate')->action(fn () => null),
                        Action::make('archive')->label('Archive')->icon('outline:archive-box')->color('danger')->action(fn () => null),
                    ]),
                ])
                ->striped()
                // A declared minimum, not a hope: column widths are a suggestion
                // to `table-layout: auto`, which shrinks them back to fit the
                // region rather than overflowing it — so a preview built on
                // widths alone has nothing to scroll and proves nothing.
                ->tableClass('min-w-[1600px]')
                ->stickyHeader(maxHeight: '20rem')
                ->stickyActions();
        }

        if ($this->variant === 'selection-only') {
            return $table;
        }

        return $table->recordActions([
            RecordAction::make(
                Action::make('open')
                    ->label('Open')
                    ->icon('outline:eye')
                    ->requiresConfirmation()
                    ->modalHeading(fn ($r) => "Opened {$r->name}")
                    ->modalDescription('Enter (or a double-click) runs the primary record action against the active row.')
                    ->action(fn () => null)
            )->onDoubleClick(),
            RecordAction::make(
                Action::make('archive-one')
                    ->label('Archive')
                    ->icon('outline:archive-box')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn ($r) => "Archive {$r->name}?")
                    ->modalDescription('Fired by the Delete key against the active row — an onKey() binding.')
                    ->action(fn () => null)
            )->onKey('Delete'),
            RecordAction::make(
                Action::make('duplicate')
                    ->label('Duplicate')
                    ->icon('outline:document-duplicate')
                    ->requiresConfirmation()
                    ->modalHeading(fn ($r) => "Duplicate {$r->name}?")
                    ->action(fn () => null)
            )->onContextMenu(),
        ]);
    }

    private function usersTable(Table $table): Table
    {
        if ($this->variant === 'stacked-actions-collapse') {
            $table->stackedOnMobile()->collapseActionsOnMobile();
        }

        // The two-action case at threshold 1: the default action arm below gives
        // exactly Edit + Delete, so this reproduces "only two actions, collapse
        // forced" without a dedicated action list.
        if ($this->variant === 'stacked-actions-collapse-two') {
            $table->stackedOnMobile()->collapseActionsOnMobile(threshold: 1)->lazy();
        }

        // The toolbar's own fold — no stacking involved, the switch is the
        // table's mobileBreakpoint(). Three header actions below 640px would
        // otherwise wrap under the search field.
        if (in_array($this->variant, ['header-actions-collapse', 'header-actions-many'], true)) {
            $table->collapseHeaderActionsOnMobile();
        }

        $table
            ->model(User::class)
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable()->sortable(),
                BadgeColumn::make('role')
                    ->label('Role')
                    ->colors([
                        'admin' => 'primary',
                        'manager' => 'info',
                        'editor' => 'warning',
                        'viewer' => 'gray',
                    ]),
                BooleanColumn::make('is_active')->label('Active')->sortable(),
                TextColumn::make('created_at')->label('Created')->date('M j')->sortable()
                    ->toggleable($this->variant === 'header-actions-many'),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Role')
                    ->options([
                        'admin' => 'Administrator',
                        'manager' => 'Manager',
                        'editor' => 'Editor',
                        'viewer' => 'Viewer',
                    ])
                    // The phone's own <select>, and a label that follows it.
                    // Driven by verify-label-target.
                    ->nativeOnMobile($this->variant === 'native-filters'),
            ])
            ->actions(match ($this->variant) {
                'actions-group' => [
                    ActionGroup::make([
                        Action::make('view')->label('View')->icon('outline:eye'),
                        Action::make('edit')->label('Edit')->icon('pencil')->color('primary'),
                        Action::make('duplicate')->label('Duplicate')->icon('outline:document-duplicate'),
                        DeleteAction::make()->action(fn ($record) => $record->delete()),
                    ]),
                ],
                // Same group, deferred: the menu markup is built client-side on open
                // (ActionGroup::lazyMenu()). Used to CDP-verify the lazy path.
                'actions-group-lazy' => [
                    ActionGroup::make([
                        Action::make('view')->label('View')->icon('outline:eye'),
                        Action::make('edit')->label('Edit')->icon('pencil')->color('primary'),
                        Action::make('duplicate')->label('Duplicate')->icon('outline:document-duplicate'),
                        DeleteAction::make()->action(fn ($record) => $record->delete()),
                    ])->lazyMenu(),
                ],
                // Quiet row actions: neutral at rest, colour on hover/focus. The
                // green "Approve" uses ->solid() to stay prominent despite the
                // quiet table; Delete stays legible red at rest.
                'actions-quiet' => [
                    Action::make('view')->label('View')->icon('outline:eye'),
                    Action::make('edit')->label('Edit')->icon('pencil')->color('primary'),
                    Action::make('approve')->label('Approve')->icon('check')->color('success')->solid(),
                    DeleteAction::make()->action(fn ($record) => $record->delete()),
                ],
                // Three inline row actions; on the mobile stacked card these collapse
                // into a single "⋮" dropdown once the count reaches the threshold.
                'stacked-actions-collapse' => [
                    Action::make('view')->label('View')->icon('outline:eye'),
                    Action::make('edit')->label('Edit')->icon('pencil')->color('primary'),
                    DeleteAction::make()->action(fn ($record) => $record->delete()),
                ],
                default => [
                    Action::make('edit')->label(fn ($r) => "Edit $r->name")->icon('pencil')->color('primary'),
                    DeleteAction::make()->action(fn ($record) => $record->delete()),
                ],
            })
            ->actionsStyle($this->variant === 'actions-quiet' ? 'quiet' : 'solid')
            ->bulkActions([
                BulkAction::make('activate')->label('Activate')->icon('check')->color('success'),
                BulkAction::make('export')->label('Export selected')->icon('outline:arrow-down-tray')->color('gray'),
                DeleteBulkAction::make()->action(fn ($records) => $records->each->delete()),
            ])
            ->headerActions(match ($this->variant) {
                'modal-nested' => [$this->inviteHeaderAction(), $this->quickRoleHeaderAction()],
                // Three labelled buttons — a toolbar that has to fold on a phone.
                'header-actions-collapse' => [
                    $this->inviteHeaderAction(),
                    HeaderAction::make('import')
                        ->label('Import CSV')
                        ->icon('outline:arrow-up-tray')
                        ->color('gray')
                        ->keyboardShortcut('i')
                        ->requiresConfirmation()
                        ->modalHeading('Import users')
                        ->modalDescription('Bound to a keyboard shortcut, which only the desktop button keeps.')
                        ->action(fn () => null),
                    HeaderAction::make('exportAll')
                        ->label('Export all')
                        ->icon('outline:arrow-down-tray')
                        ->color('gray')
                        ->action(fn () => null),
                ],
                // Six labelled buttons beside search, filters and the column
                // menu — more than a tablet-width toolbar holds on one line.
                'header-actions-many' => [
                    $this->inviteHeaderAction(),
                    ...array_map(
                        fn (array $spec): HeaderAction => HeaderAction::make($spec[0])
                            ->label($spec[1])
                            ->icon($spec[2])
                            ->color($spec[3])
                            ->action(fn () => null),
                        [
                            ['timeReport', 'Time report', 'outline:clock', 'primary'],
                            ['pieceReport', 'Piecework report', 'outline:wrench-screwdriver', 'primary'],
                            ['doctor', 'Doctor', 'outline:heart', 'danger'],
                            ['vacation', 'Vacation', 'outline:sun', 'success'],
                            ['sick', 'Sick leave', 'outline:face-frown', 'purple'],
                        ],
                    ),
                ],
                default => [$this->inviteHeaderAction()],
            })
            ->defaultSort('created_at', 'desc')
            ->searchable()
            ->selectable()
            // Double-click a row → open it (a confirmation modal here). Because the
            // table is selectable, the default trigger is double-click, leaving the
            // single click to the selection gestures (it only marks the row).
            // Behaviour-only: no toolbar button.
            ->recordActions(match ($this->variant) {
                'record-actions' => [
                    RecordAction::make(
                        Action::make('open')
                            ->label('Open')
                            ->icon('outline:eye')
                            ->requiresConfirmation()
                            ->modalHeading(fn ($r) => "Opened {$r->name}")
                            ->modalDescription('Double-clicking the row opened this record.')
                            ->action(fn () => null)
                    )->onDoubleClick(),
                ],
                // Both gestures bound: a single click "views", a double-click
                // "edits". The double-click must not also fire the deferred view.
                'record-actions-dual' => [
                    RecordAction::make(Action::make('view')->label('View')->action(fn () => null))->onClick(),
                    RecordAction::make(Action::make('edit')->label('Edit')->action(fn () => null))->onDoubleClick(),
                ],
                // Keyboard navigation showcase (see the legend above the table).
                // Keyboard nav follows gestures() plus a table the keyboard can
                // drive — record actions here: the rows become a grid with a roving tabindex, ↑/↓ move the active row,
                // Enter runs the double-click action, Shift+Enter the single-click
                // one, and each onKey() binding fires against the active row.
                // Clicking a row adopts it as the active row, so pointer and
                // keyboard always continue from the same place.
                'record-actions-keyboard' => [
                    RecordAction::make(
                        Action::make('open')
                            ->label('Open')
                            ->icon('outline:eye')
                            ->requiresConfirmation()
                            ->modalHeading(fn ($r) => "Opened {$r->name}")
                            ->modalDescription('Enter (or a double-click) runs the primary record action against the active row.')
                            ->action(fn () => null)
                    )->onDoubleClick(),
                    RecordAction::make(
                        Action::make('preview')
                            ->label('Preview')
                            ->icon('outline:document-magnifying-glass')
                            ->requiresConfirmation()
                            ->modalHeading(fn ($r) => "Preview of {$r->name}")
                            ->modalDescription('Shift+Enter (or a single click) runs the secondary record action.')
                            ->action(fn () => null)
                    )->onClick(),
                    RecordAction::make(
                        Action::make('archive')
                            ->label('Archive')
                            ->icon('outline:archive-box')
                            ->color('danger')
                            ->requiresConfirmation()
                            ->modalHeading(fn ($r) => "Archive {$r->name}?")
                            ->modalDescription('Fired by the Delete key against the active row — an onKey() binding.')
                            ->action(fn () => null)
                    )->onKey('Delete'),
                ],
                default => [],
            })
            // Right-click a row → a dedicated context menu (declared separately
            // from the ->actions() toolbar above). The menu is one of the
            // capabilities the shipped default leaves allowed, so it works on
            // every variant — unlike the keyboard, the ranges and the sweep,
            // which only the record-action variants below ask for.
            // `recordAction()` appends; `recordActions()` would replace whatever
            // the variant above bound to click, double-click or a key.
            ->recordAction(Action::make('view')->label('View')->icon('outline:eye')->onContextMenu())
            ->recordAction(Action::make('edit')->label('Edit')->icon('pencil')->color('primary')->onContextMenu())
            ->recordAction(Action::make('duplicate')->label('Duplicate')->icon('outline:document-duplicate')->onContextMenu())
            ->recordAction(DeleteAction::make()->action(fn ($record) => $record->delete())->onContextMenu())
            ->paginated(false);

        // Every plain cell becomes a link to its record — the shape whose cell
        // text used to answer a right-click with the browser's link menu.
        if ($this->variant === 'record-link') {
            $table->recordUrl(fn (User $record): string => '/previews/table-record-link?user='.$record->id);
        }

        // Only the variants whose whole point is whole-row interaction ask for
        // the opt-in layer. The rest — `table-overview` included, the preview
        // people look at to see what a table *is* — stay on the shipped
        // default, which is what a consumer gets out of the box.
        if (in_array($this->variant, self::RECORD_ACTION_VARIANTS, true)) {
            $table->gestures()->lazyRowMenus($this->lazyMenus);
        }

        return $table;
    }

    /**
     * Invite action: a real modal form. The modal-* preview variants switch its
     * mobile presentation so the responsive modal surfaces can be screenshotted.
     */
    private function inviteHeaderAction(): HeaderAction
    {
        $action = HeaderAction::make('invite')
            ->label('Invite user')
            ->icon('plus')
            ->color('primary')
            ->modalHeading('Invite user')
            ->modalDescription('Send an invitation with a role and a personal note.')
            ->form([
                TextInput::make('name')->label('Name')->required(),
                TextInput::make('email')->label('Email')->required(),
                Select::make('role')->label('Role')->options([
                    'admin' => 'Administrator',
                    'manager' => 'Manager',
                    'editor' => 'Editor',
                    'viewer' => 'Viewer',
                ]),
                Textarea::make('note')->label('Personal note')->rows(4),
                Toggle::make('send_copy')->label('Send me a copy'),
            ]);

        return match ($this->variant) {
            'modal-slideover-mobile' => $action->slideOverOnMobile(),
            'modal-slideover-compose' => $action->slideOver()->slideOverOnMobile(),
            'modal-fullscreen-mobile' => $action->fullScreenOnMobile(),
            'modal-wizard' => $action->steps([
                ModalStep::make('Account')->schema([
                    TextInput::make('name')->label('Name')->required(),
                    TextInput::make('email')->label('Email')->required(),
                ]),
                ModalStep::make('Role')->schema([
                    Select::make('role')->label('Role')->options(['admin' => 'Administrator', 'viewer' => 'Viewer']),
                ]),
                ModalStep::make('Note')->schema([
                    Textarea::make('note')->label('Personal note')->rows(3),
                ]),
            ]),
            // A footer action that stacks a second modal on top of "Invite user".
            'modal-nested' => $action->modalFooterActions([
                ModalFooterAction::make('quickRole')
                    ->label('Add a role first')
                    ->icon('plus')
                    ->color('gray')
                    ->action(fn ($component) => $component->openHeaderActionModal('quickRole')),
            ]),
            default => $action,
        };
    }

    /**
     * A small secondary modal, opened *on top of* the invite modal, to
     * demonstrate stacked (nested) modals.
     */
    private function quickRoleHeaderAction(): HeaderAction
    {
        return HeaderAction::make('quickRole')
            ->label('Quick role')
            ->modalHeading('New role')
            ->modalDescription('This modal is stacked on top of "Invite user".')
            ->form([
                TextInput::make('role_name')->label('Role name')->required(),
                Textarea::make('role_desc')->label('Description')->rows(3),
            ]);
    }

    /**
     * Rollup "Total" column = SUM(items.line_total) per invoice, with a
     * grand-total footer.
     */
    private function invoiceTotalColumn(): TextColumn
    {
        return TextColumn::make('items_total')
            ->label('Total')
            ->sums('items', 'line_total')
            ->numeric(0)
            ->suffix(' Kč')
            ->alignment('right')
            ->summaryDecimals(0)
            ->summarizeSum('Grand total');
    }

    /**
     * @return array<int, TextColumn>
     */
    private function invoiceItemColumns(bool $filterable): array
    {
        $product = TextColumn::make('product')->label('Product');

        if ($filterable) {
            $product->filterable();
        }

        return [
            $product,
            TextColumn::make('quantity')->label('Qty')->numeric(0)->alignment('right'),
            TextColumn::make('unit_price')->label('Unit')->numeric(0)->suffix(' Kč')->alignment('right'),
            TextColumn::make('line_total')
                ->label('Line total')
                ->numeric(0)
                ->suffix(' Kč')
                ->alignment('right')
                ->summaryDecimals(0)
                ->summarizeSum('Subtotal', scope: 'subRows'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function statusColors(): array
    {
        return [
            'paid' => 'success',
            'pending' => 'warning',
            'overdue' => 'danger',
        ];
    }

    public function render()
    {
        return view('livewire.previews.table-preview');
    }
}
