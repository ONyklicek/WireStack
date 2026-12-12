## wire-table

Build a data table inside a Livewire component using the `WithTable` trait and a `table()` method:

    use NyonCode\WireTable\Concerns\WithTable;
    use NyonCode\WireTable\Table;

    class Users extends Component
    {
        use WithTable;

        public function table(Table $table): Table
        {
            return $table
                ->query(User::query())
                ->columns([
                    TextColumn::make('name')->sortable()->searchable(),
                    BadgeColumn::make('status')->colorUsing(fn ($state) => $state === 'active' ? 'success' : 'gray'),
                    BooleanColumn::make('is_admin'),
                ])
                ->filters([
                    SelectFilter::make('status')->options(Status::class),
                ])
                ->actions([EditAction::make(), DeleteAction::make()->action(fn ($record) => $record->delete())])
                ->headerActions([HeaderAction::make('create')])
                ->bulkActions([DeleteBulkAction::make()->action(fn ($records) => $records->each->delete())]);
        }
    }

### Data sources

A table reads rows through a `DataSource`. `->model()` / `->query()` build an
`EloquentDataSource` behind the scenes and nothing about them changed; the seam
matters when the rows are not in a database.

**`->dataSource(new CollectionDataSource([...]))` gives a table with no model and
no builder.** Search, filters, sorting and paging all work — the source answers
them over the array, because `QueryPlan` states a filter as a column, an operator
and a value rather than a closure. Footer summaries and "select all matching"
work over it too. Anything written as an Eloquent callback — `DateFilter`,
`Filter::query(fn …)`, a search or sort callback — throws
`CustomDataSourceException` the moment it is used, in the filter panel and in a
column header (`filterAsDate()`, `filterAsBoolean()`) alike; give such a table plain
Select/Text/NumberRange filters instead. Every operator those filters offer works
there, the negatives and "is empty" included: they reach the source as `NOT LIKE`,
`!=`, `NOT IN` (keeping rows with no value), `IS EMPTY` / `IS NOT EMPTY` (NULL or
`''`) and `IS NULL` / `IS NOT NULL`. An app-written source must evaluate them or
throw `UnsupportedQueryAspectException` — never skip one.

**A source declares what it can do, and an undeclared aspect throws.** That is
the safety property, not a limitation to route around: a table that sorts by
nothing and looks sorted is worse than one that errors. `CollectionDataSource`
declines raw SQL expressions, relation paths, subquery aggregates and cursor
paging, and returns `null` from `changeToken()` so polling compares rows instead.

**User code still receives models.** The framework unwraps `RecordContract` at
the boundary, so `->action(fn (Model $record) => …)` is unchanged — including on
standalone actions. Over `CollectionDataSource` the row arrives as a read-only
`CollectionRow` model built from the array: `$record->name` reads, `save()` and
`delete()` throw.

**Two paths stay Eloquent-only**, because the contract cannot express them:
selection rollups replay aggregate subqueries, and the fill handle's writes take
a pessimistic row lock.

Full page: `docs/table/data-sources.md`.

### Columns

`TextColumn`, `BadgeColumn`, `BooleanColumn`, `IconColumn`, `ImageColumn`, `ButtonColumn`, `ToggleColumn`,
`CheckboxColumn`, `PollColumn`, `SelectColumn`, `TextInputColumn`, `SplitColumn`, `StackedColumn`,
`ColorColumn`, `RatingColumn`, `TagsColumn`.

A cell no fluent method draws is a column class: `php artisan make:wire-column Price` writes
`app/Tables/Columns/PriceColumn.php` (overrides `renderCell()`, view name set on `$view`) and
`resources/views/tables/columns/price.blade.php` (receives `$column`, `$record`, `$state`, `$value`).
The view is never overwritten; `--force` replaces the class. Stubs: `vendor:publish --tag=wire-table::stubs`.

`BadgeColumn` (and `IconColumn`) color/icon resolution — pick by intent:
- one color for every row: `->color('success')`, or a Closure given the row: `->color(fn ($record) => …)`;
- a static state → color map: `->colors(['active' => 'success', 'draft' => 'gray'])`;
- a value computed per row: `->colorUsing(fn ($state) => …)` (the Closure receives the cell state);
- nothing at all when the state is an enum implementing `HasColor` — the color resolves automatically.
The same four-way choice applies to icons: `->icon()`, `->icons([...])`, `->iconUsing(fn ($state) => …)`, or an enum with `HasIcon`.

Column visibility has three meanings, and only one of them is authorization:
- `->hidden()` / `->visible(false)` alone — the column does not exist: no cell, no picker entry, no search, no sort.
- `->toggleable(isToggledHiddenByDefault: true)` — hidden until the user ticks it in the column picker.
- `->permission()` / `->authorize()` / `->authorizeUsing()` — who may see it at all; never express that with `hidden()`.
`toggleable()->hidden()` is the deprecated spelling of the second; write the named argument.

Dot-notation relation columns (`TextColumn::make('company.name')`) resolve by mechanism, not one JOIN for
everything. **Display** always eager-loads the relation (`with()`) — every relation type, including nested chains
like `company.country.name` — so a shown relation value never triggers an N+1 and never depends on a join.
**Sorting** by a singular relation (`belongsTo`/`hasOne` incl. `latestOfMany()`/`hasOneThrough`) orders by a
correlated subquery built from the relation (one value per row: no duplicate rows, nothing joined into
`COUNT`/aggregates); it honours the related model's global scopes and any `->where()` on the relation.
**Searching** a relation column still LEFT JOINs it (a scoped subquery when the relation has constraints).
**Filtering** by a relation column uses Eloquent's native `whereHas()` (an `EXISTS` subquery), so it works for
any relation type — including `hasMany`/`belongsToMany` — and honours the relation's keys, scopes, and
constraints automatically.

### Filters

A custom filter class that overrides `apply()` must also return `true` from `bypassesPlanner()`: a single scalar
value otherwise goes to the `QueryPlanner` as `column = value` and `apply()` never runs. `php artisan make:wire-filter Region`
writes both (`app/Tables/Filters/RegionFilter.php` + `resources/views/tables/filters/region.blade.php`, rendered by name so a
built-in `wire-table::tables.filters.*` view never answers for it).

`SelectFilter`, `DateFilter`, `NumberRangeFilter`, `TernaryFilter`, `TrashedFilter`. A filter query callback must return the
Builder. It receives the value already normalized for its filter type — a `TernaryFilter` callback gets a real
`bool`, never the `'true'`/`'false'` option key, so branch with `$value ? … : …` and never compare to a
string. Use `->indicator()` for filter chips and `->subRows()` to scope sub-row filtering. `TrashedFilter` constrains no
column — it switches the soft-delete scope (`'with'` → `withTrashed()`, `'only'` → `onlyTrashed()`, cleared → live
records) and requires the model to use `SoftDeletes`. It also makes the table find a trashed row **by its key** when that row's action is
clicked and keep a ticked trashed row in a keyed selection, so a *Restore* row action works; a table without it
keeps the soft-delete scope on every lookup.

Filtering by a relation aggregate uses the `orders->count()` / `orders->exists()` path syntax
(`Filter::make('orders->count()')`). It is applied as a `WHERE` over the aggregate subquery via Eloquent's
native `whereHas($relation, null, $operator, $count)` / `whereDoesntHave` — **never `HAVING`**, which
PostgreSQL rejects without a `GROUP BY`. `sum`/`avg`/`min`/`max` aggregate filters have no native primitive
and are not applied (skipped, not errored).

A relation filter through a `MorphTo` segment is applied (`whereHasMorph(…, '*')` across every type the
table points at), not skipped. A path segment that is not a resolvable relation — no such method, not a
relation, a method that throws — **throws `InvalidRelationPathException`**; it used to be dropped and left
the filter looking active over every row. A **nested aggregate** (`company.users->count()`) can be filtered
on, but a column or a sort over it throws the same exception: `withCount()`/`withSum()` take one relation of
the model itself, so aggregate a relation the model has (a `hasManyThrough`) instead.

Per-column header filters are a **placement of the same canonical `Filter`** in the header cell (not a
separate engine): `->filterable()` (text, with `->filterOperator()`), `->filterAsSelect()` (single),
`->filterAsMultiSelect()` (several values → `whereIn`), `->filterAsBoolean()`, `->filterAsDate()`,
`->filterAsDateRange()`, `->filterAsNumberRange()` — thin factories over `TextFilter` / `SelectFilter` /
`DateFilter` / `NumberRangeFilter` / `TernaryFilter`. Or pass a ready filter with `->filter(SelectFilter::make(...))`.
Options accept an array or enum class. `filterAsSelect`/`filterAsMultiSelect` render the **canonical
searchable combobox** (the same `searchable-select` used by wire-forms `Select` and the table `SelectFilter`)
— search is on by default; `->filterSearchable(false)` drops it. All controls share one style owner
(`Support\FilterControl`) that mirrors the wire-forms field look. They write to the `columnFilters` state
(separate from table `filters`), are planned through the same `QueryPlanner` as panel filters (date/boolean
fall back to `Filter::apply()`), and inherit authorization, **indicator chips** (removable, alongside panel
chips), and **query-string persistence** (`Table::queryString()`, under a `col_<column>` URL parameter).

**Operators.** `->operators()` on a filter (or `->filterOperators()` on a column) lets the user pick the
comparison from `Enums\FilterOperator` (contains, not_contains, equals, not_equals, starts_with, ends_with,
in, not_in, gt/gte/lt/lte, is_empty, is_not_empty — only those the filter type supports survive). The state
becomes `{value, operator}`; read it through `$filter->forState($raw)` (a copy, never mutate the stored
filter) and `extractValue()`. Negatives keep NULL rows and cross a relation as `whereDoesntHave`. Header
state for a column with operators is `{value, operator}`, without them the bare value — seed it with
`Column::initialFilterState()`, never by hand.

**Layouts.** `Table::columnFilterLayout(ColumnFilterLayout::Popover)` replaces the header filter row with a
funnel per column (config `wire-table.defaults.column_filter_layout`, default `row`).
`Table::filtersLayout(FiltersLayout::AboveContent|AboveContentCollapsible)` moves the panel above the rows;
`->filtersFormColumns(1–4)`; `->deferFilters()` adds Apply and points the panel's controls at a draft
(`tableState.filterDraft`) that Apply copies into `tableState.filters` — nothing else applies it.

**More.** `SelectFilter::withCounts()` / `->filterWithCounts()` (counts under every other filter, via
`Services\FilterFacets`, cached per component instance under the write generation and
`wire-table.defaults.facet_cache_ttl`; not for relation columns, custom data sources or `visibleForRecord()` columns),
`->optionsFromColumn()` / `->filterAsValueList()`, `DateFilter::presets()` / `->filterPresets()` (stored by
name, resolved per query in `->timezone()`), `Table::cellFilterMenu()` ("Only / Exclude this value", value
read from the record), and `QueryBuilderFilter::make()->constraints([...filters])` for AND/OR conditions
(state `{combinator, rules}`, one level of groups, at most `QueryBuilderState::MAX_RULES` (50) conditions, not in the URL).
Text operators escape `%`/`_` through `LikePattern`. A `DateFilter` compares a day as `col >= day AND col < next day`
(a month likewise; index-friendly, same rows as `DATE()`); with `->timezone()` other than `app.timezone` a
timestamp column is bounded by that day's moments.

### Search syntax

`Table::searchable()` splits the term into words **by default** (`tokenize()` is on): every word must
match, each in any searchable column (`LIKE`/`ILIKE`), a "quoted phrase" stays one word, and a `%` or
`_` the user types is escaped rather than acting as a wildcard. Case and accents follow the DB
collation (`utf8mb4_unicode_ci`: `novak` finds `Novák`); a `CollectionDataSource` folds both sides
itself (`Core\Query\Search\SearchText`). `->search(fn ($s) => $s->literal())` restores one substring
of the whole term. Ranges and wildcards stay **opt-in per table** through `Table::search()`:

```php
use NyonCode\WireCore\Core\Query\Search\SearchConfig;

$table->search(fn (SearchConfig $s) => $s
    ->ranges()      // >100, >=100, <10, <=10, =42, 10..20, 10.., ..20, 2026-01-01..2026-03-31
    ->wildcards()   // nov* / a?b
);
```

Structured codes (`8866 01`, `8866 02` — shared series, zero-padded tail) get `Column::searchAs('code')`:
typing `8866 01..08` becomes one `BETWEEN '8866 01' AND '8866 08'`. The space inside the code also
splits the term, so the range carries the word typed before it and a code column completes both
bounds with it (write the series once); any other column ignores that word and reads `01..08` as the
plain range, so `praha 10..20` still works on the same table. The number must be stored padded and typed as stored
(`1..8` against stored `01 … 08` compares at the typed width and misses the padded series); a range
crossing a width boundary is completed — `8866 50..100` reads as `050..100`. `searchAs()` switches
nothing on by itself: a searchable column declaring a type while the table's search does not read
ranges is refused when the table renders, naming the missing `->search(...)` call.

**Every other search box reads a term the same way — never hand-write `where($col, 'like', "%{$term}%")`.**
A search over a builder and a few columns goes through `Core\Query\Search\WordSearch`
(`app(WordSearch::class)->apply($query, ['name', 'city'], $term)` — the palette, `BelongsToSelect`,
the media and notification screens use it); a list filtered in PHP through `SearchText::matches()`;
a list filtered in the browser through `searchMatcher(term)` from `core/resources/js/support/search.js`
(select options, `CheckboxList`, tag suggestions, the admin menu filter).

`tokenize()` is what makes a first name in one column and a surname in another match together.
`ranges()` only asks a column that can answer — the value type comes from the model's casts, or
from `Column::searchAs('numeric'|'date')` where a cast cannot speak for the column; a comparison
no column can answer is searched as the literal text typed, never as an empty group that matches
everything. A typed date means its whole span (`2026-01-31` the day, `2026-01` the month, `2026`
the year). `Column::searchable(['first_name', 'last_name'])` searches exactly the columns listed;
`Column::searchUsing(fn (Builder $q, string $term) => ...)` OR-combines with the planned columns
and receives one word at a time (the whole term only under `literal()`).

### Relation managers

A relationship-scoped table as a standalone Livewire component. Extend `RelationManagers\RelationManager`,
set `protected string $relationship` (and optional `protected ?string $title`), and define `table()` exactly
as in any `WithTable` component — columns, filters, actions, exports, search and sorting all work. The base
class pins `query()` to the owner record's relationship, so a subclass cannot widen it. Render with
`@@livewire(PostsRelationManager::class, ['ownerRecord' => $author])`.

Any relationship type can be listed; for belongs-to-many the query selects `related.*` so pivot columns
cannot overwrite related attributes or the row key. Create/attach/detach actions call the base helpers —
`$this->createRelatedRecord([...])` (sets the FK; creates + attaches for belongs-to-many),
`$this->attachRelated($id, [...pivot])` and `$this->detachRelated($id)` (belongs-to-many only, `null`
detaches all). Using one against an unsupported relationship type throws a clear `RuntimeException`.

### A table inside a dashboard card

`Widgets\TableWidget` is this package's widget: a few read-only rows of a table in a dashboard card — no
toolbar, no filters, no pagination, no bulk actions. `TableWidget::make()->heading('Recent orders')->limit(5)
->table(fn (Table $table): Table => $table->query(Order::query()->latest())->columns([...]))`. It lives here
rather than in wire-core, which owns every other widget kind, because the engine that renders the rows is
here; before 2.0 it was core's and rendered an empty div, since from there the table could not be reached.

### Gesture layer

The desktop behaviour — keyboard grid navigation, Shift/mod ranges, the drag sweep, the right-click row
menu, the `?` help and the Excel fill handle — is one layer, owned by `Support\TableGestures` and
configured with `Table::gestures()`. **It is opt-in.** Keyboard navigation, range selection and the drag
sweep are OFF for a table that never calls `gestures()`, because each changes how the table answers a
visitor who never meant to operate it (rows enter the tab order, an active row is marked, a press in the
checkbox column starts selecting a block, a Shift+click stops meaning a click). A selectable table starts
as checkboxes and nothing more and mounts no delegated controller at all. Right for a back office, wrong
for a public listing:

    ->gestures()                                                 // the desktop-app table
    ->gestures(false)                                            // not even the quiet capabilities
    ->gestures(fn (TableGestures $g) => $g
        ->keyboard()                                             // arrows, Enter, shortcuts …
        ->dragSelect(false))                                     // … but still no mouse sweep
    ->gestures(TableGestures::none()->contextMenu())             // a prepared set, shared across tables

Six capabilities, each its own setter and `allows*()` reader, with the default a table gets without asking:

| Capability | Default | Covers |
|---|---|---|
| `keyboard` | **off** | roving tabindex, arrows, Home/End, PageUp/PageDown, Enter / Shift+Enter, Space, every `keyboardShortcut()`/`onKey()` against the active row — and what makes the table an ARIA `grid` |
| `rangeSelection` | **off** | Shift / mod / mod+Shift click, Shift+arrow, Shift+Home/End |
| `dragSelect` | **off** | the checkbox-column sweep |
| `contextMenu` | on | any `onContextMenu()` record-action binding |
| `shortcutHelp` | on¹ | `?` |
| `fillHandle` | on² | the Excel-style handle on editable cells |

¹ reads the keyboard layer, so with the default it never opens. ² still needs `Table::fillHandle()`.

The three that stay allowed already need an invitation of their own — actions bound to the context menu,
`fillHandle()`, and (for the `?` help) the keyboard layer this default leaves off — so with the shipped
default a table offers only what it declared itself. The closure receives
this table's gestures and configures them **in place**; its return value is ignored, so a fluent chain and
a multi-line body both work. `TableGestures::defaults()` / `all()` / `none()` are the three starting
points: shipped default, everything, nothing.

Readers, all on `Table` and all consulted rather than re-derived: `usesGridSemantics()` (the single owner
of "is this an ARIA grid"), `keyboardNavEnabled()`, `usesRangeSelection()`, `usesDragSelect()`,
`usesShortcutHelp()`, `usesActiveRowMarker()`, `mountsRecordActionController()`, `getGestureConfig()`
(the `{sweep, ranges}` the client controller consumes), `getRecordActionKeyboardConfig()`, `getTableRole()`,
`hasRowContextMenu()`, `isFillHandleEnabled()`, `getGestures()` (the raw permissions).

**A capability is a permission, never a trigger.** Switching one on never conjures the thing it governs:
a sweep still needs `selectable()`, ranges still need a selection to grow in, `fillHandle` still needs
`Table::fillHandle()` plus editable columns, and `shortcutHelp` cannot outlive the keyboard layer that
listens for the key. `keyboard` is the one **three-state** switch (`false` = the shipped default; `null` = the table decides,
which it takes for record actions or a selectable table — this is what `gestures()` sets, deliberately
NOT `true`, since a table with neither has nothing for the arrows to do; `true` = force it on regardless);
the other five are plain booleans.

**What the layer does not govern: an explicitly declared record action.** `RecordAction::make('view')->onClick()`
is a deliberate statement about that table, not an affordance the table turned on for itself, so it keeps
firing with `gestures(false)`. The exception is `->onKey()`, which needs the keyboard layer to listen with.
Selection is likewise untouched — checkboxes, both select-all controls and the bulk bar work with every
gesture off; you lose the shortcuts to them, not the feature.

**`Table::lazyRowMenus()` — row menus mounted on first open (opt-in, off by default).** By default every
row's right-click menu is an `x-teleport` template, so Alpine starts one live panel per row in `<body>` as
the page starts. With `->lazyRowMenus()` the row ships the same panel markup in an inert
`<template data-record-menu-template>` and the record-actions controller mounts it the first time that
row's menu opens (right click, long press, the `⋯`, Shift+F10); items, calls, keyboard and touch items are
unchanged. Trade-off: an unopened menu is not in the DOM (a browser test must open it before looking for
`[data-record-menu]`), and each row's first open pays for the mount. Worth it on long pages with a row
menu (hundreds of rows); `usesLazyRowMenus()` reads it. It is not a gesture permission — `contextMenu(false)`
still removes the menu.

**It is off on the server, not just ignored on the client.** The delegated Alpine controllers are not
rendered (a table with nothing but the gestures off renders no controller at all and requests no bundle),
`role="grid"`/`role="row"`/roving tabindex go away, rows stop being focusable so a click steals no focus,
the `fillTableCells` endpoint **refuses**, and `shortcutLegend()` drops the rows that no longer apply —
with ranges off, Shift+arrow is not listed in the `?` help because it does not work. The legend is
generated from what the table actually does, so it cannot drift from reality.

The project-wide default is `config('wire-table.defaults.gestures')` — `null`/absent keeps the shipped
default above, `true` turns the whole layer on for **every** table (what a back-office project sets once),
`false` allows nothing, and a map (`['keyboard' => true, 'drag_select' => false]`) mixes on top of the
shipped default; keys match loosely (`drag_select` = `drag-select` = `dragSelect`), and an **unknown key
throws** `TableConfigurationException` rather than quietly doing nothing. A per-table `gestures()` always
wins. Consequence for fixtures and tests: anything asserting `role="grid"`, a roving tabindex, arrow
navigation, a Shift+click range, a sweep or the `?` help must call `->gestures()` first.

The active-row marker appears only when something needs an anchor to grow from — grid semantics, range
selection or the sweep (`usesActiveRowMarker()`). A table left with nothing but a declared click action
marks nothing: the click opens the record and moves on, and a highlight left behind would be an
application affordance on a page that asked for none.

**Phones get buttons instead of gestures.** There is no double click, no right click and no hover to
discover either, so a behaviour-only record action would be *unreachable* on a stacked mobile card — it is
therefore rendered as an ordinary button there, and only there (`getMobileRowActionsForDisplay()` vs
`getRowActionsForDisplay()`). The fallback never doubles anything: row actions keep their order with the
record actions appended after them, a `recordAction('edit')` that only *references* an action already in
`->actions()` yields one button, an action promoted with `->alsoInRowActions()` is already a button and is
left alone, and the fallback buttons count towards `->collapseActionsOnMobile()`. Turn it off with
`->recordActionButtonsOnMobile(false)`.

**Tablets keep the gestures, with a finger.** A tablet gets the desktop table, not the card, so the row's
`wireRecordActions` controller maps them: tap = click, double tap = double click (counted in JS — Safari's
dblclick is unreliable), long press = right click. The menu a finger opens is the right-click menu plus
`Table::getTouchMenuActions()` — the same fallback list, minus what the menu or the actions column already
holds — and a table with an actions column shows a `⋯` (`data-testid="row-touch-menu"`) there on
`(pointer: coarse)` only — whenever the row has a menu at all (`Table::hasTouchGestures()`), since a
right-click menu with no touch items is still unreachable with a finger. Nothing to declare; it follows `recordActionButtonsOnMobile()` and the
`contextMenu` gesture switch. Do not add touch buttons or a second menu of your own for this.

The card renders a **copy** with the keyboard shortcut stripped (`HasKeyboardShortcut::withoutKeyboardShortcut()`,
new in wire-core). A rendered action button binds its `keyboardShortcut()` as a **window** listener
(`x-on:keydown.{key}.window` in `wire-core::actions.button`) and the stacked cards are in the document at
every width — so without this one `Delete` press ran an `onKey('Delete')` action once per card behind the
desktop table. General rule: **never render the same shortcut-carrying action on two surfaces.**

### JavaScript assets

The table's Alpine controllers (`wireRecordSelection`, `wireRecordActions`, `wireFillHandle`,
plus core's `wireDropdown`/`wireContextMenu`/`wireEditableCell`) ship as pre-built bundles
served from each package's own asset route — nothing to publish, nothing to build.

**The primary delivery path is `@@wireStackScripts` in the app's layout `<head>`.** The
per-surface `@@include`s of `partials/selection-assets.blade.php` & co. are now a **fallback**:
they still work, and they dedupe against the directive, but tell an app to add the directive.
Only a bundle already in the initial document survives Livewire's cached Back/Forward path,
which does not await newly injected head scripts — that is what `wireRecordSelection is not
defined` after a `wire:navigate` (dead dropdowns, a grey sheet-backdrop scrim over the table)
comes from. `@@wireStackScripts('wire-table')` narrows it to one package.

Registration rules live in the wire-core guidelines: register unconditionally, never only from
`alpine:init`; lazy the heavy bodies, never the registrators.

### What the browser can call

Livewire answers every public method on a component. Those `WithTable` keeps public for PHP — the
`execute*WithData()` entry points, `queueTableExport()`, `queueTableImport()`, `importTable()`, the
`dump*`/`dd*` debugging helpers and the data getters (`getRecord()`, `getSelectedRecords()`,
`getTableRecords()`, `getSubRows()`, the summaries…) — are marked `#[ServerOnly]`
(`NyonCode\WireCore\Foundation\Attributes\ServerOnly`): a wire call to one fails as an unknown method.
Never bind one to `wire:click` or `$wire`; call it from a method of your own that checks what it must.
Mark your own PHP-only public methods the same way. The rest is enforced server-side whatever the
browser sends:

- The `$confirmed` argument of `executeTableAction()` / `executeBulkAction()` / `executeHeaderAction()` is
  **ignored** — a click cannot skip `before()` hooks. PHP that needs the confirmed pass calls the
  `*WithData()` method with `confirmed: true`.
- A modal frame's action, record, kind, halt rules and lock baseline are sealed; the browser writes only the
  form fields and visibility flags.
- `exportTable($format)` answers only a format the table's `ExportAction` offers the current user (403;
  400 for no format at all). Put `authorize()` / `permission()` on the `ExportAction`, not on a Blade button.
  A table with no `ExportAction` refuses `exportTable()` (403) unless `Table::exportable(bool|Closure)` opts
  in. The call renders nothing; with the `exports` route group placed (automatic while
  `wire-table.export.route.automatic`) it redirects to a one-use, user-bound streamed download link. Past
  `wire-table.export.max_rows` (10 000, null = off) it queues the export, or refuses with the count when
  the host's `mount()` takes parameters. `RunExportJob`: `$tries = 1`, timeout, `failed()`, encrypted,
  re-checks `allowsTableExport()` on the worker.
- Search, sort and column filters ignore a column the user is not authorized to view; a sort the header does
  not offer falls back to `defaultSort()` (which itself may name any attribute or relation path, sortable or not), and the direction is normalised to `asc`/`desc`. The search term
  is cut to `wire-core.search.max_terms` words (16; `SearchConfig::maxTerms()` per table).
- Changing the filters in any way (clear, remove, cell filter, saved view) drops an "all matching" selection
  back to an explicit one.
- `Table::authorize()` (the model's policy) and `authorizeCreate|Update|Delete|View()` are enforced and fail
  closed: an inline write or fill asks `update` (the editor is drawn read-only), an action asks the ability it
  exercises — `DeleteAction` `delete`, `EditAction` `update`, `ViewAction` `view`, an action of your own via
  `->recordAbility('delete')`, a header action via `->recordAbility('create')`. It never filters rows; scope
  the query for that.
- Bulk actions are authorized per record: `->authorize('delete')` / `permission()` / `authorizeUsing()` on a
  `BulkAction`, the table's rule for its record ability, and the inactive-row locks (`selectable(false)`, and
  the edit lock for an `update` action such as `BulkEditAction`) are asked of each selected record — "select
  all matching" included. Refused records are left out and counted; a run with none left is refused.
- Inline writes: `authorizeInline($ability)` is asked with the record (a policy's `update` works) for every
  editable column, and a cell `visibleForRecord()` hides is not writable for that record. A plain
  `->editable()` column honours `rowInactive()` too; `ToggleColumn`/`CheckboxColumn`
  store booleans only; a failed write is reported and the browser sees a generic "Save failed".

**Queued exports, imports and actions run as the user who started them** (`QueuedInitiator`): signed in on
the worker for the job, signed out however it ends, so `auth()`, query scopes and `authorize()` answer for
that user. A user who can no longer be signed in fails the job instead of running it as nobody. **A host
whose `mount()` takes parameters cannot queue an export or import** (`ExportException`/`ImportException`
when queued) — the worker rebuilds the class with nothing; use `exportTable()`/`importTable()` there. Each
queued export writes into its own ULID folder under `directory`. Exports blank the cells a column hides by
`visibleForRecord()`, read a sorted query in key-ordered chunks (no lost or repeated rows), and batch the
summary totals into one query.

### More

- Summaries: per-column `->summarize(...)` with footer scope toggles; grand totals computed in SQL. A column's `numeric()` / `money()` formats its totals too, so do not repeat it as `summaryDecimals()` — reach for that only when the total should read differently from the cells.
- **Resources are not this package.** An entity's owner layer lives in `wire-core` (identity + `ResourceRegistry`) and `wire-panels` (surfaces + pages); a table is *given* to a resource, it does not own one. `packages/table/tests/Unit/Architecture/TableOwnsTablesTest.php` enforces that — no owner-layer namespace, no owner-layer import, no page view. See the wire-panels guidelines.
- Sub-rows: expandable child records via `->subRows('relation')` + `->subRowColumns([...])`, with per-parent subtotals, `->subRowsLimit()` ("show more"), and an interactive filter bar (`->subRowsFilterable()`, filters the **children**). Expansion is one baseline, not a per-row list: `->subRowsDefaultExpanded()` sets where rows start, the master chevron in the expander column header (or `toggleAllRowExpansion()`) moves it, and it survives pagination + is stored per user with `rememberColumns()`. `flattenSubRows()`/`toggleFlattenMode()` were removed in 2.0 — they never flattened anything, they were a second name for this baseline. `subRows()` is table-wide, so **every** row gets a chevron unless `->subRowsVisible(fn ($record) => ...)` says which records can have children at all — rejected records lose the chevron, the panel and their share of the eager load, but keep an empty expander cell so the columns stay aligned (the result is memoized per record, so the callback may query — prefer a `withCount` attribute). It is not "has none right now" — that case is `->subRowsHideWhenEmpty()`, which is **not** the same closure written by hand: it makes the table's own query carry a constrained presence count (its own alias, so a rollup count column keeps `{relation}_count`), so the per-row check is an attribute read rather than a `COUNT` per row. That count honours `subRowQuery()` and `Filter::subRows()` but deliberately **not** the interactive `subRowsFilterable()` bar, whose values change per parent. Both conditions compose, cheap one first. With either condition, a page where no record gets sub-rows drops the whole expander column (header, filter cell, row cells, footer/subtotal spacers, colspans — one answer, `ShellRenderPlan::$hasExpanderColumn` from `Table::showsExpanderColumnFor()`); custom views that draw a cell for that column must read the same flag, never `hasSubRows()`. `->subRowsExpandable(false)` means always open: every panel with something to show is expanded, no chevrons, toggle calls are ignored. `->subRowActions([...])` run against the **child**, found through its parent (table query → that parent's `subRowQuery()`); the parent's `rowInactive()` lock and a parent rejected by `subRowsVisible()`/`subRowsHideWhenEmpty()` refuse them, and a name shared with a row action runs the surface that was clicked. `subRowQuery()` may mutate the builder without returning it. `DeleteAction::make()` is only a confirming preset — give it `->action(fn ($record) => $record->delete())`.
- **`Actions\BulkEditAction::make()->fields([...])`** sets fields on every selected record: each field behind a "Change …" toggle, only switched-on fields written — and only those a form save would write (not hidden/disabled/read-only/`dehydrated(false)`; the field's own visibility is kept next to the switch) — saved per record through Eloquent, a policy `update` refusal or a model guarding a changed attribute skipped and counted.
- **The bulk bar sits above the rows on a phone too.** `Table::bulkBarAtBottomOnMobile()` (or `wire-table.defaults.bulk_bar_at_bottom_on_mobile`) pins it to the bottom edge below `sm` instead; it then floats over the rows and over an app's own bottom navigation, which the app clears with the `--wire-table-bulk-bar-offset` CSS variable.
- **A large selection is a query, not a `Collection`.** Besides the keyed selection, the user can "select all matching the filter" (`selectAllMatchingRecords()` / the bulk-bar escalation), stored as a mode whose list holds the *exclusions* — a filter/search change drops it back to explicit keys. A bulk-action callback still receives a `Collection`, but `Table::bulkMaxRecords()` (default 1000) caps what one action loads and the action **refuses out loud** past it. For an action that must handle any size, walk it: `->eachSelectedRecord(fn (Model $r) => ..., chunk: 500)` or `selectedRecordsQuery()` — never expand it into keys yourself. Under `bulkMaxRecords(null)` a callback that does not name `$records` gets a lazy set over keys frozen at run time, nothing preloaded. A `->queue()` bulk action is not held to `bulkMaxRecords()` but to `wire-core.actions.queue.max_keys` (10 000, refused before listing): it carries the keys (`freezeSelectedRecordKeys()`, one query, no models), and the worker reads them in chunks as a `LazyCollection` (a `Collection`-typed `$records` gets it gathered).
- Grouping with subtotals, and exports (`withSummaries`).
- **A queued export is a different delivery, not the same one moved.** A download is a `StreamedResponse` and a job has none to return, so every exporter writes through `Exporter::writeTo(string $path, …)` and `export()` is that method inside a response wrapper — `php://output` is a path like any other, which is what keeps a download and a stored file the same rows, columns and summaries (a custom exporter must implement `writeTo()`). `$this->queueTableExport(format, disk, directory)` dispatches `RunExportJob`, which carries a **component class and the table state**, never a query: a query is closures and a builder that do not survive serialization, so the host is rebuilt and re-asked — and without the state travelling with it the worker mounts fresh, so a user who filtered to twenty rows would receive all ten thousand. The file lands via `TableExport::store()` (temp file → `Storage::disk()->put()`, so S3 works) and the user is told where by notification, because a large export finishes with no request left to flash into.
- **A queued import needed nothing new in the import pipeline** — `TableImport::import(string $path)` was already path-in, result-out. `$this->queueTableImport($path, $disk)` takes a **disk path, not the temp upload's real path**: store the upload first (`$file->store('imports')`) and pass what that returns, because the worker may be another machine and `CsvImporter` opens with `fopen()`, which does not speak S3 — the job pulls the file down to a temp path itself and deletes it after. Counts arrive as a notification (**warning**, not success, when rows were rejected), since a queued run has no return value. A **missing file throws** `ImportException::fileNotFound()` rather than importing nothing: the CSV reader treats an unreadable path as "no rows", which is right when the user is watching and a lie on a queue, where "imported 0 row(s), 0 failed" is indistinguishable from an empty file.
- Inline editing via `TextInputColumn` / `ToggleColumn` / `SelectColumn`. All three share one canonical Alpine component (`wireEditableCell`): the cell updates **optimistically**, rolls back on failure, and carries the row version for **optimistic-lock** conflict detection (conflict shown inline on the cell; opt-in toast via `Table::notifyEditConflicts()`). The version is `RecordVersion` — the model's own `updated_at` column, so `const UPDATED_AT` is honoured; do not hand-roll the stamp, a literal `->updated_at` read renders the `'0'` sentinel for such a model and `conflicts()` reads `'0'` as "the client never had a version", leaving every edit on it unguarded. Edits the **same request** made are not a conflict: Livewire bundles calls issued in one tick into one request, so tabbing out of one cell straight into another on the same row sends both holding the version from their shared render — `RecordVersion` remembers the stamp each record carried when the request opened and accepts it however many times that request has written since, while a version matching neither the current stamp nor that baseline is still refused. The save (`updateTableCell`) **renders**, and the cell reconciles from a sync node rather than being reset by the morph (see gotchas). Server-side `canEdit(Model $record)` enforces per-record `disabled()`/permission — client `disabled()` is cosmetic only. A **relation cell** (`customer.name`) writes the related row, so its version is `Support\CellVersion`'s composite `{record}~{relation}={related}` and the commit locks and checks the related row too; treat the token as opaque and never build it by hand — send back the version a cell rendered or a commit returned.
- `TextInputColumn::maxLength()`/`minLength()` and, on a `numeric()`/`integer()`/`decimal()` input, `min()`/`max()` are server rules too (the forms `Support\ConstraintRules`): an over-limit cell save, live check or fill is refused with the cell's validation message. A bound in `->rules()` wins; don't restate `max:` beside `maxLength()`. `step()` and `pattern()` stay browser-side.
- `SelectColumn` is the shared combobox (`wire-core::partials.select-control` with `part: 'trigger'`), bound to the cell's `wireEditableCell` value — never entangled. Options live in ONE `<template data-select-panel>` per column per table (`RendersCellPanel`, drawn by the data region), cloned on first open; the cell is a skeleton filled per row (0 view renders per row). Use `->searchableOptions()` (NOT `->searchable()`, which is table search), `->multiple()` (cast the attribute to `array`; written on close), `->createOptionForm()` + `->createOptionUsing(fn (array $data) => key|Model)`, `->selectablePlaceholder()` (else null is refused), and `->native()` / `->nativeOnMobile()` / `->touchOnMobile()`. `validate()` refuses any value outside the options — do not rely on the list the browser shows.
- **Column layout.** `Table::resizableColumns()` (header grip → `resizeTableColumn(name, px|null)`, state `columns.widths`, 48–1200px) and `Column::pinned()` / `Table::pinnableColumns()` (`toggleColumnPin(name)`, state `columns.pinned`): pinned columns are drawn first and sticky, offsets measured by `wire-table-columns.js`; both persist with `rememberColumns()` and saved views, read through `Support\ColumnLayout`.
- **Paste and copy.** With `fillHandle()`, a tab-separated block pasted into an editable cell goes down/right over the fillable columns as one `fillTableCells()` call with one `{column, value, records}` entry per cell (same server rules as a fill); in a grid table Ctrl/⌘+C copies the selected rows (or the focused one) as TSV.
- **Fill (Excel-style), server side.** `Table::fillHandle()` opts a table in to writing one value across many rows in **one** request (`fillTableCells`); `Column::fillable(false)` excludes a column that is otherwise editable (a unique code, an invoice number), and `Table::fillMaxRecords(int)` caps a single request (default 500). Each record still goes through the full per-record path — `canEdit()`, its own rules, its own optimistic-lock version — so a fill is deliberately **not** all-or-nothing: one row losing its race is reported as a per-record failure while the rest land. Records are resolved through the table's own query, so a key outside it is never written. The endpoint refuses outright unless `fillHandle()` is on. Per-cell `CellUpdating`/`CellUpdated` fire exactly as for a single edit — there is no separate bulk event. The payload is a **list** of `{column, value, records}` entries where `records` maps record key to the optimistic-lock version the client holds (a map, not a bare list of keys — PHP casts a numeric string array key to an int, so `{"15": "…"}` and `["…"]` would be indistinguishable). Driving `fillTableCells` repeatedly means sending the versions the previous call **returned**, never the ones you started with — that is what a later request needs, and a fill in a request of its own is refused without it. (Two fills bundled into the *same* request are forgiven by the baseline rule above; do not rely on it, since which calls share a request is Livewire's decision, not yours.) The version is `updated_at` to the second, so two writes inside one second are indistinguishable and a stale version is not caught there.
- Conditional row styling: `Table::rowColor(string|Closure|null)` tints a whole row with a semantic/hue color resolved by the canonical `HasColor` owner (return `null` from the Closure for no tint; a tinted row gets a same-hue hover and drops the neutral hover/striping). `Table::rowClass(string|Closure|null)` adds arbitrary classes (the Closure receives the record). Prefer `rowColor()` over hand-written `bg-*` classes; combine both for e.g. a danger tint + `font-semibold`.
- **Inactive records (a row that stays and stops being writable).** `Table::rowInactive(bool|Closure $when = true, Closure|InactiveRow|null $configure = null)` marks records inactive — a cancelled order, a voided line, an archived customer: still listed, searched and counted, no longer editable. The second argument configures `Support\InactiveRow` **in place** (the `gestures()` pattern): `->strikethrough()` (off by default — it claims the *value* was voided), `->dim()` (on by default), `->color('danger')` (feeds the same canonical row tint `rowColor()` uses; an explicit `rowColor()` wins over it), `->editing(true)`, `->selectable(false)`, `->actions(false)`. **The lock is server-side and reuses the existing gate**: the table pushes its rule into every editable column's per-record disabled state through `Contracts\InheritsRecordState`, so `Column::canEdit()` refuses the write in `CellEditPipeline::commit()` — a forged request and a fill-handle drag included — and a column's own `disabled()` still applies alongside (either one disables the cell, in any declaration order). The row carries `aria-disabled` + `data-inactive`, the strike names the row's inputs explicitly (`<input>` does not inherit `text-decoration`), and the stacked card gets the same state. `selectable(false)` makes the checkbox `inert`, skips the row in "select page" and refuses a forged toggle — but a **"select all matching"** selection is a query, so a PHP predicate cannot narrow it and a bulk action must check the record itself. `actions(false)` makes the action cell `inert`, skips the context menu and refuses `executeTableAction()`/`openActionModal()` — a *bound* record action (`onClick()`/`onDoubleClick()`) included, since it runs through the same two methods; only `recordUrl()` (a plain link) is untouched. Project-wide defaults: `config('wire-table.defaults.inactive_rows')`.
- Per-user column memory: `Table::rememberColumns('key')` loads each user's saved hidden-column set on mount and persists it on every toggle, scoped to `auth()->user()` (one key serves all users; stale column names are ignored). Storage is a driver chosen in `config('wire-table.preferences')` — `null` (default, no persistence), `session`, or `database` (publish `wire-core::migrations` → `wire_preferences` table). The store itself lives in wire-core (`Foundation\Preferences`) because a dashboard layout uses the same one. `Table::preferenceDriver($driver)` overrides per table; a "Reset columns" control clears the saved layout. Implement `Foundation\Preferences\Contracts\PreferenceDriver` for a custom store.
- **Record actions (whole-row interaction), a distinct group from `->actions()`/`->bulkActions()`/`->headerActions()`.** `Table::recordActions([...])` / `recordAction(string|Action|RecordAction)` bind an action to a row gesture: `Action::make('edit')->onDoubleClick()` (also `->onClick()`, `->onContextMenu()`, `->onKey('Delete')`, `->on('custom')`). Those fluent triggers are `Action` macros that **return a `RecordAction`** (a table-owned wrapper — the shared `Action` class stays clean); it belongs in `recordActions()`, and `->actions()` rejects it out loud. A bare name (`recordAction('edit')`) references an action already in `->actions()`. Execution reuses `openActionModal`/`executeTableAction` (auth, confirmation, forms unchanged) — no second pipeline. **Behaviour-only by default** (no button — this is what makes a table feel like an app); `->alsoInRowActions()` also renders it in the column, `->behaviorOnly()` states the default. **One delegated Alpine controller (`wireRecordActions`) on the `<tbody>`** — never per-row — resolves the row from `data-row-key` and ignores clicks on any interactive element inside the row (buttons/checkboxes/links/editable cells/dropdowns) with no `stopPropagation()` needed. `onContextMenu()` feeds the row context menu (a single delegated menu, positioned at the cursor; closes on outside-click/Escape/scroll). When selectable, the default trigger is **double-click**, leaving the single click free for selection work — a *plain* click only marks the row (active row + range anchor) and never ticks the checkbox, while a **modified** click is a selection gesture and never runs a bound action (see the selection-gestures bullet). Keyboard nav needs `gestures()` **and** a table the keyboard can drive row by row — record actions **or** `selectable()`/`bulkActions()` (`Table::usesGridSemantics()` is the single owner of that decision; see the gesture-layer bullet): `role="grid"`, roving `tabindex`, ↑/↓ move the active row, Enter/Shift+Enter run the primary/secondary, Menu key **and Shift+F10** open the context menu, `?` opens the shortcut help, and each action's `keyboardShortcut()` fires against the active row. **Pointer and keyboard share one active row**: a click marks the row (an Alpine `:class`/`:tabindex` binding, so the marker and the tabstop survive the Livewire morph every update triggers, follow the record through a re-sort, and fall back to the first row when it leaves the page), the active row drops its hover tint so `hover:bg-*` cannot paint over the marker, keys reach the grid only when a **row itself** has the focus (a keystroke inside a row button/editable cell/dropdown is that element's), the grid is inert while a dialog is open, and closing a modal hands the focus back to the active row. Style with `recordActionHover('primary')` (else neutral) and `activeRowClass(...)`. Desktop pointer + keyboard feature; touch cards and sub-rows are excluded by design.
- **Selection gestures (mouse + keyboard), one shared Alpine component.** Every selection surface — the checkboxes, both select-all toggles, the bulk bar, the mobile cards, the keyboard — drives one `wireRecordSelection` component reached via `[data-selection-root]` (optimistic; no per-keystroke roundtrip). Mouse: the **whole selection cell** toggles (`[data-select-cell]`, not just the 16px box, and the cell is registered interactive so the click never reaches a record action), Shift+click ranges from the anchor, mod+click toggles one row anywhere on it, mod+Shift+click adds a block, and **dragging down the checkbox column sweeps** rows in (additive only, mouse only, engages on the first row-changing move so a plain click stays a click). Keyboard: Space toggles + anchors, Shift+↑/↓ ranges, Shift+Home/End and mod+Shift+↑/↓ range to the edge, Home/End/PageUp/PageDown navigate, mod+A selects the page. **A range writes `base ∪ range`, not the range alone** — the snapshot minus the contiguous block around the anchor, so rows selected elsewhere survive; a range gesture **never rewrites `mode`**, which means in "all matching" mode (where the stored list is the *exclusions*) a range **deselects** and mod+A stands down. The anchor is one-shot and invisible; with no anchor of its own the range grows from the far edge of the block the active row sits in. Drop single rows with Space or mod+click, not a range. Keys reach the grid only when a **row itself** has the focus. **The grid reserves the keys it navigates with** — `->onKey()` on Enter/Space/arrows/Home/End/PageUp/PageDown/ContextMenu/F10/`?` throws a `TableConfigurationException` at configuration time rather than dropping the binding silently (a `keyboardShortcut()` on the action itself is only skipped); `Backspace` is deliberately not reserved and acts as a JS-side alias of `Delete`. ARIA: `aria-rowcount`, `aria-multiselectable`, `aria-rowindex` counted through the **whole result set** (not the page), bound `aria-selected` per row, and a polite live region that is in the DOM from the first paint and empty until the first change. The active-row marker is a tint **plus** a leading stripe (`activeRowClass()` replaces both halves) — the tint alone is ~1.1:1, under the 3:1 non-text contrast floor. `Table::shortcutLegend()` returns the same gesture list as data (`ShortcutHint` value objects) for rendering elsewhere.
- **The selection checkbox is drawn by hand, and its mark is wire-table's own icon set.** The row box is a `role="checkbox"` **button**, not a native `<input>` — Alpine owns the selection, and a range sweep has to survive a shift-click a native input would consume — so unlike every other checkbox in the stack (wire-forms' `Checkbox`/`CheckboxList`, wire-core's checkbox entry, all painted by `@tailwindcss/forms`) it has no browser mark to inherit. It draws `table:checkbox-check` and `table:checkbox-indeterminate` from `Support\Icons\TableIconSet`, registered under the `table` prefix and swappable like any other set. These are **checkbox marks, not general-purpose glyphs**: 16x16, stroked at 2 units with round caps, inset clear of the border and stretched to the button's *content* box (no size class — `absolute inset-0` alone, so the mark centres itself inside the 1px border). For a tick in a button or a badge, keep using Heroicons' `check`/`minus`. One owner per state — `Table::getSelectionCheckIcon()` and `getSelectionIndeterminateIcon()`, resolved once per request — and the row, the header select-all and the stacked card all echo the same string, so the two states of one control cannot drift apart. **The tick draws itself in**: the `<span x-show>` transitions `stroke-dashoffset` from 12 to 0 over 200ms, which works only because `stroke-dashoffset` is an *inherited* property and so reaches the `<path>` two levels down. If you replace the glyph, keep the fallback pointing the same way — it declares `stroke-dasharray` and deliberately **no** offset, because an undeclared offset computes to 0, the fully drawn mark; written the other way round (hidden by default, revealed by a utility) a Tailwind build that never emitted the arbitrary utilities would hide the mark for ever and read as a broken checkbox. The three transition attributes cost ~101 B/row, which is why `TablePayloadFuseTest` budgets this cell and why there is no leave stage.
- **Empty-state actions — the way out of an empty table.** `Table::emptyStateActions([...])` renders actions inside the empty state (`->emptyState()` only sets heading/description/icon), typically "create the first record". It accepts a row `Action` **or** a `HeaderAction`, and the empty state is a **record-less** surface: both kinds execute through the header-action host methods (`executeHeaderAction` / `openHeaderActionModal`), never the row pipeline, so `->form()`, `->requiresConfirmation()` and the modal stack all work unchanged while `findHeaderAction()` searches both surfaces. Three rules follow from having no record: only a **static** `->url('/posts/create')` resolves (a per-record `->url(fn ($record) => …)` closure stays unresolved and the action renders as a plain button); an empty-state action needs a **name of its own**, because sharing one with a header action renders both when the table is empty (duplicate `data-testid`, and a `keyboardShortcut()` window listener bound twice); and they are **not** shown when a *filter* emptied the table — that state keeps offering the filter reset, since the records exist behind the filter. Under `stackedOnMobile()` the card empty state renders the same actions from a shortcut-stripped copy, so a browser-test selector matches twice (one per layout) and only one binds the shortcut.
- `Table::rowContextMenu([...actions])` was **removed in 2.0**. Bind the trigger instead: `recordAction(Action::make('edit')->onContextMenu())`. Doing so makes the table a grid (rows carry role/tabindex, the menu becomes keyboard-reachable, ~260 B/row more), and an `ActionGroup` is no longer accepted in the list — bind its actions one at a time.
- **Mobile (`Table::stackedOnMobile()`).** Below the breakpoint each row becomes a card whose hierarchy is five derived slots — title (first column), metric (last right-aligned, e.g. `money()`), meta (badge columns), subtitle, and a label/value grid for the rest — overridable per column (`->mobileMetric()`, `->mobileMeta()`, …) or per table (`->mobileCard(fn (MobileCardConfig $c) => $c->title('number')->metric('total'))`). The header row is hidden, so its controls move into the card view: an always-visible select-all strip, a sort control, sub-row children with their subtotal, the summary totals, and the **empty state** — which is the same canonical surface as the desktop one, so a custom icon/description, the filter-empty reset and `emptyStateActions()` all render on a phone. `->collapseActionsOnMobile()` folds row actions into one dropdown. **Record actions fall back to buttons here**: every record trigger is a desktop one, so a behaviour-only record action renders as an ordinary button on the card (and only there) — one declaration, a gesture on the desktop and a button on a phone. It never doubles an action already in `->actions()`, one referenced by name, or one promoted with `->alsoInRowActions()`, and the fallback buttons count towards `collapseActionsOnMobile()`; the card's copy drops the action's `keyboardShortcut()` (`HasKeyboardShortcut::withoutKeyboardShortcut()`), because a rendered button binds its shortcut as a *window* listener and the cards are in the document at every width. Opt out with `Table::recordActionButtonsOnMobile(false)`. **The toolbar folds too, separately**: `Table::collapseHeaderActionsOnMobile(bool $collapse = true, int $threshold = 2, string|false|null $label = null, string|Icon|null $icon = null)` collapses the *header* actions into one `ActionGroup` dropdown behind a **named** trigger ("Actions" in the brand colour by default — a bare "⋮" is where nobody looks for the page's way in; name what is behind it with `label:`/`icon:`, `label: false` keeps the icon-only "⋮") — no `stackedOnMobile()` needed (the toolbar is the same at every width), switched on the table's `mobileBreakpoint()` (`sm` by default) rather than the stacking breakpoint, counting only actions the viewer may run, and rendering the folded copy shortcut-less for the same window-listener reason.
- `Table::queryString()` persists state to the URL.
- **Project-wide defaults live in `config/wire-table.php`, and a table's own call wins.** `defaults.per_page` / `per_page_options` (positive integers — there is no "all" page size; anything else throws `TableConfigurationException`), `searchable`, `sortable`, `striped`, `hoverable`, `text_input.*` (every `TextInputColumn`) and `notification_driver` (a driver class; `null` = `wire-core.notifications.default`). They are read lazily, so read them through the getters (`getPerPage()`, `isSearchable()`, …) — the properties are `null` until set. `searchable(false)`/`sortable(false)` are enforced **server-side**, not only by hiding the controls: a stale `?sort=`, a saved view or a client writing `tableState` cannot search or re-order such a table (an unsortable table keeps its `defaultSort()`). A saved view's page size is clamped to the table's options like any other.
- **Test helpers on `Livewire::test()`** (`Testing\TableTestingMacros`): `searchTable()`, `sortTable($col, $dir)`, `filterTable($name, $state)`, `resetTableFilters()`, `selectTableRecords([...])`, `callTableAction($name, $record, $data)`, `callTableBulkAction($name, [...], $data)`, `assertCanSeeTableRecords([...], inOrder: bool)`, `assertCanNotSeeTableRecords([...])`, `assertCountTableRecords(int)` — prefer them over raw `tableState.*` paths in Pest. They take the browser's path: `callTableAction()` without data runs the action as its button does (`before()` hooks and halts included — no confirmed flag), and with `$data` (and `callTableBulkAction()` always) it opens the modal, fills its form and submits it, so validation runs and a bad value is a validation error, not a write.
- **`Table::shareViews(true|ability|Closure)`** lists user-less saved views for everyone (needs a `SharesViews` store — the database driver); publishing and deleting re-checked server-side; a guest over such a store keeps no views of their own.
- Browser-testing hooks: every active part carries a stable `data-testid` — `table-search`, `table-filters-trigger`, `table-filter-reset`, `filter-chip-{name}`, `column-filter-chip-{name}`, `table-column-toggle`, `table-per-page`, `table-page-prev|next|{n}`, `table-sort-{col}`, `table-filter-{col}`, `table-cell-{col}`, `table-editable-{col}`, `table-row` (+ `data-row-key`; mobile `table-card`), `table-select-all` / `table-row-select`, `table-row-expand`, `table-bulk-bar` / `table-deselect`, and `action-{name}` / `header-action-{name}` / `bulk-action-{name}` / `menu-action-{name}` (all with `aria-label`) — so Pest v4 Browser Testing targets them at the user level. An **empty-state action reuses the testid of its kind**, and under `stackedOnMobile()` it matches twice (desktop table + card layout), so select the visible one. Actions and filter options are also reachable by visible text. Column-static render metadata is resolved once per column (`$columnMeta`) instead of per cell.

### Performance

The table renders each cell and each action **once per row**, so per-row cost scales with
rows × columns (× actions). Keep the per-row work cheap and lean on the levers the package
already gives you:

- **Pagination has three modes, and they are not interchangeable.** The default is length-aware:
  numbered pages, and a "showing 1 - 10 of 240" line, paid for with a COUNT query.
  `Table::simplePagination()` drops that COUNT — so it offers **prev/next only** and states no
  total, which is the trade, not a defect. `Table::cursorPagination()` is the fastest over a large
  or shifting set and also offers prev/next, but it can state neither a total nor a position — a
  cursor is an opaque point in an ordering, not an offset. Its controls are driven by
  `setTableCursor()` rather than `previousPage`/`nextPage`, because Livewire's pagination is
  page-based and has no cursor equivalent; the cursor lives in table state and is **dropped
  whenever the set is re-sorted or narrowed**, since it would otherwise point into an ordering that
  no longer exists. Reach for simple when the COUNT is the cost you are avoiding and a total is not
  needed on screen; reach for cursor when the set is large or shifting under the reader.
- **Defer off-screen tables.** `Table::lazy()` returns no rows and runs no query until the
  table scrolls into view (optional `->lazyPlaceholder(...)`). Use it for tables below the fold
  or in tabs. It defers the JS too: the table's Alpine bundles ship with the *deferred* render,
  which is safe because every bundle registers unconditionally (not only from `alpine:init`)
  and Livewire runs a response's new `@@assets` to completion before morphing it in. So
  `lazy()` is a lever for query cost, render cost **and** first-paint script weight.
- **Defer action-group menus.** `ActionGroup::make([...])->lazyMenu()` ships only the trigger plus
  a serialized item spec per row and builds the menu client-side on first open — zero per-row menu
  Blade renders (an eager group renders one view per item per row). Opt-in; the default is eager.
  Trade-offs: keyboard shortcuts and `wire:click` modifiers on menu items are not wired in lazy
  mode. Reach for it on large tables whose every row carries a multi-item action dropdown.
- **An interaction inside the table re-renders only the table.** The desktop table, the stacked
  mobile cards and the pagination footer are one Livewire island, and Livewire targets the nearest
  enclosing island automatically — so a sort, a page change, a cell save, a sub-row expansion or a
  row action renders that region alone and leaves the toolbar, the filter panels and the modals
  neither rendered nor morphed. What it saves is the chrome, which is a fixed size, so the share
  depends entirely on the table: 43% less markup on a four-row page, but **36% of the render time
  and only 9% of the bytes** on a 25-column, 20-row page, where 500 cells dwarf the chrome. Judge
  it by the absolute figure — roughly 50-90 kB a render — not by a percentage. Anything fired from
  **outside** the table — the search box, a filter, a column toggle — still renders
  everything, so nothing goes stale. **A poll tick never does**: it answers with changed rows,
  nothing, or the data region alone, sends nothing while an action modal is open, and renders
  in full only when its request also carries something else (`Support\PollCommit`). Never make
  a tick re-render the component — it morphs open modals and floating panels mid-use. You get this without asking for it; the one thing to know is
  that a **custom action whose only effect is outside the table region** (say it writes a property
  that a heading above the table reads) will not repaint that heading when fired from a row. Put
  such an action in the toolbar, or have it dispatch to the surface that owns the heading.
- **`Table::rowPartials()` answers a cell save with the row, not the table.** Opt-in, and worth
  it on exactly one shape: a wide editable grid where the edit *is* the work. On a 25-column,
  20-row page an inline save costs 49.3 ms and 556 kB as a normal render of the data region, and
  **3.2 ms and 26 kB** as one row. The server picks the row at write time and sends it as a
  `wirePartials` effect; the client morphs it into the `wire:partial="row-{key}"` anchor. A table
  without the flag emits no anchor and pays nothing.
  **What you trade:** a row re-rendered on its own keeps its position, so an edit that would move
  the record under the current sort leaves it where it is until the next full render. A write that
  takes the record OFF the page (out of the filter, past the page's end under the sort) renders the
  data region as without the flag; a refused value renders nothing; several saves in one request
  each answer with their own row; a row some listener changed shows on the next full render.
  **The server decides, not the cell:** every editable cell aims its write at the `data-region`
  island, and `queueRowPartial()` declines that island (`IslandRenderSkip`) once the row is queued.
  Do not strip the island off a cell's call to get the row-only answer — a cell without it falls
  back to a whole-component render when the row cannot answer.
A write answers with **everything it moved**, not just the row: the record's card where the table
  is `stackedOnMobile()` (the same record rendered again for the width that hides the table), and
  the totals where it has any (`wire:partial="summary"`, computed over the whole filtered set, so
  any write moves them). Refresh one and not the others and a phone keeps the old value while the
  footer keeps the old total.
  A **grouped** table is covered too: each subtotal ROW carries its own anchor rather than the
  group carrying one, because a subtotal is several `<tr>`s and `wire:partial` addresses a single
  element — the alternative, a `<tbody>` per group, would break the invariant that the delegated
  record-actions controller has exactly one root.
  **The one write that still takes a full render** is a property of the write rather than the
  table: editing the column the table groups BY moves the record to another group, which changes
  the page's shape and is not something any set of regions can describe. `usesRowPartials()` is
  the honest answer to whether the feature is on.
- **With `rowPartials()` on, a poll answers with the rows that moved.** `refreshTable()` — what
  `poll()` calls and what the `live(broadcast: true)` bridge nudges — compares each row on the
  page against a hash of the record it last sent, and queues a partial for the ones that changed:
  nothing at all when nothing moved, the data region's island when the page's *shape* changed (a row
  arrived, left, or moved under the sort — no per-row partial can express that). This is the point
  of the feature on a shared table: a colleague's write repaints their row and leaves whatever you
  have half-typed in a cell of your own alone, where a full re-render morphs the lot.
  **Which rows changed is worked out server-side, from your own page**, and is deliberately not
  carried on the broadcast — the channel is scoped to a model class rather than to a viewer, so
  record keys on it would tell every listener which records exist and change, including ones their
  query would never return. The event stays a bare "something moved" signal.
  It compares a hash of the record's own attributes, so it shares `pollChangeDetection()`'s blind
  spot: a change that never touches the parent row (a child-table rollup, a computed column) is
  invisible to it, and a table that renders one should say so with a `pollChangeDetection()`
  closure.
- **`Table::performanceMode()` makes moving around a wide editable grid cheap to paint.** Opt-in,
  for a page of 100–500 rows of inputs, where `Tab` to the next cell cost a repaint of the whole
  table: about 1.2 s per step at 500 rows of twenty inputs, under 0.1 s with the mode. The time is
  the browser re-recording the scroll region's one layer, not JavaScript. It changes CSS only:
  each body row gets `will-change: opacity` (its own layer), and nothing inside the table
  transitions. `opacity`, not `transform` — a transformed row is a containing block and changed
  how the collapsed row rules paint under a pinned column. The `<table>` carries
  `data-wire-performance-mode`; without the mode the markup is byte-identical to before.
  **What you trade:** no animations inside the table (hover, focus ring, toggle knob, checkbox
  tick switch instantly; what is teleported out — select lists, dropdowns, the row menu, modals —
  still animates), one layer per row, and every row is a stacking context, so a custom cell view
  must teleport an overlay that hangs over the next row. Combine with `rowPartials()`, which is
  about what a *write* sends back. Project default: `wire-table.defaults.performance_mode`.
- **A partial is morphed by Wire's applier, not by Livewire's morph — so client-side row markup
  has to be put back.** `partials.js` drives `Alpine.morph()` itself and reaches neither
  `morph.updating` nor `morph.updated`, so anything the browser added to a row that the server
  render knows nothing about is destroyed by a partial. wire-sortable's drag handle `<td>` is the
  case that proved it: an inline save in reorder mode replaced a three-cell row with the server's
  two-cell one and left that row undraggable, silently, only for rows somebody had edited. Wire
  dispatches `wire:partials-applied` on `document` after each batch with `detail.elements` — the
  anchors it replaced — and a listener repairs what it owns. Tell consumers to use it if they
  decorate rows from their own JS. It is an **announcement, not a hook**, deliberately:
  `window.Livewire.trigger` is public and firing `morph.updating` from this path would let a guard
  written for a whole-table render `skip()` the very cell the partial exists to update. Only
  `npm run verify:drivers` can see this class of bug; Pest reads markup that never had the handle.
- **A row costs what its cells cost, and little else.** The row body is assembled in PHP from
  markup Blade compiled once per table — the `<tr>` tag, the selection cell, the three sub-row
  expander shapes, the action cell, one skeleton per column — so a page of rows runs no per-row
  view render and emits no per-row conditional markers. That is worth **850-1000 B per row**
  against the same table before it, on top of the per-cell work. Two things follow for anyone
  extending the row: every child of a `<tr>` whose *presence* varies carries a `wire:key`
  (`ctx-`/`sel-`/`exp-`, and `act-{key}-{name}` on each record-scoped action button) because that
  is what pairs them through a morph now — add a conditional child without one and it will pair
  against its neighbour; and a per-row `@@include` re-introduces the O(rows) view renders the
  engine exists to remove, which `TableRenderCountTest` fails on.
- **Opening an action modal does not re-render the table.** Any action with a modal renders
  `wire:island="action-modals"`, and a call targeting an island makes Livewire skip the component
  render and return the island alone — the modal instead of every cell behind it (9.5 KB against
  125 KB on a four-row table; the island is a fixed size, so the gap widens with rows). Two
  consequences worth knowing: an action that **opens** a modal should not also mutate what the
  table shows, because nothing behind the modal re-renders until the next request — do the write on
  submit, which is a normal full render; and a modal opened any other way (a keyboard shortcut, the
  row context menu, `openOn()`, a method call from a test) still renders exactly as before.
- **An inline edit re-renders the table, and the cell survives it.** `TextInputColumn` /
  `ToggleColumn` / `SelectColumn` commit through `updateTableCell`, which renders — everything
  derived from the written value (summaries, rollups, a badge computed from the same column, the
  row's position under the current sort) is stale otherwise. The cell keeps its own Alpine state
  because `wireEditableCell` sets `__livewire_ignore_self` on its root (never `wire:ignore.self` /
  `wire:key` as attributes on a cell: each `wire:` attribute costs Livewire a walk over every row
  above it at start-up — half a second on a 104-row grid; the root is keyed by its `id`). A table
  cell also starts only on the first event inside it (`x-ignore data-cell-deferred`, core
  `editable/deferred.js`): reach one from your own JS through `window.wireEditableCells.state(el)`,
  never `Alpine.$data(el)`, which answers with the enclosing component for a cell not started yet.
  That root is ignored for the morph, which is
  also why the fresh value cannot reach it through that root: Livewire stops updating an ignored
  element's own attributes after the first render. It arrives on a **sync node**, a child element the morph does update and the cell
  watches. Never move `data-server-value` / `data-record-version` back onto the ignored root, and
  never write one without the other — that wakes the observer against a frozen partner and the
  edit vanishes from the screen a second after it reached the database.
  `Table::refreshAfterEdit(false)` opts back out for a table where the render is expensive and
  nothing on screen depends on the edited value.
- **Every skip goes through `WithTable::skipTableRender()`, every view change through
  `markTableViewChanged()`.** Never call `skipRender()` directly. Livewire merges everything queued
  for one component into a single request, so a cell save, a fill or a poll tick can arrive
  together with the user changing the page size, search, a filter, the sort, the page or which
  columns are visible. Skipping there answers with no HTML at all — the new state lands in the
  snapshot while the browser keeps the old rows until the user does something else. Note the
  asymmetry that makes `markTableViewChanged()` more than a flag: property updates (the per-page
  select) always reach the component before any call, but `setPage()` is itself a *call*, and the
  browser queues the cell edit **first** — the pagination click blurs the input on its way — so the
  skip is already granted by then and has to be taken back.
- **Relation display never N+1s.** Dot-notation columns (`TextColumn::make('company.name')`)
  eager-load via `with()` for display — never add a manual per-row query in `displayUsing`.
- **Eager-load closure relations.** A relation dereferenced ONLY inside a closure —
  `->displayUsing(fn ($s, $r) => $r->company->name)`, `->url(fn ($r) => route('x', $r->team))`,
  `->color(fn ($s, $r) => $r->status->tint)` — has no column path, so the planner cannot
  discover it and it lazy-loads once per row (a large N+1). Add the hint
  `->loadRelations('company')` (or `->loadRelations(['company', 'team'])`) on the column,
  or eager-load on the base query (`->query(User::with('company'))`). The hint flattens
  the query count regardless of row count.
- **Summaries and rollups are one SQL query**, not one per column (`SummaryBatch`); grand totals
  compute in SQL. Prefer `->summarize(...)` over counting in PHP.
- **Keep per-row closures cheap — they run for every row.** `displayUsing`, `colorUsing`,
  `iconUsing`, `visibleForRecord`, `rowColor` and `rowClass` closures execute per record. Pick
  the cheapest form: a fixed `->color('success')` or a static `->colors([...])` / `->icons([...])`
  map over a `->colorUsing(fn ...)` when the mapping does not actually depend on runtime state; an
  enum implementing `HasColor`/`HasIcon` resolves with no closure at all. Never open a DB query or
  resolve a container binding inside one of these closures.
- **Do not render Blade per row inside your own code.** A custom `->view(...)` or `displayUsing`
  is already invoked once per cell by the engine — do not nest another `view(...)->render()` or a
  Blade include of a primitive (spinner, icon, divider) inside it. Return a value or a prebuilt
  `Htmlable`; let the cell partial place it. Resolve icons through the `IconManager` (an enum
  `HasIcon`, `->icon('check')`), never a hardcoded `<svg>` — the manager output is what gets reused,
  and hardcoded SVG also breaks theming.
- **Split a heavy screen into a child component.** `WithTable` and `WithActions` on the same
  Livewire component both re-render on every interaction; for a large table with its own action
  workflow, put the table in a dedicated child component so an action elsewhere on the page does
  not re-render the whole grid.
- **Column-static metadata is already resolved once per column** — `Support\ColumnRenderPlan`
  owns it and the table view reads it as `$columnMeta`, keyed by column name and carrying each
  column's compiled `<td>` skeleton. Hidden columns / non-executable actions short-circuit to an
  empty render. You get all of that for free; never re-derive it per cell.

Use `describe-table` on an existing component to see its resolved columns, filters and actions.
