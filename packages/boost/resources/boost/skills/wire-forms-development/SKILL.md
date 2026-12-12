---
name: wire-forms-development
description: Build and modify wire-forms forms — fields, validation, layout components, options and the save lifecycle.
---

# wire-forms Development

## When to use this skill

Use when creating or changing a Livewire form built with wire-forms (a component using `WithForms` and a
`form(Form $form): Form` method).

## Workflow

1. Run `list-component-types` with category `fields` to see available inputs, then `describe-component-api`
   for a field's fluent methods (validation, options, reactivity).
2. Inspect an existing form with `describe-form` to match conventions.
3. Build the schema fluently under a `statePath`.
4. Only when no shipped field (or `ViewField`) fits, generate one: `php artisan make:wire-field MoneyInput`
   writes `app/Forms/Components/MoneyInput.php` (`getStateType()` + `viewName()`, no suffix) and
   `resources/views/forms/components/money-input.blade.php` inside the `wire-forms::partials.field-wrapper-*`
   partials. Then run `validate-wire-component`.

## Patterns

```php
public function form(Form $form): Form
{
    return $form->statePath('data')->schema([
        Section::make('Profile')->schema([
            Grid::make()->columns(2)->schema([
                TextInput::make('first_name')->required(),
                TextInput::make('last_name')->required(),
            ]),
            Select::make('role')->options(Role::class)->searchable(),
            Repeater::make('contacts')->schema([
                TextInput::make('label'),
                TextInput::make('value'),
            ]),
        ]),
    ]);
}
```

## Reactive patterns

Field closures (`visible`, `hidden`, `disabled`, `afterStateUpdated`) receive live state accessors:
`$get('sibling')` reads another field, `$get()` reads this field's own live value, `$set('field', $v)`
writes another field (StateContainer-safe in action modals), and `$state` is this field's snapshot value.

Conditional field + reactive auto-fill:

```php
Select::make('type')->options(['business' => 'Business', 'person' => 'Person'])->live(),

TextInput::make('vat_id')
    // Only shown — and only validated — when type is "business".
    ->visible(fn ($get) => $get('type') === 'business')
    ->required(),

TextInput::make('discount')
    // afterStateUpdated auto-enables live(); $old is the previous value.
    ->afterStateUpdated(fn ($state, $set) => $set('discount_label', "{$state}%")),
```

Fluent conditioning shortcuts replace the Closure for the common "equals value" case (array = "is one of"):

```php
TextInput::make('vat_id')
    ->visibleWhen('type', 'business')       // also hiddenWhen / disabledWhen (shared with columns/filters/actions)
    ->requiredIf('type', 'business')        // also requiredUnless / requiredWith
    ->validateLive();                       // validate this field on change (or ->validateOnBlur())
```

`validateLive()` / `validateOnBlur()` validate just that field during the reactive roundtrip and
refresh only its error bag; `requiredIf()` is honoured live. Cross-field string rules
(`required_if:other,value`) validate on submit — prefer `requiredIf()` for the reactive version.

Every field self-seeds from its `->default()` or a type-correct blank (`[]` for array fields like
`CheckboxList`/`Tags`, `false` for `Toggle`, else `null`), so array inputs never start collapsed and
you don't hand-list a field just to give it a value. Layer record/context prefill on top with
`fillFormUsing()` (callback gets the record, `null` for header actions); its values — and a record's
stored value, even an intentional `null` — win over `->default()`, which only fills omitted keys:

```php
EditAction::make()
    ->form([TextInput::make('name'), Select::make('role')->options(Role::class)->default('member')])
    ->fillFormUsing(fn ($record) => ['name' => $record->name, 'role' => $record->role->value]);
```

## Standalone actions outside a table

To run modal/slide-over/wizard/confirmation actions with forms in a plain Livewire component (no
table), use the `WithActions` trait instead of hand-rolling modal state:

```php
use NyonCode\WireForms\Concerns\WithActions;

class EditPanel extends Component
{
    use WithActions;

    protected function actions(): array
    {
        return [
            Action::make('editOffer')->slideOver()
                ->form([TextInput::make('name')->required()])
                ->action(fn (array $data) => $this->offer->update($data)),
        ];
    }
}
```

```blade
<x-wire-actions::button :action="$this->offerAction()" />  {{-- auto wire:click=mountAction --}}
<x-wire-actions::modal-host :component="$this" />           {{-- render once --}}
```

Livewire methods: `mountAction($name, ['record' => $model])`, `callMountedAction()`,
`unmountAction()`, `nextActionModalStep()`/`prevActionModalStep()`, `callModalFooterAction($name)`.
The modal form binds to the public `actionModalFormData` property; `fillFormUsing`, field actions and
`createOptionForm` behave exactly as in a table modal. Same engine as `WithTable`.

## Rules

- A field's `make($name)` argument is the key under the form `statePath`.
- A repeater's empty text is `->emptyStateHeading()` (the older `emptyLabel()` is deprecated until 3.0).
- Put validation on the field (`->required()`, `->rules([...])`); `->rules()` also accepts a Closure for state-dependent rules.
- `maxLength()`/`minLength()` and, on number inputs, `minValue()`/`maxValue()` are enforced on the server as well as in the browser; don't duplicate them in `->rules()` (a declared bound wins anyway).
- Prefer conditioning shortcuts over hand-written closures: `requiredIf`/`requiredUnless`/`requiredWith`, `visibleWhen`/`hiddenWhen`/`disabledWhen`.
- Opt into live validation per field with `->validateLive()` / `->validateOnBlur()`.
- Use an enum class with `->options(Enum::class)` rather than re-listing values.
- `Radio` renders as a list by default, or `->cards()` / `->segmented()` / `->buttons()`. All take `->icons([...])` / `->colors([...])` per option (auto-derived from a `HasIcon`/`HasColor` enum via `->options(Enum::class)`), a group `->color(...)`, and — for `segmented`/`buttons` — `->sm()`/`->md()`/`->lg()`.
- Reactivity is opt-in via `->live()`; `afterStateUpdated()` enables it for you.
- `->nativeSubmit()` is for a form whose endpoint is not yours (a sign-in screen posting to Fortify): fields bind by `name`/`old()` rather than `wire:model`, and you keep the form element, its action and its submit button in the view. Only fields implementing `Contracts\SupportsNativeSubmit` are allowed (`TextInput`, `Checkbox`, `Hidden` for a value nobody typed such as a reset token, `OtpInput` for a code) — anything else throws at render rather than silently posting an empty value, including a field a `form.configuring` hook added. Do not reach for it inside a Livewire component that can submit normally.
- Read/write sibling state inside closures with `$get`/`$set`; do not reach for `Livewire::current()`.
- The save takes nothing from the browser for a field the user could not edit. Hidden fields (and every field in a hidden layout) are neither validated nor written; disabled and `readOnly()` fields keep the record's value, or their `->default()` on create. A layout's `disabled()` cascades into its fields.
- A value set on the server (`$set`, a field action) into a disabled or read-only field is dropped unless that field calls `->dehydrated()` — which also lets the browser change it, so validate it or recompute it in `mutateDataBeforeSave()`.
- When you write form data yourself (an action's `->action(fn (array $data) => …)` creating a record), pass it through `$form->writableData($data, creating: true)` (omit `creating` for an update) instead of `Model::create($data)`.
- `save()` already runs persist → relationship rows → `afterSave()` in one DB transaction and deletes files it stored when that fails; don't wrap it in `DB::transaction()`, and keep mail/HTTP out of `afterSave()`.
- Choice fields reject (validation error) values they never offered, per item for multiple selects and checkbox lists — closure options included (evaluated again on submit) and `disabledOptions()` too, unless the record already holds the value. A `Select` with `getSearchResultsUsing()` or a create-option form verifies a value through `getOptionLabelUsing()` / `getOptionLabelsUsing()` — always add one; `BelongsToSelect` checks each value against its `modifyOptionsQueryUsing()` scope. `->allowAnyValue()` is the opt-out.
- For a relationship use `BelongsToSelect::make()->relationship()`, never `Select::make()->relationship()` (ignored, deprecated). Read `isPreloaded()`, not the deprecated `isPreload()`.
- `Tags::make('tags')->relationship('tags', 'name')` loads and syncs a many-to-many, creating new tag rows unless `->allowNew(false)` (then a new title fails validation); `->modifyOptionsQueryUsing()` scopes the rows it may attach. Tags validate length, duplicates and `minItems()`/`maxItems()` on the server.
- `FileUpload` state holds uploads, Livewire's signed temporary references or stored disk-relative paths/URLs — never an absolute filesystem path (dropped unread). Store a server-side file yourself and put the stored path in the state.
- Repeater endpoints respect the repeater's switches (`addable`, `maxItems`, `deletable`, `reorderable`, `cloneable`); a Builder adds only declared block types — don't rely on hiding buttons alone, and don't expect a hidden or disabled relationship repeater to touch its rows.
- Unsaved-changes warning: `x-data="wireUnsavedChanges({ path: 'data', method: 'save' })"` on the form's element.
  The wire-panels create/edit pages arm it already; do not write a `beforeunload` handler of your own.
