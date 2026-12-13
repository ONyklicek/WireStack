---
summary: A collection of rows edited inline — added, duplicated, dragged, folded, and saved through a relationship.
---

# Repeater

A repeated group of fields: an order's lines, a contact list, a set of opening
hours. One schema is rendered once per row, and the rows are bound to an array —
or, with `relationship()`, written straight through to a `hasMany` /
`belongsToMany` as child records.

```php
use NyonCode\WireForms\Components\Repeater;
```

## How It Works

**Every row is the same schema, cloned and re-bound.** `getItemSchema($index)`
clones the template components and rewrites each one's state path to
`<path>.<index>.<field>`, so `TextInput::make('email')` in row 2 binds
`contacts.2.email`. Reactivity follows: `afterStateUpdated()`, `$get`/`$set`,
`visibleWhen()` and live validation all resolve against *that row's* state, so
flipping row 2's select never touches row 1.

**Add, remove, duplicate and move are Livewire calls, not client-side state.**
`addRepeaterItem`, `removeRepeaterItem`, `cloneRepeaterItem`, `moveRepeaterItem`
and `reorderRepeaterItems` live in `InteractsWithRepeaters`, one owner for every
host that renders a form — a standalone component and a table action modal alike.
Each is a roundtrip, and the server's re-render is the authority on what the list
now contains.

**Those calls do only what the repeater offers.** Each names its repeater by a
state path the browser sends, so the server resolves that path to a repeater the
user can see — not hidden, not inside a hidden layout — and checks the matching
switch before it changes anything: the repeater must be enabled, and add and
duplicate need `addable()` and room below `maxItems()`, remove needs
`deletable()` (`minItems()` is held by validation on save), a move needs `reorderable()`, a
duplicate `cloneable()`. A Builder adds only a block type it declares. A path that
names no repeater of the form changes nothing at all. Hiding a button is no
longer the only thing keeping a row from being added.

**A hidden or disabled repeater keeps its rows.** On save, a repeater the user
could not see or edit takes nothing from the browser — for a relationship
repeater that means its child rows are left exactly as they are, rather than
synced to whatever came back. A disabled repeater also disables the inputs of
every row. `->dehydrated()` opts a disabled repeater back in, as it does a field;
see [Save Lifecycle](../save-lifecycle.md#fields-the-user-could-not-edit).

**Each row is validated in its own context.** A child's closures — options,
`required()`, `visible()` — see that row's siblings through `$get`, and its rules
are mounted at the row's own path (`contacts.0.email`); see
[Validation](../validation.md#rules-inside-repeater-rows).

**A row writes only what the user could edit in it.** The rule
[Fields The User Could Not Edit](../save-lifecycle.md#fields-the-user-could-not-edit)
states for the form applies to each row, decided by that row's siblings: a child
hidden in the row — a nested repeater too — is not written, whatever the request
sent for it, and neither is one marked `dehydrated(false)`. In a relationship row a disabled or read-only child is not written
either: the child record keeps its column, and a new one gets the field's
`->default()`. In a JSON repeater a disabled child keeps the value the row
carries — the rows are re-indexed on every move, so there is no stored row to
take it from instead.

**A repeater inside a row is a repeater, not a layout.** Its rules are keyed at
its own depth (`contacts.0.phones.1.number`), and its rows are dehydrated
recursively, so an upload in a nested row is stored like one at the top level.

**A new row starts with its fields' defaults.** `addRepeaterItem` seeds the row
with every `->default()` its fields declare — through layouts, an enum default as
its value — and leaves out a field that declares none. Defaults only, not the
blanks a whole form self-seeds with: a relationship row becomes a record, and a
key set to `null` there would override the column's database default.

**Dragging reverts before it asks.** SortableJS leaves the DOM in the dropped
order; the controller puts the node back where it started and calls
`reorderRepeaterItems` instead. A card carries no `wire:key` while a Builder's
block is keyed by index, so the same dropped DOM would converge in one layout and
flip back in the other — letting the server place the row removes the
disagreement. With [`stableItemKey()`](#stable-item-keys) both are keyed by the
row's own key instead, and the server still places the row. The visible result is the same; the mechanism is one source of
truth rather than two.

**Reordering is not persisted unless you say so.** Without
[`orderColumn()`](#persisting-the-order) a drag rearranges the bound array and
nothing else: a `hasMany` comes back in whatever order the database returns, so
the drag survives until the next load and no further.

**Duplication strips the row's key.** A relationship row carries the child's
primary key, and the save handler matches on it — two rows holding the same key
would both `fill()->save()` the same record, the second overwriting the first,
and one of the two would be gone on reload. `cloneable()` therefore removes
[`itemKeyName()`](#duplicating-a-row) (`id` by default) from the copy, so it
saves as a new child. The key name is the repeater's own setting; a name the
request passes along is ignored.

**Then the copy loses what you say it must not share, in a fixed order.** Every
other value is copied, hidden fields included — so an identifier kept in a
`Hidden::make('_id')` would end up on two rows. After the record key is
stripped: (1) each repeater or builder nested in the row copies *its* rows by
its own rules, however deep; (2) the fields in
[`cloneResets()`](#resetting-fields-on-a-copy) start over on their `->default()`,
or `null` without one (`[]` for a nested repeater); (3) the copy gets a new
[stable key](#stable-item-keys) when the repeater has them; (4)
`cloneUsing()` gets the result and returns the state the copy starts with. It
all runs on the server, inside the `cloneRepeaterItem` roundtrip, before the copy
is written into the list — the original is never touched.

**A row is addressed by its position.** Rows are stored as a list, and every
endpoint, error key and state path names a row by its index, which a move, a
removal or a duplicate shifts. That is the stored shape and it does not change.
`stableItemKey()` adds an identity that does not move: a UUID among the row's
own fields, written when the row is added, kept through every move and replaced
on a duplicate. Rows loaded without one get theirs on the first change to the
list. The rendered row is keyed by it (`wire:key`), so its DOM follows the row;
error keys still name the index.

**The expansion policy decides how a row *first* renders.** It is not re-imposed
on every re-render: with `expandLast()`, adding a row opens the new one and
leaves the row you were already looking at alone. Anything else would fold a row
shut underneath someone mid-edit.

**A relationship repeater's own key is never written as a column.**
`isDehydrated()` returns false when `relationship()` is set — the key names a
relation, not a column, and writing it would fatal. The rows are written after
the parent record by `RelationshipSaveHandler`.

**The trap.** For a long time the views shipped `x-sortable` markup against an
Alpine directive nothing in this repository registered: the handle rendered, the
cursor said `grab`, and dragging did nothing at all. Every test reached the
reorder endpoint through `->call(...)`, and the one browser check asserted that a
handle *existed*. Drag behaviour is now covered by
`workbench/scripts/verify-repeater-reorder.mjs`, which performs a real pointer
gesture and asserts the state after the roundtrip.

## Basic Usage

```php
Section::make('Contacts')
    ->description('Nested array state with add, remove, and reorder controls.')
    ->schema([
        Repeater::make('contacts')                                       // [tl! focus:start]
            ->schema([
                Grid::make()->columns(2)->schema([
                    TextInput::make('label')->label('Label')->required(),
                    TextInput::make('value')->label('Value')->required(),
                ]),
            ])
            ->reorderable()
            ->collapsible()
            ->minItems(1)
            ->addButtonLabel('Add contact'),                             // [tl! focus:end]
    ])
```

<!-- preview: forms-repeater -->

## Relationship Mode

`relationship()` binds the rows to related records rather than to a JSON column.
An owned relation (`hasMany`, `morphMany`) creates, updates and deletes its rows;
a `belongsToMany` syncs the pivot, with every field but the related key treated
as pivot data.

```php
Repeater::make('contacts')
    ->relationship('contacts')
    ->schema([
        TextInput::make('name')->required(),
        TextInput::make('email')->email(),
    ])
    ->mutateRelationshipDataBeforeSaveUsing(fn (array $row) => [
        ...$row,
        'source' => 'admin',   // stamped on every row on its way to the database
    ])
```

Filling the form is still yours: pass the rows in as you want them ordered.

## Persisting The Order

`orderColumn()` writes each row's zero-based position into a column on the
related model — or, for a `belongsToMany`, into a pivot column. Reading it back
is the caller's half, and it is the half people forget:

```php
Repeater::make('lines')
    ->relationship('lines')
    ->reorderable()
    ->orderColumn('sort_order')   // written on save
    ->schema([TextInput::make('description')])
```

```php
// …and ordered on the way in, or the rows return in the database's order and
// the column looks broken while being written correctly.
public function lines(): HasMany
{
    return $this->hasMany(Line::class)->orderBy('sort_order');
}
```

## Reordering

`reorderable()` gives every row a drag handle **and** a pair of move buttons. The
buttons are not decoration: a drag handle cannot be operated without a pointer,
so without them `reorderable()` is unusable for anyone working from the keyboard.
They are disabled at the ends of the list.

```php
Repeater::make('contacts')
    ->reorderable()
    ->schema([TextInput::make('name')])
```

## Duplicating A Row

`cloneable()` adds a duplicate button to each row; the copy lands directly below
its original. It answers to the same switches adding does — `addable(false)`, a
disabled repeater or a full `maxItems()` all remove it, so it cannot be a way
past a limit.

```php
Repeater::make('contacts')
    ->relationship('contacts')
    ->cloneable()
    ->itemKeyName('uuid')   // stripped from the copy; default 'id'
    ->schema([TextInput::make('name')])
```

## Resetting Fields On A Copy

A JSON repeater often carries its own identifiers — a `Hidden` id the
application matches rows on, a reference number, a status. Copied as they are,
two rows share them. `cloneResets()` names the fields a copy starts over on:
each gets its own `->default()`, or `null` when it declares none. Keys may be dot
paths. For anything a default cannot express — a fresh identifier, a label that
says it is a copy — `cloneUsing()` gets the copy's state and returns the new one.

```php
use Illuminate\Support\Str;

Repeater::make('lines')
    ->cloneable()
    ->cloneResets(['_id', 'status'])                               // [tl! focus:start]
    ->cloneUsing(fn (array $item, int $index): array => [
        ...$item,
        '_id' => (string) Str::uuid(),                             // a new id instead of null
        'description' => "{$item['description']} (copy)",
    ])                                                             // [tl! focus:end]
    ->schema([
        Hidden::make('_id'),
        TextInput::make('description'),
        Select::make('status')->options(['draft' => 'Draft', 'sent' => 'Sent'])->default('draft'),
    ])
```

`cloneUsing()` runs last and is evaluated like every other closure on the field:
`$item` is the copy's state, `$index` the position it was copied from, and
`$get` / `$set` / `$component` are injected by name. It must return an array.

A repeater nested in a row brings its own rules into the copy: its
`cloneResets()`, `cloneUsing()` and stable key apply to each of its rows in the
copy, whether or not it is `cloneable()` itself. Declare the rule on the
container the field lives in.

## Stable Item Keys

`stableItemKey()` gives each row a UUID under a field name of your choosing
(`_key` by default). The row keeps it when it moves, a duplicate gets a new one,
and the rendered row is keyed by it, so whatever the browser holds for a row —
focus, an open editor, a component's own state — follows the row instead of
staying at its position.

```php
Repeater::make('lines')
    ->stableItemKey('_id')        // the key lives in the row, beside its fields
    ->cloneable()                 // a duplicate gets a new _id
    ->schema([
        Hidden::make('_id'),      // declared: validated and saved with the row
        TextInput::make('description'),
    ])
```

The key is stored only when a field of the row declares it, as `Hidden::make('_id')`
does here. Undeclared, it lives in the form state and validation leaves it out
of the data the save writes, so turning it on does not change what a JSON column
holds. Error keys and state paths still name the row's index
(`lines.2.description`); read the key from the row (`$get('_id')`) when your own
code needs to tell rows apart.

## Which Rows Start Open

`collapsible()` lets a row fold away. Which rows start folded is a policy, and a
boolean cannot spell the two shapes people actually want — so there are four:

```php
Repeater::make('contacts')->collapsible()->expandAll();    // the default
Repeater::make('contacts')->collapsible()->expandFirst();  // only the first open
Repeater::make('contacts')->collapsible()->expandLast();   // only the newest open
Repeater::make('contacts')->collapsed();                   // every row folded
```

`expandFirst()`, `expandLast()` and `collapseAll()` imply `collapsible()` — a
list that folds rows and offers no way to open them is a trap, not a feature. The
last call wins in both directions, so `->expandFirst()->collapsed()` folds
everything. From two rows up, a **Collapse all / Expand all** toggle appears
beside the label.

## Named Rows

Each row is headed by its number. `itemLabel()` puts a name beside it — a static
string, or a closure of the row's state and its index. Pair it with a `live()`
field to have the name follow what is typed.

```php
Repeater::make('contacts')
    ->collapsible()
    ->itemLabel(fn (array $state, int $index) => $state['name'] ?? "Contact #{$index}")
    ->schema([TextInput::make('name')->live()])
```

In the [table layout](#table-layout) the name gets a column of its own, headed
once — and only when `itemLabel()` was configured at all, so a closure that
resolves to nothing for one row does not make the heading come and go. Both
layouts, with every row control switched on and only the last card open:

```php
Section::make('Contacts')
    ->description('Named rows, duplication, keyboard moves, and only the last row open.')
    ->compact()
    ->schema([
        Repeater::make('contacts')
            ->schema([
                Grid::make()->columns(2)->schema([
                    TextInput::make('label')->label('Label')->required(),
                    TextInput::make('value')->label('Value')->required(),
                ]),
            ])
            ->reorderable()
            ->cloneable()
            ->expandLast()
            ->itemLabel(fn (array $state) => $state['label'] ?? null)          // [tl! focus]
            ->addButtonLabel('Add contact'),
    ]),
Section::make('Invoice lines')
    ->description('The same controls in the table layout, where the name gets its own column.')
    ->schema([
        Repeater::make('lines')
            ->table()
            ->reorderable()
            ->cloneable()
            ->itemLabel(fn (array $state) => $state['description'] ?? null)    // [tl! focus]
            ->addButtonLabel('Add line')
            ->schema([
                TextInput::make('description')->label('Description'),
                TextInput::make('quantity')->label('Qty'),
                TextInput::make('amount')->label('Amount'),
            ]),
    ]),
```

<!-- preview: forms-repeater-controls -->

## Limits And Emptiness

```php
Repeater::make('contacts')
    ->minItems(1)                     // the remove button disappears at the floor
    ->maxItems(10)                    // the add button disappears at the ceiling
    ->addButtonLabel('Add contact')
    ->emptyStateHeading('No contacts yet')   // shown in place of the rows when there are none
```

## Table Layout

Short, uniform rows — invoice lines, key/value pairs — read better as a table
than as a card each. `table()` lays the rows out under one header: same state
paths, same add/remove/duplicate/reorder wiring, only the arrangement differs.

```php
Section::make('Invoice lines')
    ->description('Short uniform rows, laid out as a table instead of a card per item.')
    ->schema([
        Repeater::make('lines')
            ->table()                                                    // [tl! focus]
            ->reorderable()
            ->addButtonLabel('Add line')
            ->schema([
                TextInput::make('description')->label('Description'),
                TextInput::make('quantity')->label('Qty'),
                TextInput::make('amount')->label('Amount'),
            ]),
    ])
```

<!-- preview: forms-repeater-table -->

Each schema field becomes a column headed by its own label, and the per-cell
label is hidden so it is not repeated on every row. Per-item collapsing does not
apply to a row, so `collapsible()` is ignored in this layout.

## Extended Example

```php
use Illuminate\Database\Eloquent\Relations\HasMany;
use Livewire\Component;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

class EditInvoice extends Component
{
    use WithForms;

    public Invoice $invoice;

    public array $data = [];

    public function mount(): void
    {
        // Ordered on the way in — orderColumn() writes the position, it does not
        // read it back.
        $this->form->fill([
            'lines' => $this->invoice->lines()->orderBy('sort_order')->get()->toArray(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->model($this->invoice)
            ->statePath('data')
            ->schema([
                Repeater::make('lines')            // [tl! focus:start]
                    ->relationship('lines')
                    ->table()
                    ->reorderable()
                    ->cloneable()
                    ->orderColumn('sort_order')
                    ->itemLabel(fn (array $state) => $state['description'] ?? null)
                    ->minItems(1)
                    ->maxItems(50)
                    ->emptyStateHeading('This invoice has no lines yet')
                    ->schema([
                        TextInput::make('description')->label('Description')->required(),
                        TextInput::make('quantity')->label('Qty')->numeric(),
                        TextInput::make('amount')->label('Amount')->numeric(),
                    ]), // [tl! focus:end]
            ]);
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function render(): string
    {
        return '<form wire:submit="save">{{ $this->form }}<button>Save</button></form>';
    }
}
```

## Repeater API

The repeated-collection surface. Folding vocabulary (`collapsible()`,
`collapsed()`) is shared with `Section` and documented in
[Section](../../core/schema/layout/section.md); the rest of the shared field surface is in
[Form Fields](index.md).

```php
->relationship(?string $name)                          // hasMany / morphMany / belongsToMany — rows saved as child records
->schema(array $components)                            // the schema repeated once per row
->addable(bool $condition = true)                      // default true
->deletable(bool $condition = true)                    // default true
->reorderable(bool $condition = true)                  // drag handle + keyboard move buttons — default false
->cloneable(bool $condition = true)                    // per-row duplicate button — default false
->table(bool $condition = true)                        // rows under one header instead of a card each
->orderColumn(?string $column = 'sort_order')          // writes each row's position on save; null = off (default)
->itemKeyName(string $name)                            // the key stripped from a duplicate — default 'id'
->cloneResets(array $fields)                           // fields a duplicate starts over on: their default, else null
->cloneUsing(?Closure $callback)                       // fn(array $item, int|string $index, ?string $type): array — runs last
->stableItemKey(?string $field = '_key')               // a UUID per row, kept across moves, new on a duplicate; null = off (default)
->itemLabel(string|Closure|null $label)                // string | fn(array $state, int $index): ?string
->addButtonLabel(?string $label)                       // default __('Add item')
->emptyStateHeading(string|Closure|null $heading)      // default __('No items yet')
->minItems(?int $count)
->maxItems(?int $count)
->disabled(bool|Closure $condition = true)             // switches off add, delete, duplicate and reorder
->expandAll()                                          // every row open — the default
->expandFirst()                                        // only the first row open; implies collapsible()
->expandLast()                                         // only the last row open; implies collapsible()
->collapseAll()                                        // every row folded; implies collapsible()
->mutateRelationshipDataBeforeSaveUsing(?Closure $fn)  // fn(array $row): array
->getRelationship(): ?string
->getOrderColumn(): ?string
->getItemKeyName(): string
->getCloneResets(): array
->getCloneUsing(): ?Closure
->getStableItemKey(): ?string
->getItemKey(mixed $item, int|string $index): string   // the row's stable key, else its index
->getItemLabel(array $itemState, int $index): ?string
->hasItemLabel(): bool
->getEmptyStateHeading(): ?string
->getItemExpansion(): ItemExpansion                    // All|None|First|Last
->isItemCollapsedByDefault(int $index, int $count): bool
->isAddable(): bool
->isDeletable(): bool
->isReorderable(): bool
->isCloneable(): bool
->isTable(): bool
->getItemSchema(int $index): array
```

`emptyLabel()` / `getEmptyLabel()` are the older names of `emptyStateHeading()` / `getEmptyStateHeading()`; they still work, raise a deprecation notice and are removed in 3.0.

## When To Use It

Use `Repeater` when one form owns a small to medium collection of related child
records and the user should manage them inline. If the children need independent
filtering, pagination or heavy workflows, give them their own table or screen.

## Related

- [Builder](builder.md) — the same list, where each row picks its own block type
- [Form Fields](index.md) — the shared field API
- [Reactive Fields](../reactive-fields.md) — how `$get`/`$set` scope inside a row
- [Validation](../validation.md) — per-row rules and wildcard paths
- [Forms Overview](../overview.md)
