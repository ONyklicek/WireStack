---
name: wire-table-development
description: Build and modify wire-table data tables — columns, filters, row/header/bulk actions, summaries, sub-rows and reordering.
---

# wire-table Development

## When to use this skill

Use when creating or changing a Livewire data table built with wire-table (a component using the
`WithTable` trait and a `table(Table $table): Table` method).

## Workflow

1. Run the `list-component-types` MCP tool with category `columns`, `filters` or `actions` to see the
   available types, then `describe-component-api` for a specific type's fluent methods.
2. Inspect an existing table with `describe-table` (pass the component class) to match conventions.
3. Build the table fluently inside `table()`.
4. Only when no fluent method draws the cell or expresses the constraint, generate a class instead of
   writing one from scratch: `php artisan make:wire-column Price` (`app/Tables/Columns/PriceColumn.php` +
   `resources/views/tables/columns/price.blade.php`) or `php artisan make:wire-filter Region`
   (`app/Tables/Filters/RegionFilter.php` + its control view). Then run `validate-wire-component`.

## Patterns

```php
public function table(Table $table): Table
{
    return $table
        ->query(Invoice::query())
        ->columns([
            TextColumn::make('number')->sortable()->searchable(),
            BadgeColumn::make('status')->colorUsing(fn ($state) => $state->getColor()),
            TextColumn::make('total')->summarize(SummaryType::Sum),
        ])
        ->filters([
            SelectFilter::make('status')->options(InvoiceStatus::class)->indicator('Status'),
            DateFilter::make('issued_at')->month(),
        ])
        ->actions([EditAction::make(), DeleteAction::make()->action(fn ($record) => $record->delete())])
        ->bulkActions([DeleteBulkAction::make()->action(fn ($records) => $records->each->delete())])
        ->defaultSort('issued_at', 'desc');
}
```

## Layout requirement

The app's layout `<head>` needs one directive so every wireStack Alpine controller is in the
initial document. Add it if it is missing — it is what keeps tables alive across `wire:navigate`
(without it, a table first reached by SPA navigation can die with `wireRecordSelection is not
defined`, dead dropdowns and a grey scrim over the table):

```blade
<head>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @wireStackScripts
</head>
```

Narrow it with `@wireStackScripts('wire-table')` if only one package should be emitted. It is
additive: each surface still includes its own asset partial as a fallback, and the two dedupe.

## Rules

- A filter's query callback must return the query Builder.
- To let users choose how a filter compares, call `->operators()` (or `->filterOperators()` on a column) — never write a second filter per comparison. AND/OR conditions are a `QueryBuilderFilter` over existing filters; header filters can live in a popover (`Table::columnFilterLayout(ColumnFilterLayout::Popover)`).
- A custom filter class that overrides `apply()` must return `true` from `bypassesPlanner()` — otherwise a single scalar value is answered by the query planner as `column = value` and `apply()` never runs. `make:wire-filter` writes it that way; keep it.
- A custom column overrides `renderCell()` and sets its view on `protected ?string $view`, so `->view('…')` still overrides it per table. Never edit the generated view's name to one under `tables.columns.*` that wire-table ships.
- Badge/icon color & icon: use `->color('success')` for one fixed color, `->colors([state => color])` for a static map, `->colorUsing(fn ($state) => …)` for a per-row value, or nothing when the state enum implements `HasColor`. `->color()` also takes a Closure given the row (`fn ($record) => …`); a state-based Closure is `->colorUsing()`. Icons mirror this: `->icon()` / `->icons([...])` / `->iconUsing()` / enum `HasIcon`.
- Prefer SQL-computed summaries over PHP aggregation for footer totals.
- A column's bare `->hidden()` removes it from the table entirely; to start it unticked in the picker write `->toggleable(isToggledHiddenByDefault: true)`. Who may see a column is `->permission()` / `->authorize()` / `->authorizeUsing()` only.
- Canonical names (the old ones are deprecated until 3.0): `hiddenLabel()` on actions, `poll()` / `pollOnlyVisible()` on tables and widgets, `emptyStateHeading()` on tables, widgets and repeaters, `isConfirmationRequired()`, `shouldSaveOnBlur()` / `shouldSaveOnEnter()` / `hasLiveValidation()` on `TextInputColumn`, `type('url')` for a URL input column.
- For inline editing use `TextInputColumn`, `ToggleColumn` or `SelectColumn`.
- A record that has been cancelled, voided or archived stays in the list and stops being writable: `->rowInactive(fn ($record) => $record->status === 'cancelled')`. It dims the row and locks every editable column on it **server-side** (the same `canEdit()` gate, so a forged write and a fill drag are refused too). Shape it with the second argument — `fn (InactiveRow $row) => $row->strikethrough()->color('danger')` — and take the rest away with `->selectable(false)` / `->actions(false)`; row actions, the checkbox and a record click stay live by default, because the action that undoes the state lives there.
- The selection checkbox's tick is an **icon, not markup in a view**. The box is a hand-drawn `role="checkbox"` button (Alpine owns the selection), so it draws `table:checkbox-check` / `table:checkbox-indeterminate` from wire-table's own icon set. To restyle it, re-register the prefix from a provider's `boot()` — `app(IconManager::class)->registerIconSet(new MyMarks, 'table')`, which replaces the bundled set — never publish the selection-cell view and never hardcode an `<svg>`. These two are **checkbox marks shaped for a 16px box**; for a tick in a button or a badge use Heroicons' `check`/`minus`. A replacement glyph must declare `stroke-dasharray` and **no** `stroke-dashoffset`: the tick draws itself in by animating the offset down to 0, and an undeclared offset computes to 0 — the drawn mark — so a Tailwind build missing the arbitrary utilities shows the tick instead of hiding it for ever.
- An empty table offers its way out through `->emptyStateActions([Action::make('create')->label('Create post')->url(route('posts.create'))])` — `->emptyState()` only sets heading/description/icon. Takes an `Action` or a `HeaderAction`; the surface is **record-less**, so they run through the header-action host methods (forms/confirmation/modals work), only a **static** `->url()` resolves, and each needs a name no header action already uses. Not shown when a *filter* emptied the table — that state offers the filter reset instead.
- Whole-row interaction is **record actions**, a group separate from `->actions()`: `->recordActions([Action::make('edit')->onDoubleClick()])` (also `->onClick()`/`->onContextMenu()`/`->onKey()`). The fluent trigger returns a `RecordAction`, so it goes in `recordActions()`, not `->actions()`. Behaviour-only by default (`->alsoInRowActions()` to also show a button); keyboard nav (grid/arrows/Enter) is automatic. `Table::rowContextMenu()` is deprecated → use `->onContextMenu()`.
- A long page (hundreds of rows) with a right-click menu: `->lazyRowMenus()` puts each row's menu into the page on its first open instead of one live panel per row at start-up. Off by default, because an unopened menu is then absent from the DOM (a browser test opens it before looking for `[data-record-menu]`) and each row's first open pays for the mount.
- A table carrying a `TrashedFilter` finds a trashed row **by its key** for row actions (with or without a modal)
  and keeps a ticked trashed row in a keyed selection — so a *Restore* action on a trashed row just works. A table
  without the filter keeps the soft-delete scope on every lookup; do not lift it by hand.
- Never `wire:click` a `#[ServerOnly]` method (`execute*WithData()`, `queueTableExport()`, `queueTableImport()`,
  `importTable()`, the data getters, the `dump*`/`dd*` helpers) — the browser gets an unknown method. Call it
  from a method of your own, after your own checks; mark your own PHP-only public methods `#[ServerOnly]` too.
- Guard exports with `authorize()`/`permission()` on the table's `ExportAction` — `exportTable()` refuses
  (403) a format that action does not offer the user. Guard imports on the `ImportAction` the same way.
- A queued export/import/action runs **as the user who started it**, so `auth()`-scoped queries and
  `authorize()` work on the worker. A host whose `mount()` takes parameters cannot queue an export or import —
  it throws; use `exportTable()` / `importTable()` there.
- `->visibleForRecord()` blanks the cell in exports too — use it for per-record redaction, not a formatter.
- A nested aggregate column or sort (`company.users->count()`) throws `InvalidRelationPathException`; aggregate
  a relation of the model itself (a `hasManyThrough`). Filtering through a `MorphTo` path works.
- In Pest, `callTableAction($name, $record, $data)` goes through the modal and runs `before()` hooks and
  validation like a click; do not expect it to skip a confirmation or a halt.
