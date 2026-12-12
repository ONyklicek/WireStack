---
order: 50
summary: The current query as CSV, Excel or PDF — the search, the filters, the sort and the visible columns, exactly as shown.
---

# Table Exports

Wire Table can export the current table query as CSV, Excel, or PDF. Exports use the current search, filters, sorting, and visible columns.

## Basic Export Buttons

Add buttons or menu items that call `exportTable()` from the Livewire component using `WithTable`.
A table answers them only when it offers an export: it declares an `ExportAction`
(below), or says `->exportable()` for buttons of your own —
[Who may export](#who-may-export).

```blade
<button type="button" wire:click="exportTable('csv')">
    Export CSV
</button>

<button type="button" wire:click="exportTable('xlsx')">
    Export Excel
</button>

<button type="button" wire:click="exportTable('pdf')">
    Export PDF
</button>
```

Supported format values:

| Value | File type |
|-------|-----------|
| `csv` | CSV |
| `xlsx` | Excel |
| `pdf` | PDF |

## Configure Export Defaults

Use `ExportAction` in `headerActions()` when you want to define export configuration in the table definition.

```php
use NyonCode\WireTable\Export\ExportAction;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Export\TableExport;

public function table(Table $table): Table
{
    return $table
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
        ]);
}
```

The action is also the button. Clicking it opens a modal that asks for one of
its `formats()`, the first one preselected, and downloads the file through
`exportTable()` — so the toolbar button and a hand-wired
`wire:click="exportTable('csv')"` produce the same file and answer to the same
checks. With `requiresConfirmation(false)` the click skips the modal and
downloads the first format straight away, which is what a single-format export
usually wants:

```php
ExportAction::makeExport()
    ->formats([ExportFormat::Csv])
    ->requiresConfirmation(false), // one format, nothing to ask
```

<!-- preview: table-export-defaults -->

The first `ExportAction` on the table provides the default export settings for
every route to a download, your own buttons included. It belongs in a table's
`headerActions()`: clicked on a component with no table — a page header, say —
it throws an `ExportException` rather than doing nothing.

### Who may export

`exportTable()` is a method the browser calls, so it is the browser's argument it
checks, not the button you drew. When the table declares an `ExportAction`, that
action is the gate: the format must be one of its `formats()`, and the action
must be visible, authorized and not disabled for the current user. A format the
action does not offer answers **403**; a value that is no format at all
(`exportTable('json')`) answers **400**.

**A table with no `ExportAction` refuses (403)** unless it says otherwise with
`Table::exportable()`. Every table used to answer `$wire.exportTable('csv')` from
the browser console, whether it showed an export or not. A table with buttons of
its own opts in, every format then allowed — so put the condition in it rather
than on the Blade button, which the browser can skip:

```php
$table->exportable(fn () => auth()->user()->can('export', Order::class));
```

An export run from an action of your own goes through the same gate; declare an
`ExportAction` with the permission instead (`ExportAction::makeExport()->permission('orders.export')`).

### What comes back, and how much

A direct call renders nothing: the answer is a file, never the table again.

**The file streams from a route of its own.** A Livewire method can hand the
browser a file only inside its JSON answer, base64-encoded — 35–52 MB for one
export of a large table, decoded on the main thread. With the `exports` route
group placed, `exportTable()` answers with a redirect to a one-use link (a random
token, valid five minutes, for the user who asked) and the file streams from
there, written as it is read; the table is rebuilt from its class, the state the
export was asked under, and its `mount()` properties, and asked again whether
this user may export. The group is placed for you while
`wire-table.export.route.automatic` is on (prefix `wire-exports`, middleware
`web`); place it yourself with `Route::wire('exports')`, or switch it off and the
file travels inside the answer as before.

**One download writes at most `wire-table.export.max_rows` rows** (10 000;
`null` lifts it). A larger export is queued — the file lands on a disk and a
notification says where, see [Queue a Large Export](#queue-a-large-export) — and
the user is told so; from a host a worker cannot rebuild (its `mount()` takes
parameters) it is refused with the count and the limit. 100 000 rows took 60 s
in a request, and past PHP's time limit the file was cut off mid-row after a
`200`.

## Exported Columns

By default, exports include table columns that are visible to the current user. User-hidden columns are skipped.

To export a custom column set:

```php
TableExport::make()
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('email')->label('Email'),
    ]);
```

Column labels are used as headings when headings are enabled.

A column that hides itself on some rows (`->visibleForRecord()`) exports those
cells **blank** in CSV, Excel and PDF alike, the way the table leaves them empty
on screen. The value is never read for a record the column refuses, so a
per-record redaction holds in the file as well.

## Exported Query

`exportTable()` starts from the current filtered and sorted table query, without pagination.

The rows are read in chunks, and a sorted query is read in two steps: its keys
first, in the table's order, then those keys a chunk at a time. Paging a query
sorted by name with `chunkById()` skips and repeats rows without an error, so
the file keeps the sort the user saw and holds each row once. An unsorted query
is still read by key. `Table::chunk()` and a bulk action over an all-matching
selection read the same way.

To add export-only constraints:

```php
TableExport::make()
    ->fileName('active-users')
    ->modifyQueryUsing(fn ($query) => $query->where('active', true));
```

To export a completely separate query, use `TableExport` directly:

```php
return TableExport::make()
    ->fileName('inactive-users')
    ->query(User::query()->where('active', false))
    ->columns([
        TextColumn::make('name'),
        TextColumn::make('email'),
    ])
    ->download();
```

## Exported Summaries

Columns with [`query`-scoped summaries](summaries.md) append their totals after
the data rows — the same grand totals the footer shows for the full filtered
set, in every format (CSV, Excel, PDF). Cells render as `Label: value` in the
column they belong to; a column with several summaries produces several rows:

```text
Number,Total
ORD-1,100
ORD-2,250
,"Grand total: 350 Kč"
,"Average: 175 Kč"
```

The totals come from one aggregate query for every summarised column — the
batch the footer uses — not one query per summary per column.

`page`/`selection`-scoped summaries describe transient UI state and are never
exported. To export bare data without totals:

```php
TableExport::make()
    ->withSummaries(false);
```

Rollup columns (`->sums()`, `->counts()`, …) export their per-row values and
grand totals too. When exporting a **custom query** with rollup columns, the
query must include the matching `withSum`/`withCount` — the same requirement
the table itself has. Sub-row grand totals and
[group subtotals](grouping.md) are footer-only and not included in exports.

## CSV Options

```php
TableExport::make()
    ->fileName('users')
    ->delimiter(';')
    ->enclosure('"')
    ->withHeadings();
```

To remove the heading row:

```php
TableExport::make()
    ->withHeadings(false);
```

## Excel Export

Excel export uses the `xlsx` format.

```blade
<button type="button" wire:click="exportTable('xlsx')">
    Export Excel
</button>
```

Install OpenSpout when your application needs real XLSX files:

```bash
composer require openspout/openspout
```

If OpenSpout is not installed, Wire falls back to CSV output.

## PDF Export

PDF export uses the `pdf` format.

```php
TableExport::make()
    ->fileName('users')
    ->orientation('landscape')
    ->paperSize('A4')
    ->pdfView('exports.users');
```

Install Laravel DomPDF when your application needs PDF files:

```bash
composer require barryvdh/laravel-dompdf
```

If DomPDF is not installed, Wire falls back to CSV output.

**A PDF has a size limit; CSV and spreadsheets do not.** A PDF's layout needs
every row at once, so unlike the CSV and spreadsheet writers it cannot stream.
The rows are read in chunks of 500 and held as text rather than as models. Past
`wire-table.export.pdf_max_rows` (5000 by default, `WIRE_TABLE_PDF_MAX_ROWS`) the
export throws `ExportException::tooManyRowsForPdf()` and names the setting,
instead of running out of memory halfway through. Raise the limit if you have
the memory, or offer CSV for large sets.

## PDF View Data

When using a custom PDF view, design it as a regular Blade export template. The exporter passes `headings`, `rows`, `columns`, and `summaryRows` (pre-formatted total rows, empty when summaries are disabled) to the view.

```blade
{{-- resources/views/exports/users.blade.php --}}
<table>
    @if (! empty($headings))
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
    @endif

    <tbody>
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $value)
                    <td>{{ $value }}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>

    @if (! empty($summaryRows))
        <tfoot>
            @foreach ($summaryRows as $summaryRow)
                <tr>
                    @foreach ($summaryRow as $value)
                        <td>{{ $value }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tfoot>
    @endif
</table>
```

## Queue a Large Export

A download is a response, and a job has none to return. So a queued export is a
different **delivery**, not the same one moved: it writes the file to a disk and
tells the user where it is.

```php
public function exportInBackground(): void
{
    $this->queueTableExport('csv', 's3', 'exports/orders'); // [tl! focus]
}
```

The user gets "the export is being prepared" immediately, and a second
notification with the file name when the worker finishes — which is why the
[database notification driver](../core/notifications/index.md) exists: by the time a
large export completes there is no request left to flash into.

**The state travels with the job.** Without it the worker would mount a fresh
component and export the whole table, so someone who filtered down to twenty rows
would receive all ten thousand — in a file plausible enough that nobody checks.

```php
$this->queueTableExport(
    format: 'xlsx',
    disk: 's3',              // null uses filesystems.default
    directory: 'exports',    // [tl! focus]
);
```

What the job carries is a **component class and a format**, never a query: a
query is closures and a builder, and neither survives serialization. The host is
rebuilt and asked for its filtered query, so the file reflects the data as it is
when the job runs, not when the button was clicked.

**The job runs as the user who asked for it.** A worker has nobody signed in, so
a query scoped by `auth()` — the user's team, a global scope, a policy in
`authorize()` — would answer for nobody, and an export run as nobody reads
whatever an anonymous visitor's query returns. The job carries the user's key
and guard, signs them in for the run without a session, and signs them out
however it ends, so the worker's next job is not run as them. When the account
is gone by the time the worker gets to it, the export is refused with an
`ExportException` rather than run as nobody.

The worker asks again whether the user may export in this format before it writes
a row, and refuses with a notice if not. The job is tried once, bounded by
`wire-core.actions.queue.timeout`, encrypted in the queue (the state it carries
holds what the user searched for), and `failed()` tells the user. Its notices are
stored for the bell when the configured driver would hand them to a page nobody is
rendering.

`queueTableExport()` is checked in the request, where the user can still be told:

- The format is held to the `ExportAction` the way `exportTable()` holds it
  ([Who may export](#who-may-export)); a refused one queues nothing.
- **A host whose `mount()` takes parameters cannot be queued.** The worker
  rebuilds the class with nothing, so a page scoped by what it was handed — a
  team, a parent record, a relation manager's owner — would be exported over
  another scope, or none. It throws `ExportException` when you queue it. Use
  `exportTable()` there, or queue from a host that needs nothing to mount. A
  scope set some other way (a property the URL fills, a session value read in
  `table()`) is invisible to this check; such a host must not queue either.

**Each run writes into a folder of its own** under `directory`, named with a
ULID. Two exports of one table share a file name, and the second no longer
overwrites the file the first one's notification points at.

Every exporter writes through one method, `writeTo(string $path, ...)`, with
`php://output` treated as the path it is — so a download and a queued file are
the same rows, the same columns, and the same summaries. A custom exporter needs
to implement it:

```php
class JsonExporter implements Exporter
{
    public function writeTo(string $path, Builder $query, array $columns, array $summaryRows = []): void // [tl! focus]
    {
        // ...
    }

    public function extension(): string // [tl! focus]
    {
        return 'json';
    }

    public function export(Builder $query, array $columns, string $fileName, array $summaryRows = []): StreamedResponse
    {
        return response()->streamDownload(
            fn () => $this->writeTo('php://output', $query, $columns, $summaryRows), // [tl! focus]
            $fileName,
        );
    }
}
```

An exporter names its own extension, because the format is not always what gets
written: `ExcelExporter` degrades to CSV when OpenSpout is absent, and a
stored file called `.xlsx` holding CSV is a lie that surfaces much later, when
someone finally opens it. The download path renames for the same reason.

**A path that cannot be written to throws.** `writeTo()` answers a bad path with
a `RuntimeException` naming it, and so does `store()` when the file it just wrote
is not there to read back:

```php
try {
    $path = TableExport::make()->format(ExportFormat::Excel)->store(disk: 's3'); // [tl! focus]
} catch (RuntimeException $e) {
    // "Could not open [/var/exports/orders.xlsx] to write the export to."
    report($e); // [tl! focus]
}
```

A custom exporter should do the same. The alternative is a nought-byte file under
the right name and a notification saying the export is ready — a queued export has
no response for the user to read, so "wrote nothing" and "wrote the file" are
indistinguishable to them unless failure is thrown.

## Adjusting an export you do not own

A table shipped by an installed [module](../panels/modules.md) declares its own
export, and an application narrows it through the
[`export.configuring` hook](../core/plugins/hooks.md) rather than by replacing the
class:

```php
$manager->hook(Hook::ExportConfiguring, function (ExportConfiguringPayload $payload) {
    $payload->query->whereNotNull('approved_at');                                 // [tl! focus]
    $payload->columns = array_filter($payload->columns, fn ($c) => $c->getName() !== 'cost'); // [tl! focus]

    return $payload;
}, for: 'invoices');
```

It runs inside `buildTableExport()`, which both `exportTable()` and
`queueTableExport()` call, so a download and a queued file stay one export rather
than two that happen to agree today. Column visibility has already been applied,
so what a callback receives is what the file would contain — not everything the
table declares.

## Related Docs

| Document | What It Covers |
|----------|----------------|
| [Table Overview](overview.md) | Table setup and state |
| [Columns](columns/index.md) | Column labels, visibility, and formatting |
| [Filters](filters/index.md) | Filtered queries used by export |
| [Summaries](summaries.md) | The totals appended to exports |
| [Authorization](../start/authorization.md) | Restricting export actions by user |
