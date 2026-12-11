---
order: 30
summary: The nine steps between `save()` and a persisted record, and the hook that sits at each one.
---

# Save Lifecycle

The `Form::save()` method executes a strict 9-step pipeline. Each step is clearly defined with hooks for customization.

This page describes what happens when a form is saved.

---

## Pipeline Overview

```
Form::save()
│
├── 1. VALIDATE
│   ├── Collect rules from the fields the user is shown (hidden ones are skipped)
│   ├── Merge form-level rules
│   ├── Run through ValidationPipeline
│   ├── Throw ValidationException on failure ← STOP
│   └── Drop what the user could not edit: hidden, disabled, read-only
│
├── 2. MUTATE
│   ├── mutateDataBeforeSave(Closure $fn)
│   │   Transform validated data before persistence
│   └── Each field's own dehydration, then its dehydrateStateUsing(Closure $fn)
│
├── 3. PLUGIN HOOK: form.saving
│   └── Plugins may inspect or modify $data
│
├── 4. BEFORE SAVE
│   └── beforeSave(Closure $fn)
│       Void hook — side effects, external calls
│
├── 5–7 run in ONE DATABASE TRANSACTION (stored files deleted if it fails)
│
├── 5. PERSIST
│   ├── Drop what is not a column: dehydrated(false), relations, morph pairs
│   ├── Default: Model::create($data) or $model->update($data)
│   └── Custom: using(Closure $fn)
│
├── 6. SAVE RELATIONSHIPS
│   └── RelationshipSaveHandler cascades Repeater data to model relations
│
├── 7. AFTER SAVE
│   └── afterSave(Closure $fn)
│       Void hook — side effects, cache clear, events
│
├── 8. PLUGIN HOOK: form.saved
│   └── Plugins observe the persisted $record
│
└── 9. NOTIFY
    ├── Send success notification via Notifications module
    └── Skip if disableSuccessNotification()
```

---

## Step 1: Validate

Collects rules from all field components and validates the current state.

```php
// Automatic in save()
// Can also be called standalone:
$data = $form->validate();
```

If validation fails, `Illuminate\Validation\ValidationException` is thrown. Steps 2-9 are skipped entirely.

See [Validation](validation.md) for details on field rules, custom messages, and the ValidationPipeline.

---

## Step 2: Mutate Data

Transform the validated data before it reaches the model:

```php
$form->mutateDataBeforeSave(function (array $data): array {
    // Slugify the title
    $data['slug'] = Str::slug($data['title']);

    // Remove temporary fields
    unset($data['agree_to_terms']);

    // Encrypt sensitive data
    $data['ssn'] = encrypt($data['ssn']);

    return $data; // MUST return the array
});
```

The Closure receives the validated data array and **must** return the modified array.

### Multiple Mutations

```php
$form
    ->mutateDataBeforeSave(fn (array $data) => array_merge($data, [
        'updated_by' => auth()->id(),
    ]));
```

---

## The Other Direction: form.filling

This page is the way *out*. The way in has a hook of its own: `Form::fill()`
dispatches [`form.filling`](../core/plugins/hooks.md), so an installed package can
change what a field arrives holding — the counterpart of the `form.saving` step
below.

```php
$manager->hook(Hook::FormFilling, function (FormFillingPayload $payload) {
    $payload->data['currency'] ??= auth()->user()->currency;   // [tl! focus]

    return $payload;
}, for: Invoice::class);
```

It is deliberately **not** dispatched from `getInitialState()`: that answers what a
control needs before anything is bound, and an edit page calls both, so a hook on
each would fire twice per page.

---

## Step 3: Plugin Hook — form.saving

Fires automatically when plugins are registered via `PluginManager`. Plugins may inspect or modify `$data` before persistence. User code does not interact with this step directly.

---

## Step 4: Before Save

A void hook that runs after mutation but before persistence:

```php
$form->beforeSave(function (array $data): void {
    // Validate external service availability
    if (! ExternalApi::isAvailable()) {
        throw new \RuntimeException('External service is down');
    }

    // Dispatch a pre-save event
    event(new UserSaving($data));
});
```

The Closure receives the mutated data but does **not** return it.

If this hook throws an exception, persistence (step 5) is skipped.

---

## Step 5: Persist

### Default Behavior

The persistence logic depends on the model mode:

```php
// Create mode — model is a class string
$form->model(User::class);
// → User::create($data)

// Edit mode — model is an instance
$form->model($user);
// → $user->update($data)
```

### What Reaches The Record

Between the validated data and the write, each field says whether its value is a
column at all, and what that value should be. Two hooks, both on any field:

```php
TextInput::make('password_confirmation')->dehydrated(false);
TextInput::make('password')->dehydrateStateUsing(fn (string $state) => Hash::make($state));
```

- **`dehydrated(false)`** keeps the key out of the write. A field with a rule and
  no column behind it — a password confirmation, a "same as billing" toggle, a
  value that only drives a sibling — would otherwise be set as an attribute and
  fail on the missing column.
- **`dehydrateStateUsing()`** replaces the value on its way out. It receives
  `$state` and the record (`null` in create mode).

Order matters and is fixed: the field type shapes the value first — a
`FileUpload` moves its temporary upload to permanent storage, a `DateTimePicker`
applies its storage format and timezone — and your callback then sees that
result, not the raw value from the browser. Both hooks also apply to fields
inside a `Repeater`, per item.

The condition may be a Closure over live sibling state, resolved at save time:

```php
Toggle::make('has_nickname'),
TextInput::make('nickname')->dehydrated(fn (callable $get) => (bool) $get('has_nickname')),
```

Some fields answer this question for themselves, because their name is not a
column to begin with: a `Repeater` or `Tags` bound with `->relationship()`, and
a `MorphToSelect` (whose value becomes the `{name}_type` / `{name}_id` pair).
They are dropped from the parent write and handled by their own path — nothing
to configure. A `MorphToSelect` pair is checked on the way: a type the field does
not declare, or a record that type's scoped query does not return, fails the
save with a validation error instead of being written.

Everything is dropped **only at the write**. `mutateDataBeforeSave()`, the
`form.saving` hook and `beforeSave()` all still see the full data array, and so
does the relationship cascade in Step 6. The one exception is a field the user
could not edit, below: its browser value never gets that far.

### Fields The User Could Not Edit

Every value a save reads came back from the browser, and the browser can send a
value for any key — a disabled input, a read-only one, a field it was never
shown. Drawing a field disabled or leaving it off the page is a promise made in
the markup; the save is where the server keeps it. Right after validation,
before Step 2, the form sorts its fields by what the user could do with them:

| The field is | Validated | Written |
|--------------|-----------|---------|
| Shown and editable | yes | the browser's value |
| Hidden — `hidden()`, `visible(false)`, a `visibleWhen()` that does not hold, or a hidden layout around it | no | nothing; the record keeps its value |
| Disabled or `readOnly()` — on its own, through a disabled layout, or a disabled form | yes | on update nothing, the record keeps its value; on create the field's own `->default()` |
| Disabled or read-only, with an explicit `->dehydrated()` | yes | the browser's value |

So a forged request can no longer set a column the form only displays — not even
one in the model's `$guarded`, since the save sets attributes one by one.

**The form's fields are the allow-list, not `$fillable`.** What reaches the record
is the validated data, and validation returns only keys a field declares: a key
the browser adds to the state (`data.is_admin`) is never written, whatever the
model leaves fillable. The model's `$fillable` / `$guarded` are therefore not
consulted — a declared field is written even on a model with no `$fillable` at
all. Mass-assignment protection guards a request array handed to `fill()`; a form
never hands the request to the model. What your own server code adds —
`mutateDataBeforeSave()`, a `form.saving` hook — is yours, and is written as
given. A panel `ManagePage` modal follows the same rule. A `BulkEditAction`
writes the same fields a form would, and in addition asks the model: a record
that guards a changed attribute is skipped and counted.

**A value you set on the server needs `->dehydrated()`.** A disabled field that a
sibling fills through `$set` (a computed total, a slug, a looked-up price) is
exactly what this rule drops. Say the value is yours to write:

```php
TextInput::make('total')
    ->disabled()
    ->dehydrated(); // written although disabled — and the browser can change it too
```

That is a deliberate trade: the field is still drawn disabled, but its value
comes from the browser like any other. Validate it the way you would an editable
field — or compute it again in `mutateDataBeforeSave()` and leave the field
undehydrated. A `Repeater` has the same opt-in; without it a disabled repeater's
rows are not taken from the browser.

A few more consequences of the same rule:

- **`Hidden` is the exception.** It is never shown by design, its value is
  filled and written on purpose, and its rules are all that stands between the
  record and what came back. It is validated and written as before.
- **A layout's `disabled()` cascades.** `Section::make('Billing')->disabled()`
  disables every field inside it (a section has no input of its own), and a
  disabled `Repeater` disables the inputs of every row.
- **A hidden or disabled relationship repeater leaves its rows alone.** It used
  to sync to whatever came back, so an empty array deleted every child row. A
  shown, editable repeater the user emptied still deletes them.
- **A new record gets the defaults the form showed.** A locked field's
  `->default()` is read from the schema, not from the state that carried it.

`Form::writableData()` applies the same rule outside `save()`, for an action that
writes a form's data itself. Pass `creating: true` when the data is for a new
record, so a locked field gets its default rather than being left out:

```php
Action::make('create')
    ->form(fn (): Form => $this->orderForm())
    ->action(fn (array $data) => Order::query()->create(
        $this->orderForm()->writableData($data, creating: true),
    ));
```

### The Same Transforms In An Action Modal

A form's state leaves through two doors. `save()` writes it to a record; an
[action](../core/actions/index.md) with a `->form()` hands it to a callback instead:

```php
Action::make('publish')
    ->form([
        Select::make('status')->options(Status::class)->placeholder('None'),
        TextInput::make('price')->numeric(),
        DateTimePicker::make('published_at'),
    ])
    ->action(fn (array $data) => $record->update($data)); // [tl! focus]
```

Both doors apply the same dehydration, so `$data` here holds exactly what a save
would have written: `null` for the cleared select and the emptied number field,
the storage format and timezone for the date, a stored path for an upload, and
your own `dehydrateStateUsing()` applied last. A wizard's steps share one data
bag, and every step is dehydrated — not just the one on screen when it is
submitted.

It happens once, where the data is handed over, and after validation. The live
state the modal is bound to keeps the raw value — a field does not move under an
open modal, and a resubmit dehydrates from the same starting point rather than
from an already-transformed one.

The same holds for the third door, a [halt](../core/actions/lifecycle.md#halt-execution)
that carries a form: confirming it re-executes the action, and the values the
halt collected are dehydrated by that form's own fields on the way in. Keys the
halt carried over from the first attempt are left alone — only what the halt
form declares is its to shape.

### Custom Persistence

Override the default with `using()`:

```php
$form->using(function (array $data): mixed {
    // Create
    $user = User::create($data);
    $user->assignRole($data['role']);
    return $user;
});
```

The `using()` callback replaces the entire default create/update logic. It receives `$data` (the mutated data array). The return value becomes the result of `save()`.

**Relationship repeaters and `using()`.** `$data` contains every field's value, **including relationship `Repeater` arrays** (e.g. a `children` key for `Repeater::make('children')->relationship('children')`). The default persistence path strips those keys before writing the parent; `using()` does not. So:

- Do **not** mass-assign `$data` wholesale — `User::create($data)` would try to write `children` as a column. Assign only the parent's own attributes.
- **Return the persisted `Model`** and the relationship cascade (Step 6) still runs, saving the repeater rows to the relation for you:

```php
$form->using(fn (array $data) => User::create(['name' => $data['name']]));
// → children repeater rows are cascaded onto $user->children()
```

- Return **anything other than a `Model`** (an id, a DTO, a command result) and the cascade is skipped — your callback owns persistence entirely, relations included.

### No Model

If `model(null)` is set and no `using()` callback is provided, `save()` throws an `InvalidArgumentException`.

### One Transaction

Steps 5 to 7 run as one unit. The record, its relationship rows, the fields that
save themselves against it (a relationship-bound `Tags`, for one) and your
`afterSave()` run inside a single database transaction on the record's own
connection — the model's connection, or the default one when there is no model.
A `using()` callback runs inside it too.

If anything throws in there, nothing is committed: no updated parent with its
children unsaved, no new record without the rows that belong to it. The files a
`FileUpload` stored for this save in Step 2 are deleted again as well, since no
record will ever point at them; a file kept from an earlier save is not touched.
A path a `storeFileUsing()` callback chose is that callback's to clean up.

So the work you put in `afterSave()` takes part in the save: throw there and the
record is rolled back with it. Work that must not hold the transaction open — a
mail, an HTTP call — belongs after `save()` returns, or in a queued job, or behind
`DB::afterCommit()`.

### Optimistic Locking

Concurrent edits can silently overwrite each other: two users open the same record, both save, and the second write clobbers the first. Enable a version check with `optimisticLock()`:

```php
$form->model($order)->optimisticLock();          // defaults to the 'updated_at' column
$form->model($order)->optimisticLock('version'); // or any integer/version column
```

When enabled, the lock column's value is captured as the form is filled from the record and carried through the Livewire round trip. On save the **current database value is re-read** — inside the save's transaction, under `lockForUpdate()`, so two saves of the same record cannot both pass the check; if it no longer matches the captured baseline — someone else saved, or deleted, the record in the meantime — the save is aborted with a `NyonCode\WireForms\Forms\Runtime\StaleModelException` and a conflict notification (`wire-forms::messages.stale`), leaving the newer data intact.

- Opt-in and backwards compatible — without `optimisticLock()` nothing changes.
- Runs only in **update** mode (an existing model).
- Set `->model($record)` **before** `->fill()` so the baseline can be captured; if no baseline is present the check fails open (does not block the save).
- **A successful save becomes the new baseline.** The column is read back from the database after the write, so a page that stays on the record — a panel edit page does — compares its next save with what this one wrote, not with the version it was opened with. Before, the second save reported the user's own first save as a conflict.
- **In a Livewire component using `WithForms`, a conflict is a form error, not a server error.** The save has rolled back and sent the notification; the component's `exceptionWithForms()` hook then puts `wire-forms::messages.stale` on the form's state path (`data` on a panel page; the form's name, else `form`, for a form without one) and stops the exception there. The page keeps what the user typed, so it can be copied before reloading. Assert it in a test with `->assertHasErrors(['data'])`.
- Catch `StaleModelException` if you want to handle the conflict yourself (e.g. reload and re-present the form) — a host that catches it never reaches the hook:

```php
use NyonCode\WireForms\Forms\Runtime\StaleModelException;

try {
    $this->form->save();
} catch (StaleModelException $e) {
    // $e->model, $e->lockColumn — reload and let the user retry
}
```

The lock is off unless a form asks for it — on a panel edit page too — so two people
saving one record otherwise write last-wins. Turn it on in the resource's `form()` for
any record people edit at the same time (an invoice, an order, a price list). Without
an exact version column the default `updated_at` is compared to the second, so two
saves inside the same second are not told apart; where that matters, give the model
[`HasLockVersion`](../table/columns/editing.md#exact-versions-with-haslockversion) and
lock on its column — `->optimisticLock('lock_version')`. A relationship repeater's
rows are compared by the full `RecordVersion` stamp, which already includes it.

---

## Step 6: Save Relationships

After the model is persisted, `RelationshipSaveHandler` cascades any Repeater field data to the model's relations. This step only runs when the persist result is an Eloquent `Model` instance — which includes a `Model` returned from a custom `using()` callback (see [Custom Persistence](#custom-persistence)).

User code does not interact with this step directly; it is handled automatically for Repeater fields with `->relationship()` configured.

### When Someone Else Changed The Rows

Two people can have the same record's rows open. Between the moment this form was
filled and the moment it saves, the other person may have deleted a row, added
one, or edited one. The submitted list cannot say which of its gaps are this
user's doing, so the form remembers what it was filled with: when it is filled
from a persisted record (`->model($record)` before `->fill()`), each relationship
repeater's row keys travel in the form state under `_relationshipBaseline`, beside
the lock column. On save, inside the save's transaction, the relation's current
rows are read once under `lockForUpdate()` and the submitted list is compared
with both:

- **A submitted row whose key the relation no longer has is refused.** It was
  deleted after the form opened — or the key was never one of this record's —
  and creating it again would silently undo the delete. The save is aborted with
  `StaleModelException` (its `relation` names the repeater's relation, its
  `lockColumn` the row's key column). A new row has no key and is created as
  before; `cloneable()` strips the key from a copy for exactly this reason. A key
  is an int or a non-blank string; no key is `null` or `''`; a row carrying
  anything else (`false`, an array, `' '`) is refused at validation, so no step of
  the save can read it as new while another reads it as existing.
- **Only rows the form was filled with can be removed.** A row someone else added
  since is not in the baseline, so it is kept. A `BelongsToMany` repeater detaches
  the same way: `sync()` without detaching, then `detach()` of what this user
  dropped.
- **With `optimisticLock()`, an edited row is refused too.** The baseline then also
  holds each row's version (`updated_at`, or `HasLockVersion`'s exact version
  beside it — the same stamp an inline table cell compares), and a row that is
  written or removed by this save must still carry it. Without the lock, a row
  edited elsewhere is overwritten by this form's values, as it always was.

After a successful save the form holds the keys of the rows it created and takes
the baseline again, so an edit page that stays open can save a second time
without creating its new rows twice. A form filled before its model was set has
no baseline; then the submitted list is taken as the whole relation and every
unlisted row is removed, which is the behaviour from before.

```php
$form
    ->model($order)              // before fill(): the baseline needs the record
    ->optimisticLock()           // the order and each of its lines
    ->schema([
        Repeater::make('lines')->relationship('lines')->schema([
            TextInput::make('label')->required(),
        ]),
    ])
    ->fill(['lines' => $order->lines->map->only('id', 'label')->all()]);
```

---

## Step 7: After Save

A void hook that runs after successful persistence:

```php
$form->afterSave(function (mixed $record): void {
    // $record is the created/updated Model (or using() return value)
    Cache::forget("user:{$record->id}");

    // Dispatch event
    event(new UserSaved($record));

    // Send notification
    $record->notify(new WelcomeNotification());
});
```

Receives `$record` — the return value of the persist step (typically the Model instance).

---

## Step 8: Plugin Hook — form.saved

Fires after `afterSave` to let plugins observe the persisted record. User code does not interact with this step directly.

---

## Step 9: Notify

Sends a success notification via the Notifications module:

```php
// Custom message
$form->successMessage('User saved successfully!');

// Disable entirely
$form->disableSuccessNotification();
```

The notification is sent through `NotificationManager` using the active driver (session, Livewire, Flasher, etc.).

This step only fires if:
1. The Notifications module is available (`app()->bound()` check)
2. `disableSuccessNotification()` was NOT called
3. The save completed without exceptions

---

## Complete Example

```php
class EditUser extends Component
{
    use WithForms;

    public User $user;
    public array $data = [];

    public function mount(User $user): void
    {
        $this->user = $user;
        $this->form->fill($user->toArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->model($this->user)
            ->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('email')->email()->required(),
                Select::make('role')
                    ->options(['admin' => 'Admin', 'editor' => 'Editor'])
                    ->required(),
                Toggle::make('active'),
            ])
            ->mutateDataBeforeSave(function (array $data): array { // [tl! focus:start]
                $data['updated_by'] = auth()->id();
                return $data;
            })
            ->beforeSave(function (array $data): void {
                Log::info('Updating user', ['id' => $this->user->id]);
            })
            ->afterSave(function (mixed $record): void {
                Cache::forget("user:{$record->id}");
                event(new UserUpdated($record));
            })
            ->successMessage('User updated.'); // [tl! focus:end]
    }

    public function save(): void
    {
        $this->form->save();
        $this->redirect(route('users.index'));
    }
}
```

---

## Error Handling

| Exception | When | Effect |
|-----------|------|--------|
| `ValidationException` | Step 1 fails | Steps 2-9 skipped, errors shown in UI |
| Any `Throwable` | Steps 2-8 throw | Pipeline aborts, no notification sent; what Steps 5-7 wrote is rolled back and the files stored for this save are deleted |
| `InvalidArgumentException` | No model + no `using()` | Step 5 fails |

The write is already one transaction — see [One Transaction](#one-transaction). A
transaction of your own around `save()` still works: Laravel nests it as a
savepoint, and the outer one decides what is committed.
