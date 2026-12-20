---
order: 50
summary: Every field wire-forms ships — input, layout, display, relationship and repeating — with what each one stores.
---

# Form Fields

Reference for the built-in Wire Forms field and layout components.

## Choose by Use Case

| Use case | Component |
|----------|-----------|
| Single-line text | [TextInput](text-input.md) |
| Multi-line text | [Textarea](textarea.md) |
| Select one option | [Select](select.md) |
| Toggle a boolean value | [Toggle](toggle.md) or [Checkbox](checkbox.md) |
| Select multiple options | [CheckboxList](checkbox-list.md) |
| Pick one visible option | [Radio](radio.md) |
| Free-form tags / chips | [Tags](tags.md) |
| Numeric range slider | [Slider](slider.md) |
| Enter a currency amount | [MoneyInput](money-input.md) |
| Enter an international phone number | [PhoneInput](phone-input.md) |
| Key-value pair editor | [KeyValue](key-value.md) |
| Star rating | [Rating](rating.md) |
| Choose date or date/time | [DateTimePicker](date-time-picker.md) |
| Choose a time from slots | [TimePicker](time-picker.md) |
| Pick a period — two dates at once | [DateRangePicker](date-range-picker.md) |
| Pick a color | [ColorPicker](color-picker.md) |
| Upload files | [FileUpload](file-upload.md) |
| Capture a hand-drawn signature | [SignaturePad](signature-pad.md) |
| Rich text editing | [RichEditor](rich-editor.md) or [TiptapEditor](tiptap-editor.md) |
| Markdown editing | [MarkdownEditor](markdown-editor.md) |
| Code / script input | [CodeEditor](code-editor.md) |
| OTP / PIN code | [OtpInput](otp-input.md) |
| Hidden form metadata | [Hidden](hidden.md) |
| Run an action from the schema | [Button](button.md) |
| Select a related record | [BelongsToSelect](belongs-to-select.md) |
| Select a polymorphic target | [MorphToSelect](morph-to-select.md) |
| Manage repeated groups or child rows | [Repeater](repeater.md) |
| Compose content from mixed block types | [Builder](builder.md) |

## Layout Components

Layout components (Grid, Flex, Section, Fieldset, Tabs, Wizard) live in the
shared [Schema](../../core/schema/overview.md) section — the same vocabulary is
reused by forms, infolists, and modals.

## Display Components

| Component | Purpose |
|-----------|---------|
| [Placeholder](placeholder.md) | Read-only value display |
| [Alert](alert.md) | Contextual message inside the form |
| [Html](html.md) | Render trusted HTML content |
| [ViewField](view-field.md) | Render a custom Blade partial as a field |

## Build Your Own

Need a field that is not listed here? See [Extending Forms](../custom-fields.md)
for building custom fields and display components, reusable presets, and
packaging fields into a plugin.

## Common Field API

Every field inherits the following methods from the shared `Field` base class. Individual field docs focus on field-specific options; refer back here for anything not listed there.

### Label and help text

| Method | Example |
|--------|---------|
| `label(string\|Closure)` | `->label('Full name')` |
| `helperText(string\|Closure)` | `->helperText('Used for login')` |
| `hint(string\|Closure)` | `->hint('Optional')` |
| `hintIcon(string)` | `->hintIcon('information-circle')` |
| `hintColor(string)` | `->hintColor('warning')` |
| `tooltip(string\|Closure)` | `->tooltip('Shown on hover')` |

### Visibility and state

| Method | Example |
|--------|---------|
| `visible(bool\|Closure)` | `->visible(fn () => $this->showField)` |
| `hidden(bool\|Closure)` | `->hidden()` |
| `disabled(bool\|Closure)` | `->disabled()` |
| `readOnly(bool\|Closure)` | `->readOnly()` |

### Default value

```php
TextInput::make('status')->default('draft')
TextInput::make('user_id')->default(fn () => auth()->id())
```

When a form is filled, every field in the schema is seeded automatically: its
`->default()` when set, otherwise a **type-correct blank** (`''`/`null` for
text, `[]` for array fields like `CheckboxList`/`Tags`/multi-select, `false` for
toggles). You never have to pre-list a field just so its key exists — array
fields in particular start as `[]` instead of collapsing.

Defaults fill only keys the incoming data does not provide, so they apply in
create mode and to new/virtual fields, and **never overwrite a record's stored
value — even an intentional `null`.** For record- or context-driven prefill on
top of defaults, use `fillFormUsing()` on the action (see
[Actions](../../core/actions/index.md)).

#### Filling defaults over null

Opt a single field into treating an edit-mode `null` (or empty string) as unset,
so its default fills there too:

```php
TextInput::make('quantity')->numeric()->default(1)->defaultOnNull()
Select::make('status')->options(Status::class)->default(Status::Draft)->defaultOnNull()
```

Use this only where `null` is **not** a value the user can deliberately choose —
for example a column that must always carry a value. If the user can clear the
field on purpose, leave `defaultOnNull()` off so their choice survives; to show a
hint for the empty state use `placeholder()` instead. When the column should
simply never be `null`, prefer a model/DB default so create and edit stay
consistent at the data layer.

### Validation

| Method | Example |
|--------|---------|
| `required()` | `->required()` |
| `rules(array\|string)` | `->rules(['min:2', 'max:255'])` |
| `validationMessages(array)` | `->validationMessages(['required' => 'Povinné pole'])` |

### Live updates

| Method | Behaviour |
|--------|-----------|
| `live()` | Triggers Livewire update on every input event (with 250 ms debounce) |
| `lazy()` | Triggers Livewire update on blur |
| `debounce(int $ms)` | Overrides debounce delay for `live()` |

### Prefix and suffix

Available on TextInput, Textarea, and Select.

| Method | Example |
|--------|---------|
| `prefix(string)` | `->prefix('CZK')` |
| `suffix(string)` | `->suffix('%')` |
| `prefixIcon(string)` | `->prefixIcon('magnifying-glass')` |
| `suffixIcon(string)` | `->suffixIcon('check')` |
| `prefixAction(Action)` | `->prefixAction(Action::make('lookup')->action(fn ($get, $set) => …))` |
| `suffixAction(Action)` | `->suffixAction(Action::make('verify')->action(fn ($get, $set) => …))` |
| `hintAction(Action)` | `->hintAction(Action::make('help'))` |

Affix and hint actions run on the server with the field's reactive `$get` / `$set` context — see
[Field actions and buttons](../reactive-fields.md#field-actions-and-buttons).

### Other

| Method | Example |
|--------|---------|
| `placeholder(string\|Closure)` | `->placeholder('Enter value...')` |
| `autofocus()` | `->autofocus()` |
| `columnSpan(int\|string)` | `->columnSpan(2)` — span columns inside a [Grid](../../core/schema/layout/grid.md) |

### HTML attributes and CSS classes

A field draws two elements you can reach, and each has its own method:

| Method | Lands on | Offered by |
|--------|----------|------------|
| `extraAttributes(array\|Closure)` | the field's outer wrapper — the `<div>` around label, control, help text and error | every field and display component |
| `extraInputAttributes(array\|Closure)` | the control itself — the `<input>`, `<textarea>`, `<select>` or switch `<button>` | TextInput, Textarea, Select, Checkbox, Toggle, Slider, ColorPicker, DateTimePicker, TimePicker, PhoneInput, Hidden |

`extraInputAttributes()` exists only where one element carries the value. A Radio
or CheckboxList draws one input per option, and a Placeholder draws none, so
neither offers it: there is no single element it could mean.

```php
use NyonCode\WireForms\Components\TextInput;

TextInput::make('sku')
    ->extraAttributes(['class' => 'md:col-start-2'])            // the wrapper
    ->extraInputAttributes([
        'class' => 'font-mono uppercase tracking-wide',          // added to the input's own classes
        'spellcheck' => false,                                   // false or null: left out
        'autocapitalize' => 'characters',
        'x-on:blur' => '$el.value = $el.value.trim()',
    ]);
```

How the values are written:

- **`class` is merged, never replaced.** The element keeps its own classes — border,
  padding, focus ring, the red error state — and yours are added after them in the
  same `class` attribute. A string or a list in `@class` form
  (`['ring-2', 'ring-amber-400' => $flagged]`) both work.
- **`true` writes the attribute bare** (`readonly`), **`false` and `null` leave it
  out**, anything else is escaped.
- **A closure is evaluated** with the field's usual injected arguments, so the
  attributes can follow the record or the state: `fn ($record) => ['data-id' => $record?->id]`.
- **A name that is not a plain attribute name is dropped.** Letters, digits, `-`,
  `_`, `.`, `:` and `@` cover `data-*`, `aria-*`, `wire:*`, `x-*`, `:class` and `@click`.

To style fields without touching the PHP, target the stable hooks every wrapper
carries instead — `data-wire="form-field"` and `data-field="<state path>"`:

```css
[data-wire="form-field"][data-field="sku"] input { letter-spacing: .05em; }
```

## Common Patterns

### Basic create or edit form

```php
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Toggle;

->schema([
    TextInput::make('name')
        ->required()
        ->maxLength(255),

    TextInput::make('email')
        ->email()
        ->required(),

    Select::make('role')
        ->options([
            'admin' => 'Admin',
            'editor' => 'Editor',
            'viewer' => 'Viewer',
        ])
        ->required(),

    Toggle::make('active'),
])
```

### Group fields into sections

```php
use NyonCode\WireCore\Foundation\Schema\Grid;
use NyonCode\WireCore\Foundation\Schema\Section;

->schema([
    Section::make('User')                          // [tl! focus:start]
        ->schema([
            Grid::make()->columns(2)->schema([
                TextInput::make('name')->required(),
                TextInput::make('email')->email()->required(),
            ]),
        ]),                                        // [tl! focus:end]
])
```

## Related Docs

- [Forms Overview](../overview.md)
- [Validation](../validation.md)
- [Save Lifecycle](../save-lifecycle.md)
