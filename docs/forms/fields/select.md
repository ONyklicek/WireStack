---
summary: A dropdown over static or queried options, with server-side search, multi-select and create-on-the-fly.
---

# Select

Dropdown select with static or dynamic options, search, and multi-select.

```php
use NyonCode\WireForms\Components\Select;
```

> **Mobile.** The dropdown/search panel opens as a bottom sheet below the
> configured breakpoint (searchable selects stay a floating panel by default so
> the search box stays usable). Override per field with `->sheetOnMobile()` /
> `->mobileBreakpoint('md')` — see [mobile presentation](../../start/configuration.md#mobile).

## Basic Usage

```php
Select::make('role')
    ->label('Workspace role')
    ->helperText('Controls what this member can access.')
    ->options([
        'admin' => 'Administrator',
        'manager' => 'Manager',
        'editor' => 'Editor',
        'viewer' => 'Viewer',
    ])
```

<!-- preview: field-select -->

## Dynamic Options

```php
Select::make('category_id')
    ->options(fn () => Category::pluck('name', 'id')->toArray())
    ->placeholder('Choose category')
```

## Enum Options

Pass a PHP enum class directly instead of an array — the cases are expanded to a
`value => label` map. The key is the backing value (or the case name for unit enums),
and the label comes from the enum's `getLabel()` when it implements the
`Foundation\Contracts\Enum\HasLabel` contract, falling back to a headline of the case name.

```php
use NyonCode\WireCore\Foundation\Contracts\Enum\HasLabel;

enum Status: string implements HasLabel
{
    case Draft = 'draft';
    case Published = 'published';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
        };
    }
}

Select::make('status')->options(Status::class)
// → ['draft' => 'Draft', 'published' => 'Published']
```

An enum without `HasLabel` still works — the case name is headlined for the label
(`LowPriority` → `Low Priority`). A closure returning an enum class is expanded too.

**Automatic validation.** A `Select` (or [`Radio`](radio.md), [`CheckboxList`](checkbox-list.md))
accepts only a value it offers, without you restating the list — a forged request cannot store a
value the field never showed. See [Validation](#validation) for how each kind of option list is
checked, and how to opt out.

> The same `->options(Enum::class)` shorthand works on [`Radio`](radio.md),
> [`CheckboxList`](checkbox-list.md), table `SelectColumn`, and the table
> [`SelectFilter`](../../table/filters/index.md).

## Clearing a Selection

Picking the empty (placeholder) choice stores **null**, not an empty string —
which matters most against an enum-cast column, where `''` is not a valid backing
value and the cast would throw on save:

```php
Select::make('status')
    ->options(Status::class)      // enum-cast column
    ->placeholder('No status')    // choosing this stores null
```

Multi-selects are unaffected: their empty state is `[]`, which an array cast
stores as it is.

## Searchable

```php
Select::make('user_id')
    ->options(fn () => User::pluck('name', 'id')->toArray())
    ->searchable()
    ->noSearchResultsMessage('No users found')
    ->searchPrompt('Type to search...')
    ->loadingMessage('Loading...')
```

The search reads each option's label, its [description](#descriptions) and the
heading of its [group](#grouped-options), word by word, ignoring case and
accents: `users` keeps the whole Users group, and `users impersonate` the one row
in it. A [remote search](#remote-search) is answered by your callback alone.

## Grouped Options

An entry of `options()` whose value is itself a map is a group: its key is the
heading, its entries the options under it.

```php
Select::make('permissions')
    ->multiple()
    ->searchable()
    ->options([
        'Invoices' => ['invoices.view' => 'View invoices', 'invoices.create' => 'Create invoices'],
        'Users'    => ['users.view' => 'View users', 'users.impersonate' => 'Impersonate'],
    ])
```

The combobox draws each heading above its options, and the keyboard steps over
it. The touch list on a phone draws the same headings, and the browser's own
`<select>` draws an `<optgroup>`. A grouped option is offered and validated
like a flat one; `getOptions()` returns every option in one flat map. A
[`CheckboxList`](checkbox-list.md#grouped-options) reads the same shape.

Put ungrouped options before the groups: one after a group is drawn under that
group's heading.

## Descriptions

```php
Select::make('permissions')
    ->multiple()
    ->options([...])
    ->descriptions([
        'users.impersonate' => 'Sign in as another user.',
    ])
```

`descriptions()` takes a `value => text` map, or a Closure that returns one, and
puts the text under the option's label in the combobox and the touch list. The
browser's own `<select>` has no room for it and shows the labels alone. It is the
same method as on [`Radio`](radio.md#descriptions) and
[`CheckboxList`](checkbox-list.md).

A [remote search](#remote-search) draws neither headings nor descriptions: its
list is whatever the callback answered for the term.

## Remote Search

Instead of filtering a preloaded list in the browser, resolve matches on the
server as the user types:

```php
Select::make('author_id')
    ->getSearchResultsUsing(fn (string $search) =>
        User::where('name', 'like', "%{$search}%")->limit(50)->pluck('name', 'id')->all()
    )
    ->getOptionLabelUsing(fn ($value) => User::find($value)?->name)
```

- `getSearchResultsUsing()` implies `searchable()` and returns a `value => label` map.
- `getOptionLabelUsing()` (single) / `getOptionLabelsUsing()` (multiple) resolve the
  label(s) for the current selection, so the trigger stays readable even when the
  chosen option was never preloaded.
- `preload()` ships the options with the render instead of waiting for the first
  keystroke. With your own search callback that means running it with an empty
  term: the seed is the list while nothing is typed — so the callback can answer
  an empty term with a shortlist (the most used, the most recent) — and a typed
  term lists only the server's matches, never the seed above them. (A
  [`BelongsToSelect`](belongs-to-select.md) searching by itself ships its whole
  scoped list instead.) Read it back with `isPreloaded()`.

The host must expose the search endpoint — any `WithForms` component or a table
action modal does. A [`BelongsToSelect`](belongs-to-select.md) gets relationship-driven
remote search automatically.

The endpoint answers only for a select the user can see and edit, and only for
one that actually searches the server — a hidden, disabled, preloaded or native
one serves no search.

The server never saw the whole list, so on submit it asks the label callback:
a value `getOptionLabelUsing()` (or, for `multiple()`, `getOptionLabelsUsing()`)
resolves to a label is valid, one it answers `null` for is not. Scope that
callback the way you scope the search, and a key from another tenant fails
validation. A remote select with **no** label callback cannot verify anything it
did not list, so it refuses such a value; add the callback, or opt out with
`allowAnyValue()`. A [`BelongsToSelect`](belongs-to-select.md) checks its scoped
relationship query instead and needs neither.

## Create & Edit Options

Let the user create a new option — or edit the selected one — from a modal without
leaving the form:

```php
Select::make('category_id')
    ->options(fn () => Category::pluck('name', 'id')->all())
    ->createOptionForm([
        TextInput::make('name')->required(),
    ])
    ->createOptionUsing(fn (array $data) => Category::create($data)->getKey())
    ->editOptionForm([
        TextInput::make('name')->required(),
    ])
    ->fillEditOptionUsing(fn ($value) => Category::query()->visibleTo(auth()->user())->findOrFail($value)->only('name'))
    ->updateOptionUsing(fn ($value, array $data) => Category::query()->visibleTo(auth()->user())->findOrFail($value)->update($data))
```

Load and write the option through the same scope the options come from (here a
`visibleTo()` scope on the model) rather than a bare `find()`: the selected value
comes back from the browser.

A "+ Create" (and, for a selected value, "Edit") affordance appears in the combobox
panel footer and opens an isolated modal. Validation keeps the modal open with
errors; on success the new value is selected (appended for a multi-select).

- `createOptionUsing()` returns the new option's value — a scalar key, or a model
  whose key is used. That value passes validation on submit even when the option
  list does not hold it: the host remembers, server-side, which values its option
  modal made.
- Editing targets the single selected option, so it is unavailable on `multiple()`.
- Works in standalone `WithForms` components **and** inside table action modals.
- So the newly created value renders a label, pair with `getOptionLabelUsing()`
  or a preloaded option list.
- The created/edited option is merged into the open combobox immediately (the host
  dispatches `select-option-created` / `select-option-updated` browser events) — no
  page refresh needed.
- `createOptionUsing()` receives `$data` limited to what the option form writes —
  the keys its fields declare, without anything hidden, disabled or read-only, and
  with a locked field's `->default()` — so `Category::create($data)` cannot be fed
  a key the form never asked for.
- Neither modal opens for a select the user cannot see or edit: what the modal
  saves ends up as the field's value.
- *Edit* opens, and `updateOptionUsing()` runs, only for a selected value the
  select offers — the same check its validation makes — so a key typed into the
  request reaches neither callback. `updateOptionUsing()` receives `$data` limited
  to what the edit form declares and the user could change.

### A Full Form, Not A Field List

The option schema is an ordinary form schema and the mounted option form is a
first-class form on the host, so the pieces that need the host to find a field by
state path work inside it like anywhere else:

```php
Select::make('category_id')
    ->createOptionForm([
        Wizard::make('category')->schema([                       // [tl! focus:start]
            Step::make('Basics')->schema([
                TextInput::make('name')->required(),
            ]),
            Step::make('Placement')->schema([
                Select::make('parent_id')
                    ->getSearchResultsUsing(fn (string $search) =>
                        Category::where('name', 'like', "%{$search}%")->pluck('name', 'id')->all()
                    ),
            ]),
        ]),                                                      // [tl! focus:end]
    ])
    ->createOptionUsing(fn (array $data) => Category::create($data)->getKey())
```

- A [`Wizard`](../../core/schema/layout/wizard.md) gates each step: "Next" validates only that step's
  fields and stays put on failure, with the errors landing on the option bag
  (`createOptionFormData.*`) where the modal already shows them.
- A nested `Select` reaches the remote-search endpoint, and field actions
  (`suffixAction()`, `hintAction()`, `Button`) resolve and run.
- Opening a *second* option modal from inside an option form is refused, not
  nested: there is one mounted path and one data bag per kind, so honouring it
  would discard the form being filled in.

Add [`navigation(false)`](../../core/schema/layout/wizard.md#handing-the-navigation-elsewhere)
to the wizard and the **modal footer takes over its navigation** — Back and Next
next to Cancel, with the submit button appearing only on the last step, instead of
a second navigation row inside the panel. Name the wizard when both option modals
can be open at once: the footer and the wizard find each other by that name.

### Configuring The Option Modal

Neither option modal is a special case: both are configured through the same
`Modal` object the action modals use, so heading, description, icon, width, close
behaviour, sticky chrome and the two button labels all live in one place.

```php
use NyonCode\WireCore\Modals\Modal;

Select::make('category_id')
    ->options(fn () => Category::pluck('name', 'id')->all())
    ->createOptionForm([TextInput::make('name')->required()])
    ->createOptionUsing(fn (array $data) => Category::create($data)->getKey())
    ->createOptionModal(fn (Modal $modal) => $modal   // [tl! focus:start]
        ->heading('New category')
        ->description('It becomes selectable as soon as you save it.')
        ->icon('outline:folder-plus')
        ->width('2xl')
        ->closeOnClickAway(false)
        ->stickyFooter()
        ->submitLabel('Create category')
        ->cancelLabel('Discard'))                     // [tl! focus:end]
    ->editOptionModal(fn (Modal $modal) => $modal->width('xl'))
```

The callback configures the modal in place; returning a `Modal` replaces it
wholesale. It runs when the schema is defined, not once per render, so text that
depends on state goes through the config's own closure support —
`$modal->heading(fn (Select $field) => …)`, evaluated with the field as context.

`createOptionModalHeading()` / `createOptionModalWidth()` and their `editOption…`
twins remain as shorthands and write into that same object, so the two ways of
setting a heading cannot drift apart. Width takes a `ModalWidth` case or its token
(`sm`…`7xl`, `full`); an unknown token falls back to `md`, and an unconfigured
modal follows `wire-core.modals.default_width` like every other modal.

The modal's `id`, `wire:model` and close action are deliberately **not**
configurable. They key the teleport Livewire morphs by, and both option modals can
be mounted at once — a caller-set `id` would let their contents swap.

## Reactivity

The combobox binds deferred by default. Add `live()` when other fields react to the
selection — `afterStateUpdated()`, a sibling's `visibleWhen()`, or `Form::live()` —
so picking an option syncs to the server on click instead of waiting for the next
roundtrip:

```php
Select::make('type')
    ->options([...])
    ->live()
    ->afterStateUpdated(fn ($state, $set) => $set('label', ucfirst((string) $state)))
```

## Multi-Select

```php
Select::make('tags')
    ->multiple()
    ->maxItems(5)
    ->minItems(1)
    ->options(['laravel' => 'Laravel', 'livewire' => 'Livewire', 'alpine' => 'Alpine.js', 'tailwind' => 'Tailwind CSS'])
```

<!-- preview: field-select-multiple -->

Every picked item is checked against what the select offers: the rule is mounted
on each item (`tags.*`), so a value the select never offered fails validation
rather than being saved. `minItems()` / `maxItems()` are enforced on the server
too — `array`, `min:` and `max:` on the field's own key. See
[Choice Fields Hold To Their Options](../validation.md#choice-fields-hold-to-their-options).

## Relationship

A select over a relationship is a [`BelongsToSelect`](belongs-to-select.md):

```php
use NyonCode\WireForms\Components\BelongsToSelect;

BelongsToSelect::make('author_id')
    ->relationship('author', 'name')
    ->searchable()
```

It loads its options from the relationship and checks every value it saves —
each item, when `multiple()` — against its scoped options query. A plain
`Select` has never read `relationship()`: calling it there raises a deprecation
notice, and it will be removed from `Select` in 3.0.

## Native vs Custom

Every `Select` renders through the custom combobox by default, so searchable and
non-searchable selects share one design — [`searchable()`](#searchable) simply adds
the in-panel search input. Use `native()` to opt into the browser-native
`<select>` element instead.

```php
Select::make('country')
    ->searchable()      // combobox with a search input
    ->native()          // force the browser-native <select> instead
```

### Native on phones only

Some selects are fine as a combobox on a desktop and hard work on a phone — a
long list in a 360px-wide sheet, a multi-select you have to scroll through.
`nativeOnMobile()` keeps the combobox from the field's
[mobile breakpoint](../../start/configuration.md#mobile) up and hands the screen
below it to the browser's `<select>`, which a phone opens as its own wheel or
full-screen list.

```php
Select::make('country')
    ->options(Country::pluck('name', 'code')->toArray())
    ->searchable()
    ->nativeOnMobile()          // phone: native <select>; tablet/desktop: combobox
    ->mobileBreakpoint('md')    // the split follows the sheet breakpoint
```

How it resolves:

- Both controls are in the markup, bound to the same state, and CSS at the
  breakpoint shows one of them. Nothing is decided in the browser, so there is
  no flash and no difference between the first paint and a Livewire update.
- The `<label>` points at the combobox; the native twin gets its own id
  (`{id}-native`) and names itself with `aria-label`. `required()` becomes
  `aria-required` on both halves, because a required element the stylesheet
  hides would stop the form submitting on the other screen size.
- The bottom sheet this combobox would become on a phone is not rendered — the
  native element owns that screen.
- `native()` wins over `nativeOnMobile()`. A select that relies on the combobox
  keeps it on every screen: remote search (`getSearchResultsUsing()` or a
  non-preloaded relationship), and `createOptionForm()` / `editOptionForm()`,
  whose buttons live in the combobox panel. A `multiple()` select goes native
  too — the phone's own checklist.
- An empty single select starts on a blank row, so the element never shows the
  first option while the value is null. On an optional field the row is a real
  choice — how a phone clears the value — labelled by the placeholder or `—`; on
  a required one it is disabled and hidden. Below `sm` the element is 16px,
  because iOS Safari zooms the page into any smaller control the moment it is
  tapped.
- The app-wide default is `wire-core.mobile.native` (`WIRE_MOBILE_NATIVE`).
  An explicit `native(false)` opts a field out of it; `nativeOnMobile(false)`
  does the same without touching `native()`.

Disabled options (`disabledOptions()`) and the option order are the same in
both controls.

### Touch list on phones

`touchOnMobile()` keeps the combobox from the field's mobile breakpoint up and
opens a list made for a thumb below it: a bottom sheet with 48px rows, 16px text
(iOS does not zoom), the search pinned at the top and a grabber to swipe it
away.

```php
BelongsToSelect::make('customer_id')
    ->relationship('customer', 'name')
    ->searchable()
    ->touchOnMobile()           // phone: touch list; desktop: combobox
```

- It is the same combobox, drawn for a phone: remote search,
  `createOptionForm()` / `editOptionForm()`, disabled options and the option
  order all work — everything the browser's `<select>` drops.
- A searchable list takes the full height, so it does not jump as the search
  narrows it; a short list sits at the height of its rows.
- A single pick closes the sheet. A `multiple()` select ticks checkboxes, counts
  them in the header, and closes on **Done**; **Clear all** empties it.
- The search is not focused on open, so no keyboard slides up over a list you
  only meant to scroll.
- `native()` wins over it; it wins over `nativeOnMobile()`. The app-wide default
  is `wire-core.mobile.touch`.

## Boolean Select

```php
Select::make('active')
    ->boolean()                                         // Yes/No options

Select::make('newsletter')
    ->boolean(trueLabel: 'Subscribed', falseLabel: 'Not subscribed')
```

The options are `1` and `0`, and only those pass validation. The signature is the
same on [`Radio`](radio.md#boolean): `boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null)`.

## Disabled Options

Render specific options as non-selectable — and refuse them on submit:

```php
Select::make('status')
    ->options([
        'draft'     => 'Draft',
        'review'    => 'In Review',
        'published' => 'Published',
        'archived'  => 'Archived',
    ])
    ->disabledOptions(['archived'])
```

Dynamic disabled options:

```php
Select::make('tier')
    ->options(Plan::pluck('name', 'id')->toArray())
    ->disabledOptions(fn () => Plan::unavailable()->pluck('id')->toArray())
```

A disabled option fails validation like a value the select never offered — with
one exception: a record that already holds it keeps it. Editing a record whose
plan has since become unavailable does not fail on a field the user never
touched. `disabledOptions()` is the same method on [`Radio`](radio.md) and
[`CheckboxList`](checkbox-list.md).

## Validation

A choice field accepts what it offers and nothing else. How it knows depends on
where the options come from, checked in this order:

1. **Your own value-set rule wins.** An `in:` / `Rule::in()` / `Rule::enum()` in
   `rules()` replaces the implicit one.
2. **`allowAnyValue()`** drops the implicit rule — for a list that is a
   suggestion, not a closed set.
3. **A literal array or an enum class** becomes `Rule::in()` with those keys.
4. **Anything else is asked at validation time**, with the same state a render
   sees: options from a closure are evaluated again (a dependent select's
   `$get()` reads the parent's current value), a remote or create-option select
   asks its label callback and the values its create modal made, and a disabled
   option is refused.
5. **The record's current value always passes**, so keeping a saved value never
   fails on an edit.

An optional field is paired with `nullable`, so clearing it still validates. A
`multiple()` select carries the rule on each item, plus its item count.

```php
Select::make('city_id')
    ->options(fn (callable $get) => City::where('country_id', $get('country_id'))->pluck('name', 'id')->all())
    // a city from another country fails, because the closure runs again on submit

Select::make('keywords')
    ->multiple()
    ->getSearchResultsUsing(fn (string $search) => Keyword::search($search)->pluck('name', 'name')->all())
    ->allowAnyValue()   // free-form: anything typed is fine
```

## Methods

| Method | Type | Description |
|--------|------|-------------|
| `options(array\|string\|Closure)` | array | Static, dynamic, or enum-class options (`value => label`); a nested map is a group |
| `searchable()` | bool | Enable option search |
| `multiple()` | bool | Allow multiple selections |
| `native(bool $native = true)` | bool | Use the browser-native `<select>` instead of the combobox (default: `false`) |
| `touchOnMobile(bool $condition = true)` | bool | Full-height touch list below the mobile breakpoint, the combobox above it (default: `wire-core.mobile.touch`, `false`) |
| `nativeOnMobile(bool $condition = true)` | bool | Browser-native `<select>` below the mobile breakpoint only, the combobox above it (default: `wire-core.mobile.native`, `false`) |
| `maxItems(int\|null)` | int | Maximum selected items (multi-select), enforced on the server |
| `minItems(int\|null)` | int | Minimum selected items (multi-select), enforced on the server |
| `disabledOptions(array\|Closure)` | array | Option keys rendered disabled and refused on submit |
| `descriptions(array\|Closure)` | array | A line of text under each option (`value => text`) |
| `noSearchResultsMessage(string\|null)` | string | Message when search finds nothing |
| `loadingMessage(string\|null)` | string | Message while options are loading |
| `searchPrompt(string\|null)` | string | Prompt shown in the search box |
| `boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null)` | — | Shorthand for Yes/No options (`1` / `0`) |
| `allowAnyValue(bool $condition = true)` | bool | Accept any submitted value, not only an offered one (default: `false`) |
| `relationship(?string, ?string)` | — | Deprecated on a plain `Select` — use [`BelongsToSelect`](belongs-to-select.md) |
| `getSearchResultsUsing(Closure)` | — | Remote search: resolve matches on the server (implies `searchable()`) |
| `getOptionLabelUsing(Closure)` / `getOptionLabelsUsing(Closure)` | — | Resolve label(s) for the current selection |
| `preload(bool $condition = true)` | bool | Ship the options with the render (read back with `isPreloaded()`) |
| `createOptionForm(array\|Closure)` / `createOptionUsing(?Closure)` | — | Create a new option from a modal |
| `editOptionForm(array\|Closure)` / `fillEditOptionUsing(Closure)` / `updateOptionUsing(Closure)` | — | Edit the selected option from a modal |
| `createOptionModal(Closure)` / `editOptionModal(Closure)` | — | Configure the option modal through the canonical `Modal` object |
| `createOptionModalHeading(string)` / `editOptionModalHeading(string)` | string | Modal headings (shorthand) |
| `createOptionModalWidth(string\|ModalWidth\|null)` / `editOptionModalWidth(string\|ModalWidth\|null)` | string | Modal widths (`sm`…`7xl`, `full`; default `md`) (shorthand) |
| `placeholder(string\|Closure)` | string | Empty/blank option label |
| `disabled(bool\|Closure)` | bool | Disable the select |
| `required()` | — | Mark as required |
| `live()` | — | Trigger Livewire update on change |

See [Common Field API](index.md#common-field-api) for label, hint, tooltip, and other shared methods.
