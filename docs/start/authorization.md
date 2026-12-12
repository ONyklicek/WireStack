---
order: 40
summary: Every refusal goes through Laravel's Gate — what a table, a form, an action and a page each ask it, and when.
---

# Authorization

Wire uses Laravel Gate and policies. This keeps authorization compatible with native Laravel policies, Spatie Permission, and packages that register abilities into Gate.

## Shared Component Rules

Columns, filters, actions, fields, and widgets can use the shared authorization methods when the component supports visibility or authorization.

```php
Action::make('approve')
    ->label('Approve')
    ->authorize('approve')
    ->action(fn (Order $record) => $record->approve());

TextColumn::make('internal_note')
    ->label('Internal note')
    ->permission('orders.internal-notes.view');

SelectFilter::make('department_id')
    ->authorizeUsing(fn (User $user) => $user->is_admin);
```

Resolution order:

| Rule | Behavior |
|------|----------|
| No authorization configured | Allowed |
| No authenticated user | Denied |
| `authorizeUsing()` | Custom callback has priority |
| `authorize()` | Checks a Laravel Gate ability |
| `permission()` | Checks a permission string through Gate |

### Per-record authorization

The `authorizeUsing()` callback receives the authenticated user and, where the surface has one, the **row's record** — so authorization can be scoped per record:

```php
Action::make('approve')
    ->authorizeUsing(fn (User $user, $record) => $user->id === $record?->manager_id)
    ->action(fn (Order $record) => $record->approve());
```

The record is present for **row actions**; it is `null` for record-less surfaces (structural column/filter visibility, fields, widgets), so a one-argument closure `fn ($user) => …` stays valid everywhere.

This governs whether the whole column/action **exists** structurally (evaluated once). To hide or redact a **single cell per row** — e.g. show `salary` only on records the user may see — use the column's `visibleForRecord()` instead, which runs at cell render with that row's record:

```php
TextColumn::make('salary')
    ->visibleForRecord(fn ($record) => auth()->user()->can('viewSalary', $record));
```

## Table Policies

Enable policy checks on a table with `authorize()`.

```php
use NyonCode\WireTable\Table;

public function table(Table $table): Table
{
    return $table
        ->model(Order::class)
        ->authorize()
        ->columns([
            // ...
        ]);
}
```

The table then asks the model's policy wherever it acts on a record, on the
server, every time — a hidden button is never the only guard:

| Where | Policy ability | What a refusal does |
|-------|----------------|---------------------|
| An inline edit, its live validation, a fill-handle drag | `update` | The editor is drawn read-only; a forged write is refused and the drag skips the row |
| An action that updates (`EditAction`) | `update` | The button is not drawn for that row; a forged call is refused |
| An action that deletes (`DeleteAction`, `DeleteBulkAction`) | `delete` | The same; a bulk action leaves the refused records out of the run and says how many |
| An action that views (`ViewAction`) | `view` | The same |
| An action that creates | `create` | The header or empty-state button is not drawn; a forged call is refused |
| `RestoreAction`, `ForceDeleteAction` and their bulk twins | `restore`, `forceDelete` | The same |

It fails closed: once `authorize()` is on, a model with no policy, or a policy
that does not declare the ability, refuses. A table that never calls
`authorize()` or an override asks nothing, exactly as before.

The presets know which ability they exercise. An action of your own says so
with `recordAbility()`, and the table answers for it the same way:

```php
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\HeaderAction;

->actions([
    Action::make('archive')
        ->recordAbility('delete')   // asked as the table's delete [tl! focus]
        ->action(fn (Order $record) => $record->update(['archived_at' => now()])),
])
->headerActions([
    HeaderAction::make('new')
        ->recordAbility('create')   // asked as the table's create [tl! focus]
        ->url(route('orders.create')),
])
```

The policy decides what a user may *do* to a listed record, not which records
are listed. `view` hides the view action on a row; it does not remove the row.
Keeping another tenant's rows out of the list is the query's job — a scope, the
[tenancy scope](#multi-tenancy) or `modifyQueryUsing()` — because a rule written
in PHP cannot shorten a paginated query without lying about its count.

## Table Overrides

Use overrides when a table needs rules that are different from the model policy.

```php
return $table
    ->model(Order::class)
    ->authorize()
    ->authorizeCreate(fn () => auth()->user()?->can('create', Order::class) ?? false)
    ->authorizeUpdate(fn (Order $record) => ! $record->is_locked)
    ->authorizeDelete(fn (Order $record) => $record->status === 'draft')
    ->authorizeView(fn (Order $record) => $record->author_id === auth()->id());
```

Each override accepts a boolean or a closure, answers instead of the policy for
its ability, and works without `authorize()` as well — an override on its own
governs that one ability and leaves the other three alone.

## Inline Editing

Editable columns can require a Gate ability for inline editing. It is asked with
the record being written, so a policy method answers per row:

```php
TextInputColumn::make('price')
    ->authorizeInline('update');   // OrderPolicy::update(User $user, Order $order)
```

If the user does not pass the ability check for a row, the column stays visible,
the editor on that row is drawn read-only, and the server refuses the write, its
live validation and a fill-handle drag there — for every editable column type
(text input, select, toggle, checkbox, a plain `->editable()` column). A cell
hidden for a record by `visibleForRecord()` is refused the same way.

## Actions

Actions can be hidden or denied with Gate abilities, permission strings, or custom callbacks.

```php
Action::make('refund')
    ->label('Refund')
    ->authorize('refund')
    ->visible(fn (Order $record) => $record->is_paid)
    ->requiresConfirmation()
    ->action(fn (Order $record) => $record->refund());
```

For simple permission strings:

```php
ExportAction::makeExport()
    ->permission('orders.export');
```

The same rules decide twice: once when the button is drawn, and again when a
click comes back naming the action. An action the user may not run on a record is
not drawn for it, and a request that names it anyway is refused — the browser can
send any name, so a hidden button is never the only guard. That holds on every
surface an action appears on: row, bulk and header actions, a page's header
actions, an infolist entry or section header, a widget, and the footer buttons of
a modal. A `disabled()` action is drawn inert and refused when called. A nested
action — one inside an action group or opened from another action's modal — is
reachable only where its parent is: mounting it by name does not skip the
parent's authorization, visibility or disabled state.

## Forms

Forms can use model policies for create and update.

```php
use NyonCode\WireForms\Forms\Form;

public function form(Form $form): Form
{
    return $form
        ->model($this->user ?? User::class)
        ->authorize()
        ->schema([
            // ...
        ]);
}
```

When `authorize()` is enabled:

| Form state | Policy ability |
|------------|----------------|
| Model class or unsaved model | `create` |
| Existing model instance | `update` |

If denied, the form is read-only and cannot be saved.

For custom form rules:

```php
return $form
    ->model($this->user)
    ->authorizeUsing(fn (User $user) => $user->hasRole('editor'))
    ->schema([
        // ...
    ]);
```

### Fields the user could not edit

A save takes a field's value from the browser only when the user could have
edited it. A **hidden** field — hidden itself, by `visibleWhen()`, or inside a
hidden section — is neither validated nor written. A **disabled** or
**read-only** field keeps the record's value, or its own `default()` when the
record is new. Drawing a field disabled is a promise in the markup; this is where
the server keeps it, so a forged request cannot set a column the form only
displays.

A value your own code sets on a locked field — through `$set`, say — is written
only when the field says so with `->dehydrated()`. That opts the field back in,
browser value included, so reach for it only when the browser changing the value
would be harmless:

```php
TextInput::make('total')
    ->readOnly()
    ->dehydrated();   // written on save, though the user cannot type in it
```

See [Save Lifecycle](../forms/save-lifecycle.md) for the full rule.

## Sortable

Sortable operations should be protected in your Livewire component hooks.

```php
public function beforeRowsReordered(array $orderedIds): void
{
    $this->authorize('reorder', Task::class);
}
```

See [Sortable Row Reordering](../sortable/row-sorting.md) for lifecycle hooks.

## Record Pages

A panel's record pages ask the model's policy on the way in. A route says who may
open *this kind* of page; only the policy says whether they may see or change
*this* record, and the list offering *Edit* only where `update` allows it guards
nothing, because a URL is not a list.

| Page | Policy ability | Asked |
|------|----------------|-------|
| View page | `view` | when the page mounts |
| Edit page | `update` | when the page mounts, and again on every save |
| Create page | `create` | when the page mounts, and again on save |

A refusal is a 403. A model with no policy — or a policy that does not declare
that ability — is guarded by its route alone, as before: a policy written for
*Delete* says nothing about who may open the record.

```php
class InvoicePolicy
{
    public function view(User $user, Invoice $invoice): bool   // [tl! focus:start]
    {
        return $user->team_id === $invoice->team_id;
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $this->view($user, $invoice) && $invoice->paid_at === null;
    }                                                          // [tl! focus:end]

    // No create(): the create page stays guarded by its route alone.
}
```

A nested resource's pages find their parent through the parent resource's own
view (or edit) page — its scope included — and ask the parent's `view` policy, so
`orders/17/lines` refuses exactly when `orders/17` does. The record and parent
keys a page was opened for are locked: a request cannot point the open page at
another record.

A page of your own overrides the two hooks the record pages use —
`authorizeRecordAccess()`, asked once the record is known to exist, and
`authorizeSave()`, asked before the form saves:

```php
class EditInvoice extends EditPage
{
    protected static ?string $resource = InvoiceResource::class;

    protected function authorizeSave(): void
    {
        parent::authorizeSave();                    // the policy's update
        abort_if(Period::current()->isClosed(), 403); // and a rule of your own
    }
}
```

See [Panels: Pages](../panels/pages.md) for the rest of a record page.

## Queued Work

A queued action, export or import runs as the user who started it. The job
carries the user's key and guard, signs them in for its duration without a
session, and signs them out again however it ends — so `authorize()`, a policy,
and a query scope that reads `auth()` answer for that user on the worker exactly
as they did in the request. When the user can no longer be signed in (the
account is gone), the job is refused rather than run as nobody. See
[Running On A Queue](../core/actions/lifecycle.md#running-on-a-queue).

## What The Browser Can Call

Livewire lets the browser call **every public method** a component defines, and
every public method of the traits it uses, and write **every public property**
that is not locked. So everything a page answers to from the browser is checked
on the server, and anything public for another reason is closed:

- **`#[ServerOnly]`** marks a public method PHP may call and the browser may not.
  A wire call to it fails exactly as an unknown method does. The mark holds
  through overrides: a subclass, or a class method replacing a marked trait
  method, stays refused even though PHP attributes are not inherited.
- The table's PHP-side entry points are marked: the `execute*ActionWithData()`
  methods the modals hand their validated data to, `queueTableExport()`,
  `queueTableImport()`, `importTable()`, `buildTableExport()`, the debugging
  helpers (`dumpTableQuery()`, `getTableSql()` …) and the data getters (records
  by key, the selection, the page, sub-rows, summaries). A resource page's
  `recordForKey()` is marked too.
- The `$confirmed` argument of `executeTableAction()`, `executeBulkAction()` and
  `executeHeaderAction()` is ignored: only the modal's own submit starts the
  confirmed pass. PHP code that needs it calls the `*WithData()` methods.
- What the server decided and the browser only carries — which action a modal
  runs, on which record, under which rules — is sealed, and a rewritten copy is
  refused. Keys a page was opened for (a record, a parent, a settings group, a
  page size) are `#[Locked]`.

Your own component follows the same rule. A public method that exists for a job,
a test or another class is a method the browser can call, so mark it:

```php
use Livewire\Component;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireTable\Concerns\WithTable;

class ListInvoices extends Component
{
    use WithTable;

    public function markPaid(int $id): void       // wire:click="markPaid(5)"
    {
        $invoice = Invoice::findOrFail($id);
        $this->authorize('update', $invoice);
        $this->settle($invoice);
    }

    #[ServerOnly]                                  // [tl! focus:start]
    public function settle(Invoice $invoice): void // public for a job and a test
    {
        $invoice->update(['paid_at' => now()]);
    }                                              // [tl! focus:end]
}
```

## Related Docs

| Document | What It Covers |
|----------|----------------|
| [Core Actions](../core/actions/index.md) | Row, bulk, header actions and modal actions |
| [Table Overview](../table/overview.md) | Table setup and table-level API |
| [Forms Overview](../forms/overview.md) | Form setup and save behavior |
| [Audit Log](../core/audit.md) | Recording model changes after authorization succeeds |

## Multi-tenancy

Off by default — most applications have one tenant, and scoping them would be a
`WHERE` clause bought for nothing. Once on it is **strict**.

A multi-tenant application is three pieces, and each has a page of its own:

| Piece | What it does | Where |
| --- | --- | --- |
| The tenant zone | Puts the company in the URL, checks the person against it, enters it, carries it into every link | [Tenancy](../panels/tenancy.md) |
| The data | Scopes every tenant-owned model to the company entered — rows or a database of its own | this section |
| The companies | Registering one, its profile, inviting and managing its members | [Companies](../modules/tenants.md) |

The zone and the data are enough; the companies module is the screens an
application would otherwise write itself.

```php
// config/wire-core.php
'tenancy' => [
    'enabled' => true,
    'column' => 'tenant_id',
    'isolation' => 'column',   // or a class implementing IsolatesTenants
],
```

**The current tenant is whatever was entered** (see
[below](#entering-a-tenant)), and nothing entered means no tenant — with tenancy
on, an empty page. An application with no tenant in the URL — every person in
exactly one company, say — answers the question another way: it binds a
resolver of its own, which replaces the default entirely:

```php
use NyonCode\WireCore\Core\Tenancy\Contracts\TenantResolver;

app()->bind(TenantResolver::class, fn () => new class implements TenantResolver {
    public function resolve(): int|string|null
    {
        return auth()->user()?->tenant_id;
    }
});
```

Then mark the models that belong to a tenant:

```php
use NyonCode\WireCore\Core\Tenancy\Concerns\BelongsToTenant;

class Invoice extends Model
{
    use BelongsToTenant;   // [tl! focus]
}
```

Opt-in per model, because the framework cannot know which of your tables are
tenant-owned, and guessing would be a guess about who may see what. A module's
own tables are its own to mark: the media library's files and folders are
tenant-owned this way ([Media § Tenancy](../modules/media.md#tenancy)).

### Entering a tenant

`CurrentTenant` holds the tenant being worked in, and the default resolver reads
it — so entering a tenant is all it takes for every scoped model to follow. A
tenant zone's middleware does it for a request; a job, a command, a seeder or a
test does it with `runAs()`:

```php
use NyonCode\WireCore\Core\Tenancy\Tenancy;

app(Tenancy::class)->runAs($company, function (Company $company) {
    Invoice::query()->where('due_at', '<', now())->each->remind();   // [tl! focus]
});
```

`runAs()` restores whatever was current before — another tenant, or none — even
when the callback throws, and nested calls unwind in order. The holder is
**scoped**: an Octane request and a queued job each start with no tenant, so one
that forgets to enter sees no rows rather than the previous job's.

**Queued work carries its tenant.** A job dispatched inside a tenant records
the tenant's class and key in its payload, and the worker enters it before
`handle()` — so a notification, an export or an import started in Acme runs in
Acme, on a worker that knows nothing of the request. A job dispatched outside
any tenant runs outside one and, by the fail-safe, sees no rows. A job whose
tenant has been deleted in the meantime **fails** rather than running in none.
A `sync` job runs inside the request, and the request's own tenant is handed
back when it finishes.

`runAs($company, fn () => SendReport::dispatch())` works too. `dispatch()`
returns a `PendingDispatch` that queues when it is destroyed, and returned out
of the callback it would be destroyed after the tenant is left — so `runAs()`
drops it while still inside, the job is queued in the tenant, and the call
returns null.

How tenants are kept apart is `isolation`. `column` — one database, the tenant
column — is the default and needs nothing entered beyond the tenant itself; a
class implementing `IsolatesTenants` (`enter(Model $tenant)`, `leave()`) is how
another strategy plugs in, a database per tenant among them.

### A database per tenant

When a contract asks for tenants kept apart by more than a `WHERE` clause, set
`isolation` to `database`. Each tenant then has a database of its own, and the
connection is the boundary rather than a column:

```php
// config/wire-core.php
'tenancy' => [
    'enabled' => true,
    'isolation' => 'database',                                   // [tl! focus:start]
    'model' => App\Models\Company::class,
    'database' => [
        'connection' => 'tenant',                 // defined in config/database.php
        'name' => 'tenant_{key}',                 // {key}, {slug}; a file path for SQLite
        'admin_connection' => null,               // who runs CREATE DATABASE
        'migrations' => 'database/migrations/tenant',
    ],                                                           // [tl! focus:end]
],
```

Tenant-owned models use `BelongsToTenantDatabase` instead of `BelongsToTenant`
— no column and no scope; they are read through the `tenant` connection, which
entering a tenant points at that tenant's database. Companies, users and who
belongs where stay on the application's own connection.

```bash
php artisan wire:tenants:create acme globex        # create and migrate
php artisan wire:tenants:create --all --no-migrate
php artisan wire:tenants:migrate                   # every tenant
php artisan wire:tenants:migrate --tenant=acme --fresh --seed
```

The database is created through the admin connection's schema builder — a
`CREATE DATABASE` on MySQL and PostgreSQL, an empty file on SQLite — so that
connection's user needs the right to create one. With no tenant entered the
`tenant` connection names no database and **the first query throws**: the same
direction as the column scope's empty result, and louder. Everything else —
`runAs()`, the tenant zone, queued jobs — works the same under either.

### The fail-safe

**Tenancy on with no tenant resolved returns nothing, never everything.**

That is the whole security story in one line. Every ordinary state produces a
null tenant — before login, on a queue worker, in a console command — so a scope
that read null as "no constraint" would hand every row to every one of them. The
scope constrains to `0 = 1` instead.

It is deliberately not `where tenant_id is null` either: a row nobody owns would
then be visible to *everybody*, which is the same leak wearing a different shape.

### What is scoped

A **global scope**, not a plugin hook — and that choice is the point. A hook
covers one read path, and only while a plugin manager happens to be bound. A
global scope covers every query Eloquent builds:

| | Scoped |
| --- | --- |
| `Invoice::query()`, a table listing, a relation | yes |
| `Invoice::find($id)` in your own controller | yes |
| `->update()` and `->delete()` | yes |
| A queued job resolving records by key | yes |
| `Invoice::create()` | attributed to the current tenant |

A create with no tenant resolved **throws** rather than writing a row with a null
tenant — that row would be invisible to every scoped query afterwards, so the
user's work would be gone with nothing said. An explicitly set tenant column is
left alone, for a seeder or a deliberate cross-tenant move.

The column is qualified, because a scoped model is routinely joined and a joined
table commonly has a `tenant_id` of its own.

### Reading across tenants

```php
Invoice::acrossAllTenants()->count();
```

Verbose on purpose, and easy to grep for: an admin report or a console command
has a real need, and a review should be able to find every place that claimed
one.

### A source Eloquent cannot scope

A non-Eloquent `DataSource` — a `CollectionDataSource`, an API-backed source —
builds no Eloquent query, so no global scope reaches it. Wrap it instead:

```php
use NyonCode\WireCore\Core\Tenancy\TenantScopedDataSource;

$source = new TenantScopedDataSource(new CollectionDataSource($rows), app(Tenancy::class));
```

It constrains the **plan**, not the rows that come back, which is what makes it
safe on every method rather than only on the one that returns rows: `count()`
and `paginate()` are answered by the source without ever handing rows over, and
a source that cannot honour the filter refuses out loud
(`UnsupportedQueryAspectException`) instead of returning rows nobody constrained.

`resolveRecord()` takes a key rather than a plan, so there the record is fetched
and then checked — without which a tenant reaches another tenant's row by typing
its id into a URL.

The fail-safe is the one `TenantScope` has: tenancy on with no tenant resolved
answers with **nothing**. Tenancy off delegates untouched, so wrapping a source
costs a single-tenant application nothing.

Pass a column as the third argument where the source names its tenant something
other than the configured column.
