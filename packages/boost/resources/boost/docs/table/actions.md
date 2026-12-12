---
order: 40
summary: Record-level, bulk and toolbar commands on a table — what each one is handed, and what it may open.
---

# Table Actions

Use actions for record-level operations, bulk operations, and toolbar commands.

## Action Types

| Type | Use for |
|------|---------|
| Row actions | One record at a time |
| Bulk actions | The currently selected records |
| Header actions | Global table commands |
| Action groups | Compact dropdowns for multiple row actions |

## Row Actions

```php
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\DeleteAction;

->actions([
    Action::make('edit')
        ->label('Edit')
        ->icon('pencil')
        ->url(fn (User $record) => route('users.edit', $record)),

    DeleteAction::make()->action(fn ($record) => $record->delete()),
])
```

Use a row action when the user is working with a single record and the intent is obvious from the row context.

### Execute PHP logic

```php
Action::make('activate')
    ->label('Activate')
    ->color('success')
    ->action(function (User $record) {
        $record->update(['active' => true]);
    })
```

### Open a URL

```php
Action::make('view')
    ->icon('eye')
    ->url(fn (User $record) => route('users.show', $record), openInNewTab: true)
```

### Icon-only actions

```php
Action::make('edit')
    ->icon('pencil')
    ->iconButton()
    ->tooltip('Edit')
```

## Bulk Actions

Bulk actions appear when the table has selectable rows.

```php
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\DeleteBulkAction;

->selectable()
->bulkActions([
    BulkAction::make('activate')
        ->label('Activate')
        ->icon('check')
        ->color('success')
        ->action(fn ($records) => $records->each->update(['is_active' => true])),

    BulkAction::make('export')
        ->label('Export selected')
        ->icon('outline:arrow-down-tray')
        ->color('gray')
        ->action(fn ($records) => $this->exportUsers($records)),

    DeleteBulkAction::make()->action(fn ($records) => $records->each->delete()), // [tl! focus]
])
```

<!-- preview: table-selection -->

Use bulk actions for destructive or repetitive operations that should not be repeated row by row.

### Selecting Beyond the Page

A selection has two shapes, and the second is what makes a bulk action over a
whole filtered set possible at all:

- **keys** — an explicit set of record keys, deliberately unaffected by filters
  and sort. Selecting a page **adds** to it, so paging never discards work.
- **all matching** — everything the *current filter* matches, stored as a mode
  rather than a list. Unticking one row out of 128 000 stores one exclusion, not
  127 999 keys, and no list of the whole result set ever reaches the browser.

The selection bar always shows which of the two is active and offers the way
across:

```text
[3] records selected                                    [Export] [Delete] [×]
3 selected.  Select all 1 284
```

Once the whole filtered set is selected, the same line offers **Only this page**
back.

**A filter or search change drops "all matching" back to an explicit selection.**
"Everything" is defined by the filter that was on screen; narrowing it while the
selection stands would silently redefine what the next bulk action touches.
Sorting and paging leave it alone — neither changes the set.

### Bulk Actions Over Large Selections

An action callback receives a `Collection`, which is a problem when the selection
is a query over six figures of rows. Two things follow.

`Table::bulkMaxRecords()` caps what one action may load (default 1 000). Over the
cap the action refuses and says so, rather than dying halfway through:

```php
$table->bulkMaxRecords(5000)   // raise it
$table->bulkMaxRecords(null)   // lift it entirely — see below
```

For an action that must handle any size, walk the selection instead of receiving
it. `eachSelectedRecord()` chunks through the query and never holds more than one
chunk in memory:

```php
BulkAction::make('archive')
    ->action(fn () => $this->eachSelectedRecord(
        fn (Invoice $invoice) => $invoice->archive(),
        chunk: 500,
    ))
```

`selectedRecordsQuery()` hands you the same selection as a query builder, for a
mass update or an export that streams.

**With the cap lifted, nothing is loaded for a callback that does not ask.** A
bulk action under `bulkMaxRecords(null)` whose callback and hooks do not name
`$records` — the `eachSelectedRecord()` shape above — is handed the selection as
a `LazyCollection` over its keys, listed once when it runs, instead of every
model loaded first for nobody. A callback that names `$records` still gets the
collection. A **queued** bulk action is not held to this cap: it carries keys —
at most `wire-core.actions.queue.max_keys`, 10 000 by default — and its worker
reads them in chunks — see
[Running On A Queue](../core/actions/lifecycle.md#running-on-a-queue).

### Taking A Delete Back — `undoable()`

`->undoable(int $seconds = 10)` on a row or bulk action turns its success notice
into *Deleted 2 records · Undo* for that many seconds.

**How it works.** After the action runs, the table looks at the records it was
given and keeps those the action left **soft-deleted**. A model without
`SoftDeletes`, or one deleted for good, has nothing to restore, so the ordinary
notice goes out instead. The keys never travel to the browser: they sit in the
cache under a random token for the undo window, bound to this table instance and
this user, and the toast's button carries only the token. *Undo* restores each
record — asking the policy's `restore` where the model has one — and refreshes
the table. A token is good for one use.

```php
->columns([
    TextColumn::make('title')->label('Document'),
    TagsColumn::make('tags')->label('Tags'),
])
->bulkActions([
    DeleteBulkAction::make()
        ->undoable() // [tl! focus]
        ->action(fn ($records) => $records->each->delete()),
])
```

<!-- preview: table-undoable-delete -->

### Editing Many Records At Once — `BulkEditAction`

"Move these 40 invoices to Paid", "assign these tickets to Eva": one action that
sets fields to the same value on every selected record.

**How it works.** Each field you list is drawn behind a switch — *Change Status*
— and only the switched-on fields are written. A bulk edit that wrote every field
it showed would blank whatever the user meant to leave alone. A key the form sends
that you did not list is ignored, so is a disabled field, and the values are
validated against each field's rules and — for a select — its option set before
anything is written. A listed field is written only when a form save would write
it: one that is hidden (its own `visible()` / `hidden()` still counts next to the
switch), disabled, read-only or `dehydrated(false)` is not, whatever the request
switched on. The model keeps the last word as well: a record whose `$fillable` /
`$guarded` refuses a changed attribute is skipped and counted, never half-written
in silence. Records are saved one by one through Eloquent, so casts, observers,
the audit trail and `optimisticLock()` see an ordinary save.
Where the model has a policy with an `update` method, a record it refuses is
skipped and counted, never written; with no such policy every selected record is
written. Before that, the table leaves out what it refuses itself: a record
`rowInactive()` locks for editing, and one its `authorize()` / `authorizeUpdate()`
refuses (see [Bulk actions run per record](#bulk-actions-run-per-record)). When
the table asks `update` itself, its answer is the one the write keeps: an
`authorizeUpdate()` that allows a record writes it even where the policy would
not. The success notification says how many changed and how many were left
alone. The selection is the table's capped collection (`bulkMaxRecords()` above).

```php
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireTable\Actions\BulkEditAction;

->bulkActions([
    BulkEditAction::make()->fields([ // [tl! focus:start]
        Select::make('status')->options(['open' => 'Open', 'closed' => 'Closed']),
        TextInput::make('assignee'),
    ]), // [tl! focus:end]
])
```

```php
BulkEditAction::make(string $name = 'bulkEdit')
->fields(array $fields)                    // list<Field> — each drawn behind its own "Change …" switch
->getEditableFields(): array               // the fields as given
->getFormSchema(): array                   // the switches and fields the modal draws, in order
->changesFrom(array $data): array          // the attributes a submitted form asks to change
->applyTo(Collection $records, array $data): array // writes them; ['updated' => int, 'skipped' => int]
```

Every other bulk-action method (`label()`, `icon()`, `visible()`,
`deselectRecordsAfterCompletion()` …) works as on `BulkAction`.

### The Bulk Bar on a Phone

The bulk bar sits above the rows at every width. Below `sm` it can be pinned to
the bottom edge of the screen instead, where the thumb is and where it stays in
reach while a long list scrolls:

```php
->bulkBarAtBottomOnMobile()       // this table
```

```php
// config/wire-table.php — every table
'defaults' => [
    'bulk_bar_at_bottom_on_mobile' => true,
],
```

Pinned, the bar floats over the rows, so with several actions it can cover a
good part of a small screen. It also lands on anything the application keeps at
the bottom edge itself. A layout with its own bottom navigation bar lifts it
clear with one CSS variable:

```css
body:has(.app-bottom-nav) {
    --wire-table-bulk-bar-offset: calc(4.5rem + env(safe-area-inset-bottom));
}
```

`->bulkBarAtBottomOnMobile(false)` keeps one table above the rows when the
config pins the rest.

### Sorting on a Phone

The stacked card layout hides the header row, and with it every sort button. A
sort control therefore renders in the toolbar below the stacking breakpoint,
listing the sortable columns and naming the active one on its trigger. It opens
as a bottom sheet on small screens. Nothing to configure: it appears whenever
`stackedOnMobile()` meets at least one sortable column.

## Header Actions

Header actions live above the table and are not tied to a specific record.

```php
use NyonCode\WireCore\Actions\HeaderAction;

->headerActions([
    HeaderAction::make('invite')
        ->label('Invite user')
        ->icon('plus')
        ->color('primary')
        ->form([/* … see Form Actions below */]),

    HeaderAction::make('timeReport')->label('Time report')->icon('outline:clock')->color('primary')       // [tl! focus:start]
        ->action(fn () => $this->timeReport()),
    HeaderAction::make('pieceReport')->label('Piecework report')->icon('outline:wrench-screwdriver')->color('primary')
        ->action(fn () => $this->pieceworkReport()),
    HeaderAction::make('doctor')->label('Doctor')->icon('outline:heart')->color('danger')
        ->action(fn () => $this->logAbsence('doctor')),
    HeaderAction::make('vacation')->label('Vacation')->icon('outline:sun')->color('success')
        ->action(fn () => $this->logAbsence('vacation')),
    HeaderAction::make('sick')->label('Sick leave')->icon('outline:face-frown')->color('purple')
        ->action(fn () => $this->logAbsence('sick')),                                                    // [tl! focus:end]
])
->collapseHeaderActionsOnMobile()
```

<!-- preview: table-header-actions-many -->

Header and bulk buttons take their base, size and colour from the action itself
(`->size()`), on the same scale as every other button, so a `size('sm')` toolbar
button matches a `size('sm')` button anywhere else. They used to carry a scale of
their own, so an unsized header or bulk button may render slightly larger or
smaller than it did.

## Confirmation Modals

Require confirmation for destructive or high-impact actions.

```php
Action::make('delete')
    ->color('danger')
    ->requiresConfirmation()
    ->modalHeading('Delete user')
    ->modalDescription('This action cannot be undone.')
    ->action(fn (User $record) => $record->delete())
```

## Form Actions

Attach a Wire Form schema to an action when the user must provide input before execution.

```php
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;

Action::make('edit')
    ->form([
        TextInput::make('name')->required(),
        Select::make('role')
            ->options([
                'admin' => 'Admin',
                'editor' => 'Editor',
                'viewer' => 'Viewer',
            ])
            ->required(),
    ])
    ->fillFormUsing(fn (User $record) => [
        'name' => $record->name,
        'role' => $record->role,
    ])
    ->action(function (User $record, array $data) {
        $record->update($data);
    })
```

For the full form API, see [Forms Overview](../forms/overview.md) and [Form Fields](../forms/fields/index.md).

A header action takes a form the same way — here the toolbar's *Invite user*, opened:

```php
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\Toggle;

->headerActions([
    HeaderAction::make('invite')
        ->label('Invite user')
        ->icon('plus')
        ->color('primary')
        ->modalHeading('Invite user')
        ->modalDescription('Send an invitation with a role and a personal note.')
        ->form([                                                     // [tl! focus:start]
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
        ])                                                           // [tl! focus:end]
        ->action(fn (array $data) => $this->invite($data)),
])
```

<!-- preview: table-modal-form -->

### Refusing a stale record — `optimisticLock()`

A modal's window is a long one: it opens, the user reads the record, types, maybe
walks away, and submits some time later. `optimisticLock()` refuses the action if
the record changed in the meantime.

```php
Action::make('approve')
    ->optimisticLock()
    ->form(fn () => [/* … */])
    ->action(fn (Invoice $record, array $data) => $record->approve($data))
```

The baseline is captured when the modal opens and compared on submit, using the
same version convention (`RecordVersion`, the model's `updated_at`) an
[inline cell edit](columns/editing.md#how-inline-saves-work) always uses — one
answer to "has this row moved", not two that can drift. When it refuses, the
modal closes and a warning is raised; leaving the form up would put the user back
in front of values that are no longer there, with no way to tell.

It is **off by default**, because a moved record only invalidates an action that
decided something from what it read. Approving an invoice whose total changed
underneath is a lost update; deleting a record someone else renamed is not.
Turning it on everywhere would buy a new way to fail and nothing else.

## Visibility, State, and Permissions

All action types support conditional visibility and authorization.

```php
Action::make('approve')
    ->visible(fn (User $record) => $record->status === 'pending')
    ->disabled(fn (User $record) => $record->is_locked)
    ->permission('approve-users')
```

Keep the UI honest: hide actions users should not see, disable actions they can see but cannot use yet.

The server keeps the same promise. A call naming a hidden, unauthorized or
disabled action runs nothing, whichever button sent it. A few more things hold
whatever the browser sends:

- **`$confirmed` is ignored.** `executeTableAction()`, `executeBulkAction()` and
  `executeHeaderAction()` still accept a `$confirmed` argument, but a click
  cannot use it to skip the action's `before()` hooks — where a halt, and often
  a guard, lives. Only submitting a halt's own modal starts the confirmed pass.
  PHP that must run it directly calls the `*WithData()` method with
  `confirmed: true`.
- **The modal's decisions are sealed.** Which action a modal frame runs, on which
  record, with which halt rules and optimistic-lock baseline is server state the
  browser cannot rewrite; it may write only the form fields and the visibility
  flags the modal binds.
- **PHP-only methods are not wire calls.** `executeTableActionWithData()` and the
  other `*WithData()` entry points, `queueTableExport()`, `queueTableImport()`,
  `importTable()`, the debugging helpers and the data getters (records by key,
  the selection, the page, sub-rows, summaries) are marked `#[ServerOnly]`: your
  PHP calls them, the browser gets an unknown method. Wire them to a method of
  your own instead of `wire:click`. See
  [What the browser can call](../start/authorization.md#what-the-browser-can-call).

### Bulk actions run per record

A bulk action acts on records, so its authorization is asked of each one. The
button is drawn without asking about any single record; when it runs, every
selected record is asked in turn and the ones refused are left out:

- the action's own `authorize()`, `permission()` and `authorizeUsing()`, with the
  record — so `->authorize('delete')` asks the policy's `delete` for each record
  instead of refusing everybody, as it did when it was asked about none. An
  `authorizeUsing()` callback that takes only the user, `fn (User $user)`, is
  asked before any record as well, so it still hides the button from a user it
  refuses;
- the table's rule for the ability the action exercises — `delete` for
  `DeleteBulkAction`, `update` for `BulkEditAction` — when the table asks one
  ([Authorization](../start/authorization.md#table-policies));
- the inactive-row locks — a row that may not be ticked, and for an action that
  updates, a row locked for editing ([Inactive Records](inactive-records.md)).

The callback receives only the records allowed. The user is told how many were
left out, and a run with none left is refused with a message instead of running
on nothing. A queued bulk action carries the keys of the allowed records only.

```php
BulkAction::make('purge')
    ->authorize('delete')   // the policy's delete, per selected record
    ->action(fn (Collection $records) => $records->each->delete());
```

## Action Groups

Use action groups when you have too many row actions for a single row.

```php
use NyonCode\WireCore\Actions\ActionGroup;

->actions([
    ActionGroup::make([                                               // [tl! focus]
        Action::make('view')->label('View')->icon('outline:eye')
            ->url(fn (User $record) => route('users.show', $record)),
        Action::make('edit')->label('Edit')->icon('pencil')->color('primary')
            ->url(fn (User $record) => route('users.edit', $record)),
        Action::make('duplicate')->label('Duplicate')->icon('outline:document-duplicate')
            ->action(fn (User $record) => $record->replicate()->save()),
        DeleteAction::make()->action(fn ($record) => $record->delete()),
    ]),
])
```

<!-- preview: table-actions-group -->

## Keeping the Column in View

A table wide enough to scroll sideways takes its actions column off screen first,
because that column is at the end of the row. `stickyActions()` pins it to the
table's edge, so the buttons stay reachable however far across the reader has
scrolled:

```php
use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\DeleteAction;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

class ListInvoices extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(Invoice::class)
            ->columns([
                TextColumn::make('number')->sortable(),
                TextColumn::make('customer.name')->label('Customer'),
                TextColumn::make('issued_at')->date(),
                TextColumn::make('due_at')->date(),
                TextColumn::make('total')->money('CZK'),
            ])
            ->actions([
                Action::make('edit')->icon('pencil')->url(fn (Invoice $record) => route('invoices.edit', $record)),
                DeleteAction::make()->action(fn ($record) => $record->delete()),
            ])
            ->striped()
            ->stickyActions(); // [tl! focus]
    }
}
```

The pinned column follows `actionsPosition()` rather than taking an edge of its
own, and it carries the row's stripe, hover tint and selection with it — the
mechanism behind that, and the one case it does not cover, are in
[Table Overview](overview.md#actions).

## Related Docs

- [Table Overview](overview.md)
- [Columns](columns/index.md)
- [Filters](filters/index.md)
- [Notifications](notifications.md)
