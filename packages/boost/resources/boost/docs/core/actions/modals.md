---
order: 20
summary: "What an action asks before it runs — a sentence, a form, a read-only infolist, content of its own or a wizard — and what happens when one modal opens another."
---

# Action Modals

An action can ask before it runs, and what it asks with is a modal: a sentence
and two buttons, a form to fill in, a read-only infolist to check, or a wizard of
steps. All four are the same surface configured differently — none of them is a
second kind of action, and the callback at the end is the one you already wrote.

## Confirmation Modal

```php
Action::make('delete')
    ->requiresConfirmation()
    ->modalHeading('Delete this record?')
    ->modalDescription('This action cannot be undone.')
    ->modalIcon('trash', 'danger')
    ->modalSubmitActionLabel('Yes, delete')
    ->modalCancelActionLabel('Cancel')
    ->action(fn ($record) => $record->delete());
```

## Slide-Over

```php
Action::make('details')
    ->slideOver()
    ->stickyHeader()
    ->stickyFooter()
    ->modalMaxHeight('60vh');
```

## Modal Appearance

```php
Action::make('edit')
    ->modalWidth('2xl')              // sm, md, lg, xl, 2xl, 3xl, 4xl, 5xl
    ->closeModalOnClickAway()
    ->closeModalOnEscape()
    ->slideOverOnMobile()            // bottom sheet on mobile, modal on desktop (the default)
    ->fullScreenOnMobile();          // full screen on mobile
```

On a phone a dialog is a **bottom sheet by default** — pulled down or flicked to
close — set by `wire-core.modals.mobile` (`'sheet'`, `'full-screen'` or
`'dialog'`). `->dialogOnMobile()` keeps one action's dialog a floating card:

```php
Action::make('rename')
    ->form([TextInput::make('name')->required()])
    ->dialogOnMobile()               // a one-field dialog stays a card on a phone
    ->action(fn ($record, array $data) => $record->update($data));
```

A slide-over becomes a sheet only when it asks with `->slideOverOnMobile()`. The
page behind every modal is scroll-locked, the first focus skips the close
button (a confirmation opens on *Cancel*), and Escape pressed inside an open
select closes the select, not the dialog. The details, and the order the mobile
presentation is resolved in, are in [Modals → On A Phone](../modals.md#on-a-phone).

## Form Modal

When `wire-forms` is installed, actions can display form modals:

```php
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\Toggle;

HeaderAction::make('invite')
    ->label('Invite user')
    ->icon('plus')
    ->color('primary')
    ->modalHeading('Invite user')
    ->modalDescription('Send an invitation with a role and a personal note.')
    ->form([ // [tl! focus:start]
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
    ]); // [tl! focus:end]
```

<!-- preview: table-modal-form -->

On a row action, `fillFormUsing()` seeds the form from the record:

```php
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\Select;

Action::make('edit')
    ->form([
        TextInput::make('name')->required(),
        Select::make('role')->options([
            'admin' => 'Admin',
            'editor' => 'Editor',
        ]),
    ])
    ->fillFormUsing(fn ($record) => $record->only(['name', 'role']))
    ->action(fn ($record, array $data) => $record->update($data));
```

The closure may hand back an enum case straight off a cast attribute (`fn ($record) => ['role' => $record->role]`): the seeded bag collapses every enum to its backing value, because that is what Livewire state carries to the browser and what a `Select` matches its `<option>` values against. The choice still saves back through the cast.

`$data` arrives **dehydrated**, exactly as `Form::save()` would have written it: a cleared `Select` or emptied numeric `TextInput` is `null` rather than `''`, a `DateTimePicker` carries its storage format and timezone, a `FileUpload` a stored path, and any `dehydrateStateUsing()` you declared has been applied. That is why `$record->update($data)` above is safe against an enum or numeric cast. See [what reaches the record](../../forms/save-lifecycle.md#the-same-transforms-in-an-action-modal).

A `HeaderAction` form modal has **no record**, so its `fillFormUsing` closure takes no arguments. Use it to seed initial state — and always seed array-typed fields (`CheckboxList`, `Tags`, multiple `Select`) with an empty array so they bind correctly from the first interaction:

```php
HeaderAction::make('create')
    ->form([
        TextInput::make('name')->required(),
        CheckboxList::make('permissions')->options($permissions)->bulkToggleable(),
    ])
    ->fillFormUsing(fn () => ['name' => '', 'permissions' => []])
    ->action(fn (array $data) => Role::create($data));
```

## Infolist Modal

Use `->infolist()` to open a **read-only** modal that displays the record — the counterpart of `->form()`. The action's record is bound automatically, the modal is not a confirmation, and it shows only a close button (no submit). See [Infolists](../infolists/index.md) for the full entry reference.

```php
use NyonCode\WireCore\Actions\ViewAction;
use NyonCode\WireCore\Infolists\Components\TextEntry;

ViewAction::make()
    ->slideOver()
    ->modalHeading('Customer details')
    ->infolist([ // [tl! focus:start]
        TextEntry::make('name')->weight('bold'),
        TextEntry::make('email')->copyable(),
        TextEntry::make('created_at')->dateTime()->since(),
    ]); // [tl! focus:end]
```

<!-- preview: core-modal-infolist -->

## Content Modal

Use `->modalContent()` when what the modal shows is neither a form nor an
infolist — a timeline, a preview, a report the action looks up. It takes any
`Htmlable` (a rendered `view()` is one), or a Closure that is handed the
action's record (`null` on a header or bulk action) and returns one:

```php
Action::make('history')
    ->slideOver()
    ->modalHeading('History')
    ->modalContent(fn (Order $record) => view('orders.timeline', [
        'events' => $record->events()->latest()->get(),
    ]))
    ->modalCancelActionLabel('Close');
```

Content makes the modal **read-only**, the way an infolist does: it is not a
confirmation, so no *Are you sure…?* sentence and no submit button, only the
close button. The Closure runs on every render of the open modal, server-side,
so the query inside it runs once per Livewire round trip while the modal is
open. Content sits above a form or an infolist when the action has one too; a
form beside it keeps its submit.

A modal given only a heading is still a confirmation — `modalHeading()` opens a
modal, and a modal with nothing in it asks before it runs. That is how
`AuditTrailAction` once opened onto a Confirm button instead of the record's
history.

## Multi-Step Wizard

```php
use NyonCode\WireCore\Actions\ModalStep;

HeaderAction::make('invite')
    ->label('Invite user')
    ->icon('plus')
    ->modalHeading('Invite user')
    ->modalDescription('Send an invitation with a role and a personal note.')
    ->steps([ // [tl! focus:start]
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
    ]); // [tl! focus:end]
```

<!-- preview: table-modal-wizard -->

Each step also takes a description and an icon, drawn in the step indicator:

```php
ModalStep::make('Account')
    ->description('Who is being invited')
    ->icon('user')
    ->schema([...]);
```

A step's `->schema()` accepts a Closure to build its fields from data entered in
earlier steps — `->schema(fn (array $data) => [...])`. The Closure receives the live
form-data bag even for `HeaderAction` (which has no record). See
[Multi-Step Wizard](modals.md#multi-step-wizard) for a worked example.

## Footer Actions

```php
use NyonCode\WireCore\Actions\ModalFooterAction;

Action::make('edit')
    ->label('Edit product')
    ->icon('pencil')
    ->modalHeading('Edit product')
    ->form([
        TextInput::make('name')->label('Name')->default('Aurora desk lamp'),
        TextInput::make('sku')->label('SKU')->default('LMP-2041'),
        Textarea::make('description')->label('Description')->rows(3)->default('Warm, dimmable light for a long evening of reading.'),
    ])
    ->modalFooterActions([ // [tl! focus:start]
        ModalFooterAction::make('save')
            ->label('Save')
            ->color('primary')
            ->submitsForm(),
        ModalFooterAction::make('save-and-close')
            ->label('Save & Close')
            ->action(fn () => $this->saveAndClose()),
    ]); // [tl! focus:end]
```

<!-- preview: core-modal-footer-actions -->

The footer actions sit before the modal's own Cancel and submit buttons (`->position()` moves one after them).

**A footer action is gray unless it says otherwise**, and gray draws the neutral
footer button — white with a gray border, filled or `outlined()` alike — so
"Save & Close" sits quietly beside the coloured "Save". A hue fills the button
in that hue, or with `outlined()` draws its border and text in it. This is the
opposite of the modal's own submit, which turns a gray action into a primary
button; see [Colors](../foundation/colors.md#how-a-colour-becomes-classes).

A footer action speaks the same visibility vocabulary as the action it sits in —
`visible()`, `hidden()`, `disabled()`, `authorize()`, `permission()` and
`authorizeUsing()` — and a closure receives the modal's record (none in a bulk or
header action's modal). The rules are judged when the modal is drawn and again
when a click comes back:

- a footer action the user may not use on that record is **not drawn**, and a
  call naming it is refused;
- a **disabled** one is drawn inert, and a call naming it is refused too;
- a footer action runs only while its parent action is itself still runnable on
  the record — a modal left open while the record changed underneath runs
  nothing it would no longer offer.

```php
Action::make('invoice')
    ->form([...])
    ->modalFooterActions([
        ModalFooterAction::make('send')
            ->label('Save & send')
            ->authorize('send')                                   // [tl! focus:start]
            ->disabled(fn (Order $record) => $record->customer_email === null)
            ->hidden(fn (Order $record) => $record->is_cancelled)  // [tl! focus:end]
            ->action(fn (array $data, Order $record) => $record->sendInvoice($data)),
    ]);
```

## Stacked (Nested) Modals

Opening an action while a modal is already open **stacks** the new modal on top of
the current one instead of replacing it. Every open modal is a **live frame**: the
parent stays a fully reactive form behind the active one (dimmed and click-inert,
but still re-rendering), and closing the top modal returns you to the parent with its
form data intact. There is no special API — any callback that receives the host
`$component` (a footer action, a field action, an infolist action) can open another
action, and it just stacks:

```php
Action::make('editOrder')
    ->modalHeading('Edit order')
    ->form([
        TextInput::make('reference')->required(),
        Select::make('customer_id')->options($customers),
    ])
    ->modalFooterActions([
        // Opens a second modal on top of "Edit order". The parent stays open
        // behind it; closing the child returns here with the form untouched.
        ModalFooterAction::make('newCustomer')
            ->label('New customer')
            ->icon('plus')
            ->action(fn ($component) => $component->mountAction('createCustomer')), // [tl! focus]
    ])
    ->action(fn (array $data) => $this->saveOrder($data));

Action::make('createCustomer')
    ->modalHeading('Create customer')
    ->form([TextInput::make('name')->required()])
    ->action(fn (array $data) => Customer::create($data));
```

In a table, a header action's footer opens another header action with
`openHeaderActionModal()`:

```php
$table->headerActions([
    HeaderAction::make('invite')
        ->label('Invite user')
        ->icon('plus')
        ->modalHeading('Invite user')
        ->form([...])                       // the invite form from Form Modal, above
        ->modalFooterActions([
            ModalFooterAction::make('quickRole')
                ->label('Add a role first')
                ->icon('plus')
                ->color('gray')
                ->action(fn ($component) => $component->openHeaderActionModal('quickRole')), // [tl! focus]
        ]),

    HeaderAction::make('quickRole')
        ->label('Quick role')
        ->modalHeading('New role')
        ->modalDescription('This modal is stacked on top of "Invite user".')
        ->form([
            TextInput::make('role_name')->label('Role name')->required(),
            Textarea::make('role_desc')->label('Description')->rows(3),
        ]),
]);
```

<!-- preview: table-modal-nested -->

A row action opens one the same way — the host is passed as `$component`, and
`openActionModal()` takes the record's key:

```php
Action::make('review')
    ->modalHeading('Review')
    ->modalFooterActions([
        ModalFooterAction::make('flag')
            ->label('Flag for follow-up')
            ->action(fn ($component, $record) => $component->openActionModal((string) $record->getKey(), 'addFlag')), // [tl! focus]
    ]);
```

The nested action can live in the top-level list, or be declared **inline** next
to the action that opens it with `registerActions()` — the resolver finds it by
name either way:

```php
Action::make('editOrder')
    ->registerActions([                                            // [tl! focus]
        Action::make('createCustomer')->form([...])->action(...),  // [tl! focus]
    ])                                                             // [tl! focus]
    ->modalFooterActions([
        ModalFooterAction::make('newCustomer')
            ->action(fn ($component) => $component->mountAction('createCustomer')),
    ]);
```

### Returning data to the parent

Because every level is a live frame in one component, a nested action can write
straight back into an ancestor's form. Every action and footer callback receives
these bindings alongside the usual `$data`/`$record`/`$component`:

- `$set(path, value)` — write your own frame's form data.
- `$setParent(path, value)` — write the **parent** frame's form data.
- `$parentData` — read the parent frame's current form data.
- `$setFrame(depth, path, value)` — write any frame by stack depth (power users).
- `$arguments` — the arbitrary array you passed to `mountAction($name, [...])`.

The stack is capped at `ModalStack::MAX_DEPTH` (8). It is a guard against
pathological re-entrancy — a callback that opens a modal in a loop — rather than
a limit anyone reaches by designing a flow: opening one more than that is refused,
not silently dropped.

This is the canonical "create + select" pattern — a sub-form that fills a field on
the form that opened it:

```php
Action::make('editOrder')
    ->form([
        TextInput::make('reference')->required(),
        Select::make('customer_id')->options(fn () => Customer::pluck('name', 'id')),
    ])
    ->modalFooterActions([
        ModalFooterAction::make('newCustomer')
            ->label('New customer')->icon('plus')
            ->action(fn ($component) => $component->mountAction('createCustomer')),
    ])
    ->action(fn (array $data) => $this->saveOrder($data));

Action::make('createCustomer')
    ->modalHeading('Create customer')
    ->form([TextInput::make('name')->required()])
    // Create the record and hand its id back to the parent's Select, then close.
    ->action(function (array $data, $setParent) {                 // [tl! focus]
        $customer = Customer::create($data);                      // [tl! focus]
        $setParent('customer_id', $customer->id);                 // [tl! focus]
    });                                                           // [tl! focus]
```

The write re-renders the whole stack, so the parent `Select` shows the new value
the moment the child closes.

Behaviour notes:

- **Stack as deep as you need** — each level layers above the previous one with an
  increasing `z-index`; a single scrim covers everything beneath the top modal so a deep
  stack never darkens into black. (A safety cap guards against runaway re-entrancy.)
- **The parent stays live** — only the top modal is interactive, but every parent below
  it keeps re-rendering, so a `$setParent(...)` write shows up behind the active modal
  immediately.
- **Close returns to the parent.** `Escape`, the close button, clicking the backdrop,
  or a footer action that closes the modal all pop just the **top** modal and resume the
  parent. The last close clears the stack.
- **Form data is preserved** per level, so the parent modal is exactly as you left it.
- A footer action that *opens* a nested modal is **not** auto-closed afterwards, so the
  modal it opened stays on top.

### Navigating the stack

Two more callback bindings compose deep flows without stacking another layer:

- `$replace(name, arguments = [])` — swap the **active** modal for another **in place**.
  The current top is popped and the named action mounts at the same depth, so parents
  stay untouched. Use it to move *within* a modal — a "back to step one" button, or
  trading an edit modal for a confirm modal — instead of piling on a new level. A
  replaced row action's record is inherited automatically (pass `record`/`recordKey` in
  `arguments` to override).
- `$cancelParents(?upTo = null)` — close the active modal **and its parents**. With no
  argument it dismisses the whole stack (one "Cancel all"); pass an action name to unwind
  up to and including the nearest ancestor with that name.

```php
Action::make('editOrder')
    ->form([/* … */])
    ->modalFooterActions([
        // Swap this modal for a confirmation, in place — no extra layer.
        ModalFooterAction::make('archive')
            ->label('Archive…')
            ->action(fn ($replace) => $replace('confirmArchive')),        // [tl! focus]
        // Abandon the entire nested flow at once.
        ModalFooterAction::make('discard')
            ->label('Discard all')
            ->action(fn ($cancelParents) => $cancelParents()),            // [tl! focus]
    ])
    ->action(fn (array $data) => $this->saveOrder($data));
```

Both are also public methods (`$this->replaceMountedAction(...)`, `$this->cancelParentActions(...)`)
so you can call them straight from `wire:click` or from `$component`.

## Related

- [Actions](index.md) — the classes these modals belong to
- [Modals](../modals.md) — the modal classes themselves, used without an action
- [Forms](../../forms/overview.md) — the schema a form modal renders
- [Infolists](../infolists/index.md) — what an infolist modal shows
- [Lifecycle And Queues](lifecycle.md) — what runs after the modal is submitted
