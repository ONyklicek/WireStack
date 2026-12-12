---
order: 20
summary: Rules at three levels — the field, the form and the pipeline — and which of them wins when they disagree.
---

# Form Validation

Wire Forms provides validation at three levels: field-level rules, form-level rules, and programmatic validation via the Core ValidationPipeline.

---

## Field-Level Rules

Each field declares its own validation rules:

```php
TextInput::make('name')
    ->required()
    ->maxLength(255)
    ->rules(['string', 'regex:/^[a-zA-Z\s]+$/']);

TextInput::make('email')      // [tl! focus:start]
    ->email()
    ->required()
    ->unique();                // [tl! focus:end]

TextInput::make('age')
    ->numeric()
    ->rules(['integer', 'min:18', 'max:120']);

Select::make('role')
    ->required()
    ->rules('in:admin,editor,viewer');
```

### Type Helpers Are Not Validation

`->email()`, `->numeric()`, `->integer()`, `->url()` and `->tel()` are *type*
presets: they set the HTML input type and inputmode, which picks the phone
keyboard and lets the browser offer its own hint. None of them adds a Laravel
rule, and none of them survives a request that did not come from your form — the
server has to be told separately what it will accept:

| Method | What it actually does | The rule to add |
|--------|-----------------------|-----------------|
| `->email()` | `type=email`, `inputmode=email` | `->rules(['email'])` |
| `->numeric()` | `type=number`, `inputmode=decimal` | `->rules(['numeric'])` |
| `->integer()` | `type=number`, `inputmode=numeric`, `step=1` | `->rules(['integer'])` |
| `->url()` | `type=url` | `->rules(['url'])` |
| `->tel()` | `type=tel` | `->rules(['regex:…'])`, or use [PhoneInput](fields/phone-input.md) |

The helpers that *are* rules are `->required()` (and `->requiredWith()`), which
prepends `required`, [`->unique()`](#unique-values), and the field limits below
— [`->maxLength()`, `->minLength()`, `->minValue()`, `->maxValue()`](#field-limits-are-rules).
Some fields also carry
**implicit** rules they add on their own, because their state cannot be checked
any other way: [`MoneyInput`](fields/money-input.md) validates the amount behind
its formatted text, [`PhoneInput`](fields/phone-input.md) the number behind its
country prefix, [`FileUpload`](fields/file-upload.md) the mime types and sizes it
was configured with, and a field whose `options()` are an enum or a literal array an `in:` constraint
over its own option keys (unless you declared one yourself).

> **A cleared numeric field does not need a rule to be safe.** A `<input
> type=number>` submits `''` when it is emptied, and `TextInput` turns that into
> `null` on the way to the record rather than writing an empty string to a
> numeric column. See [Empty Values](fields/text-input.md#empty-values).

### Field Limits Are Rules

A limit set on a field is enforced twice: as the HTML attribute the browser
honours while the user types, and as a Laravel rule the server checks on every
request — a crafted Livewire update, a script, a browser with the attribute
removed. The rule is derived when validation runs, after your own `rules()` and
the field's implicit rules, so it sees what you declared:

| Method | In the browser | On the server |
|--------|----------------|---------------|
| `->maxLength(255)` | `maxlength="255"` | `max:255` |
| `->minLength(3)` | `minlength="3"` | `min:3`, plus `nullable` on an optional field |
| `->minValue(0)` on a number input | `min="0"` | `numeric`, `min:0`, plus `nullable` on an optional field |
| `->maxValue(100)` on a number input | `max="100"` | `numeric`, `max:100`, plus `nullable` on an optional field |

```php
TextInput::make('title')->maxLength(255);                 // max:255
Textarea::make('note')->minLength(20)->maxLength(500);    // nullable, min:20, max:500
TextInput::make('quantity')->integer()->minValue(1)->maxValue(99); // nullable, numeric, min:1, max:99
```

**What you wrote wins.** A bound already in `rules()` — `max:`, `min:`,
`size:` or `between:` — is not derived a second time, so
`->rules(['max:10'])->maxLength(20)` is validated against 10 while the browser
still stops typing at 20. The same goes for `numeric`, `integer` and `decimal`:
if you declared one, `numeric` is not added again.

**A limit can depend on other fields.** `maxLength()` and `minLength()` take a
Closure as well as an int, resolved against the live state each time the field
is validated or rendered:

```php
TextInput::make('code')
    ->maxLength(fn (callable $get): int => $get('kind') === 'short' ? 8 : 32);
```

**Length is always a count of characters.** Laravel's own `max:` changes meaning
with the rest of the rule set — next to `numeric` it caps the *value*, so
`max:5` would refuse every five-digit postal code. On a field that carries
`numeric`, `integer` or `decimal` the length is therefore checked by a separate
rule that counts characters whatever else is declared. Its message is Laravel's
`validation.min.string` / `validation.max.string`, and your own `min` / `max`
entry in `validationMessages()` replaces it. No `string` rule is added: a text
input bound to an integer column holds an int, and `max:4` counts its digits.

**A rich editor counts the text, not the markup.** `RichEditor` and
`TiptapEditor` store HTML (or Tiptap JSON), which is longer than what the reader
sees. Their limit counts the visible text — tags stripped, entities decoded, or
the `text` of every JSON node — which is what the editor's counter shows, so the
server never refuses what the counter allowed. Size the database column for the
stored markup, not for the limit. `MarkdownEditor` and `CodeEditor` store plain
text and count it as `Textarea` does.

**A range only on a number input.** `minValue()` / `maxValue()` become rules on
a `numeric()`, `integer()` or `type('range')` input, and only when the bound is
a number: on a `type('date')` input the same methods take date strings, which
`min:` cannot compare, so they stay browser hints. `MoneyInput` keeps its own
amount rule, which already carries the bounds.

**What stays in the browser.** `step()` is a stepper increment, not a rule — a
`multiple_of` derived from it would be wrong whenever the minimum is not itself
a multiple of the step; add `multiple_of` yourself when the value must land on
the grid. A `mask()` is a typing aid, and `dynamicMask()` is a JavaScript
expression the server cannot run; validate the shape with `regex:`. An
[`OtpInput`](fields/otp-input.md)'s `length()` is structural: write
`digits:6` (see that page).

#### Upgrading: Limits Now Refuse Data

Before this change `maxLength()`, `minLength()` and the editors' `maxLength()`
reached only the HTML attribute, and `minValue()` / `maxValue()` on a number
input only `min` / `max`. Data the browser would have stopped, but a request
could still send, was saved. It is refused now, with a validation error on the
field. Two cases to check when upgrading:

- **Records that already exceed a limit.** Editing such a record and saving
  without shortening the value now fails validation. Raise the limit to what the
  column holds, or shorten the stored values first.
- **A rule you added by hand to make up for the gap.** `->rules(['max:255'])`
  next to `->maxLength(255)` keeps working — the declared rule wins and nothing
  is duplicated — and can be dropped.

### Unique Values

`unique()` builds Laravel's `Rule::unique()` from what the form already knows:
the table from the bound model, the column from the field's name, and — in edit
mode — the record being edited is excluded from its own check.

```php
TextInput::make('email')->unique();                      // unique:users,email, ignoring this user
TextInput::make('email')->unique(ignoreRecord: false);   // every row counts, including this one
TextInput::make('tax_id')->unique(column: 'vat_number'); // a field whose name is not the column
TextInput::make('name')->unique(table: 'companies');     // a form with no ->model()
```

The rule is built when validation runs, not when the schema is declared. That
matters because the record arrives from the form runtime after your `form()`
method has returned — a rule resolved at declaration time would ignore nothing
on the very form it was written for.

Scope the check further with `modifyRuleUsing`, which receives the `Unique` rule:

```php
TextInput::make('email')
    ->unique(modifyRuleUsing: fn (Unique $rule) => $rule->where('team_id', $this->teamId));
```

A form with no `->model()` has no table to infer, so pass one: without either,
`unique()` throws a `FormConfigurationException` naming the field.

### Custom Validation Messages

```php
TextInput::make('name')
    ->required()
    ->validationMessages([
        'required' => 'Please enter a name.',
        'max' => 'Name is too long.',
    ]);
```

---

## Form-Level Rules

Add rules at the form level that span multiple fields:

```php
Form::make()
    ->schema([
        TextInput::make('password')->password()->required()->rules(['confirmed']),
        TextInput::make('password_confirmation')->password()->required()->dehydrated(false),
    ])
    ->validationMessages([
        'password.confirmed' => 'Passwords do not match.',
    ]);
```

The confirmation field has a rule and no column behind it, so it is marked
`dehydrated(false)`: it takes part in validation and is dropped before the record
is written. Without that the save would try to set a `password_confirmation`
attribute on the model and fail on the missing column — see
[Save Lifecycle](save-lifecycle.md#what-reaches-the-record).

---

## Programmatic Validation

### validate()

Validates state against all collected rules and returns validated data:

```php
// In a Livewire component
public function save(): void
{
    $data = $this->form->validate();
    // $data contains only validated fields
    // Throws Illuminate\Validation\ValidationException on failure
}
```

### getValidationRules()

Inspect the collected rules without validating:

```php
$rules = $this->form->getValidationRules();
// ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email'], ...]
```

---

## Validation in Save Lifecycle

When calling `$form->save()`, validation happens automatically as the first step:

```
save()
├── 1. Validate ← all field + form rules
├── 2. mutateDataBeforeSave()
├── 3. Plugin hook: form.saving
├── 4. beforeSave()
├── 5. Persist (create/update)
├── 6. Save relationships
├── 7. afterSave()
├── 8. Plugin hook: form.saved
└── 9. Success notification
```

If validation fails, `save()` throws `ValidationException` and steps 2-9 are skipped.

---

## Standalone Validation (without Livewire)

```php
$form = Form::make()
    ->schema([
        TextInput::make('name')->required(),
        TextInput::make('email')->email()->required(),
    ])
    ->state(['name' => '', 'email' => 'not-an-email']);

try {
    $data = $form->validate();
} catch (ValidationException $e) {
    $errors = $e->errors();
    // ['name' => ['The name field is required.'], 'email' => ['The email field must be a valid email address.']]
}
```

## Conditional Rules

Rules can use Closures for dynamic validation. A Closure receives the field's
reactive `$get` / `$set` accessors, so rules can depend on live sibling state.
The Closure can wrap the whole rule set, or sit inside a rules array as a single
entry:

```php
TextInput::make('company_name')
    ->required(fn (callable $get) => $get('type') === 'business')
    ->rules(fn (callable $get) => $get('type') === 'business' ? ['min:2'] : []);

// Closures may also be individual entries in a rules array:
TextInput::make('slug')->rules([
    'string',
    fn (callable $get) => $get('type') === 'business' ? 'required' : 'nullable',
]);
```

Such a Closure is a rule *factory*: it is evaluated and what it returns is the
rule. Laravel's own closure rule — one that takes `$fail` — is told apart by that
parameter and handed to the validator as it is:

```php
TextInput::make('domain')->rules([
    function (string $attribute, mixed $value, Closure $fail) { // [tl! focus:start]
        if (! str_contains((string) $value, '.')) {
            $fail('Enter a full domain.');
        }
    }, // [tl! focus:end]
]);
```

### Conditioning Helpers

Fluent shortcuts express the most common cross-field conditions without writing
a Closure. Each compares another field's live value; passing an array matches
"is one of".

| Method | Behavior |
|--------|----------|
| `->requiredIf('type', 'business')` | required when `type` equals the value (or is one of an array) |
| `->requiredUnless('type', 'individual')` | required unless `type` equals the value |
| `->requiredWith('company')` | required when `company` has a non-empty value |
| `->visibleWhen('type', 'business')` | shown only when `type` matches |
| `->hiddenWhen('type', 'individual')` | hidden when `type` matches |
| `->disabledWhen('locked', true)` | disabled when `locked` matches |

```php
Select::make('department')
    ->visibleWhen('type', 'business')
    ->requiredIf('type', 'business');
```

`visibleWhen` / `hiddenWhen` / `disabledWhen` are shared foundation helpers, so
they are also available on columns, filters, and actions. On surfaces without a
live state context they no-op (keep the component visible/enabled).

The comparison is strict, but it knows the shapes one value takes on its way
through the browser. A `<select>` sends back `"5"` for the option it loaded as
`5`, so the expected value is widened before it is compared:

- an integer or a float also matches its string (`5` matches `"5"`, `1.5`
  matches `"1.5"`);
- a numeric string written the canonical way also matches the number (`"5"`
  matches `5`);
- a backed enum case also matches its value, and a pure enum case its name.

It stays strict past that: `0` never matches `false`, `''` never matches `null`,
and `"05"` never matches `5`. So a condition on a foreign key holds the same
before and after the user touches the select:

```php
Select::make('country_id')->options(Country::pluck('name', 'id')),
TextInput::make('vat_id')->requiredIf('country_id', 5),        // holds for 5 and for "5"
Select::make('plan')->options(Plan::class),
TextInput::make('seats')->visibleWhen('plan', Plan::Business), // holds for the case and for 'business'
```

Hidden fields are skipped during validation, so a `required` rule on a field the
user cannot currently see never blocks submit. The same goes for every field
inside a hidden `Section`, `Fieldset` or tab — and such a field is not written
either. A disabled or read-only field is validated as usual but keeps the
record's value; see [Fields The User Could Not Edit](save-lifecycle.md#fields-the-user-could-not-edit).

### Choice Fields Hold To Their Options

A `Select`, `Radio` or `CheckboxList` accepts only a value it offers. Options
known up front — a literal array or an enum class — become an implicit `in:`
rule; options from a Closure are evaluated again when the form validates, with
the same state a render sees, and the value is checked against that. A multiple
`Select` and a `CheckboxList` hold an array, so the rule is mounted on every item
(`tags.*`), and a grouped `CheckboxList` counts its groups' values as options too.
A value the field never offered, or one it renders disabled (`disabledOptions()`),
fails validation with the usual `in` message; nothing is written. The value the
record already holds always passes.

```php
Select::make('tags')
    ->multiple()
    ->options(['urgent' => 'Urgent', 'billing' => 'Billing']); // ['urgent', 'hacked'] fails on tags.1
```

Where the field may legitimately hold a value it did not list, it is asked
instead: a `Select` that searches the server (`getSearchResultsUsing()`) or has a
create-option form accepts a value its label callback resolves, or one its
create modal made; a `BelongsToSelect` accepts a row its scoped options query
returns — see [BelongsToSelect](fields/belongs-to-select.md). A remote select
with no label callback cannot verify a value it never listed, and refuses it.
`allowAnyValue()` is the explicit opt-out, and your own `in:` / `Rule::in()` /
`Rule::enum()` rule replaces the implicit one. [Tags](fields/tags.md#what-is-accepted)
and [MorphToSelect](fields/morph-to-select.md#what-is-accepted) hold to their own
configuration the same way.

### Rules Inside Repeater Rows

A repeater's child rules are built **per row, in that row**. A child closure that
reads a sibling — `options(fn ($get) => …$get('category')…)`,
`required(fn ($get) => …)`, `visible(fn ($get) => …)` — is evaluated on the row's
own copy of the field, where `$get('category')` is that row's category, and the
result is mounted at the row's concrete path (`items.0.product`, `items.1.product`).
Rules taken once from the field template and mounted at `items.*.product` used to
evaluate those closures against no row at all, so a valid product failed, or one
row was checked against another row's option list.

```php
Repeater::make('items')->schema([
    Select::make('category')->options(['fruit' => 'Fruit', 'veg' => 'Vegetable']),
    Select::make('product')->options(fn ($get): array => match ($get('category')) { // this row's category
        'fruit' => ['apple' => 'Apple'],
        'veg' => ['carrot' => 'Carrot'],
        default => [],
    }),
    TextInput::make('origin')->required()->visible(fn ($get): bool => $get('category') === 'veg'),
]),
```

Visibility is decided per row as well: a child hidden in a row — a field, or a
nested repeater — has no rules there, and the save takes nothing from the browser
for it, exactly as for a hidden field of the form. Every key the rows arrive under
gets its row's rules, so a request cannot pick weaker rules by changing how the
rows are keyed. A key must be a plain path segment — an index, which is what the
repeater writes, or letters, digits, `-` and `_` (a UUID an application filled the
rows with); rows under any other key (`a.b`, `*`) are refused with an error on the
repeater, since such a key would name one path in a rule and another in the data.
The rows are read from the Livewire component; a form without one
(`Form::make()` filled and validated on the server) has no rows to read, and
falls back to the template rules at the wildcard path. A `Builder` keeps the
wildcard rules too — its rows differ by block — behind the same key check.

A repeater inside a repeater row is validated at its own depth. Its own rules
(`minItems()`, `required()`) are keyed at its name inside the row, and its
children's rules one level further down — `contacts.0.phones.1.number`, not
`contacts.0.number`. A list field inside a row (a multiple select, a checkbox
list) has its per-item rules mounted under it as well. Nested rows are
dehydrated the same way, so a `FileUpload` in a nested row is stored like one
at the top level.

---

## Live Validation

By default a form validates as a whole on submit. Opt a field into per-field
validation during the reactive roundtrip so its error appears (and clears) as
the user interacts, without flagging the rest of the form:

```php
TextInput::make('email')->email()->required()->validateLive();   // on each change
TextInput::make('name')->required()->validateOnBlur();           // when focus leaves
```

`validateLive()` enables `live()` and `validateOnBlur()` enables `live.blur` binding,
so the server sees the change and refreshes only that field's error bag entry.
Conditioning helpers such as `requiredIf()` are honoured live, because they read
the current sibling state on each roundtrip. Live validation also works for
fields inside `Repeater` items — each row's field validates against its own
item path (e.g. `data.contacts.0.email`).

> Live validation checks one field at a time. Rules that compare raw sibling
> values via Laravel's string syntax (e.g. `required_if:other,value`) are best
> validated on submit; use `requiredIf()` for the reactive equivalent.

---

## Error Display

Validation errors are automatically bound to Livewire's error bag and displayed next to their respective fields. The state path prefix is applied automatically:

```php
// If statePath('data') and field is TextInput::make('name')
// Error key: data.name
// Livewire displays: @error('data.name')
```

No manual error rendering is needed in Blade.
