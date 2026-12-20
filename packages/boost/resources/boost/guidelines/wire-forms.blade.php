## wire-forms

Build forms inside a Livewire component using the `WithForms` trait and a `form()` method:

    use NyonCode\WireForms\Forms\WithForms;
    use NyonCode\WireForms\Forms\Form;

    class EditUser extends Component
    {
        use WithForms;

        public array $data = [];

        public function form(Form $form): Form
        {
            return $form->statePath('data')->schema([
                Section::make('Profile')->schema([
                    TextInput::make('name')->required(),
                    Select::make('role')->options(Role::class),
                    Toggle::make('is_active'),
                ]),
            ]);
        }
    }

### Fields

Inputs: `TextInput`, `Textarea`, `Select`, `Checkbox`, `CheckboxList`, `Radio`, `Toggle`, `DateTimePicker`,
`TimePicker`, `ColorPicker`, `FileUpload`, `KeyValue`, `MarkdownEditor`, `RichEditor`, `TiptapEditor`,
`CodeEditor`, `OtpInput`, `Rating`, `Slider`, `Tags`, `Repeater`, `BelongsToSelect`, `MorphToSelect`,
`Hidden`. `TimePicker` picks a time on a clock dial confirmed with OK on a desktop, and from a slot list at `minutesStep()` (default 30) on a phone; `asTime()` picks it
on the same clock dial, set live without OK (steppers below the mobile breakpoint) — same stored value, different panel. `TimePicker`'s mode is locked, so
`asDate()`/`asMonth()`/`asDateTime()`/`mode()` on it throw rather than return a calendar.
Display: `Alert`, `Html`, `Placeholder`, `ViewField`. Layout: `Section`, `Grid`, `Fieldset`,
`Tabs`/`Tab`, `Wizard`/`Step`. All tab/step panels stay in the DOM, so nested fields flatten and
validate together on submit; the tab bar scrolls horizontally on mobile and the wizard names the
active step under its indicator. Inside a Livewire host the wizard additionally validates **per
step**: "Next" calls the `validateWizardStep()` endpoint and only advances when the current step's
fields pass, a failed full-form submit jumps to the first step with an error, and steps
hidden/shown by a `visible()` Closure re-sync the indicator mid-form. Multiple wizards on one host
are addressed by name (`Wizard::make('signup')`).

### Conventions

- Fields are `::make($name)` where `$name` is the state key under the form's `statePath`.
- A custom field starts from `php artisan make:wire-field MoneyInput` — `app/Forms/Components/MoneyInput.php` (`getStateType()` + `viewName()`, no suffix added) and `resources/views/forms/components/money-input.blade.php` inside the `wire-forms::partials.field-wrapper-*` partials. Stubs: `wire-forms::stubs`.
- Validation lives on the field: `->required()`, `->rules([...])`, `->minLength()` etc.
- Field limits are server rules, not just HTML attributes: `maxLength()`/`minLength()` (TextInput, Textarea, Markdown/Code/Rich/Tiptap editors) add `max:`/`min:`, and on a `numeric()`/`integer()` input `minValue()`/`maxValue()` add `numeric` + `min:`/`max:`. A bound already in `->rules()` wins (no duplicate). Lengths accept a `$get`-aware Closure. Next to `numeric`/`integer`, and on rich editors (which count visible text, not HTML), the length is checked by `Validation\Rules\CharacterLength`. Do not restate `->rules(['max:255'])` beside `->maxLength(255)`. `step()`, masks and `OtpInput::length()` stay browser-side.
- `->rules()` accepts a Closure (or Closure entries in the array), evaluated with `$get`/`$set` for rules that depend on live sibling state.
- A Laravel closure rule — `function ($attribute, $value, $fail)` — goes to the validator as it is, not evaluated: a parameter named `$fail` marks it, and so do three parameters of which the field cannot supply a required one (so `$reject` or an optional `$reject = null` works too). A closure asking only for `$get`, `$set`, `$state`, `$component` and the like builds the rule.
- Options accept arrays or an enum class: `->options(Status::class)` (shared `HasOptions`).
- Reactivity is opt-in with `->live()`; default fields use deferred `wire:model`.
- `->nativeSubmit()` renders the fields for the browser's own POST instead of Livewire: each carries `name` and `value=old(...)`, errors come from the shared `$errors` bag. The form element, its action, its CSRF token and its submit button stay in the view — the form object renders fields only. A field must implement `Contracts\SupportsNativeSubmit`; a schema containing one that does not throws `FormConfigurationException` at render, because a `wire:model`-only input has no `name` and would post nothing. `TextInput`, `Checkbox`, `Hidden` and `OtpInput` implement it — the fields the signed-out screens are made of. A checkbox posts a constant `value="1"` and answers by being present, so "off" is the missing key; `Hidden` is how a native form carries a value nobody typed, such as the reset token; `OtpInput` renders a real named input beside its boxes, so a code challenge is answerable with JavaScript off. `live()`/reactive fields, server-searching `Select`, `FileUpload` and `Repeater` cannot. The mode is applied after `form.configuring`, so a field a hook added is switched — and refused — like a declared one. Used by every signed-out screen in `wire-module-auth`, which posts to Fortify.
- `Select`/`Radio`/`CheckboxList` share the same options API.
- Two attribute setters, two elements: `->extraAttributes([...])` lands on the field's outer wrapper (every field), `->extraInputAttributes([...])` on the control itself (only single-control fields: TextInput, Textarea, Select, Checkbox, Toggle, Slider, ColorPicker, DateTimePicker, TimePicker, PhoneInput, Hidden — never Radio/CheckboxList). A `class` in either is **merged** into the element's own classes (string or `@class`-form list), never replaces them; `true` writes a bare attribute, `false`/`null` omit it. To style an input, reach for `extraInputAttributes(['class' => …])`, not `extraAttributes()`. A custom field view passes its own classes to `$field->getExtraInputAttributesHtml('…')` (trait `HasExtraInputAttributes`) instead of writing `class=` beside it, and a custom root uses `@@wireExtraAttributes($field, 'own classes')`.
- `TiptapEditor` and `RichEditor` **sanitise on the server** when a record is loaded and when it is saved (repeater rows and builder blocks included), against what the editor's extensions can write — `withImages()` keeps `img`, without it an `img` is dropped; a TipTap JSON document is walked node by node and unknown nodes, marks, attributes and unsafe `href`/`src` go. Adjust with `->sanitizeUsing(fn (HtmlPolicy $policy) => $policy->…)` (`NyonCode\WireCore\Foundation\Html\HtmlPolicy`, immutable — return the result). `->dangerouslySkipSanitization()` is only for content trusted authors alone write. Print stored editor HTML through @verbatim`<x-wire::rich-content :html="$post->body" />`@endverbatim, `HtmlEntry` or `TextColumn::richContent()` (all sanitise first), never @verbatim`{!! $post->body !!}`@endverbatim; a plain `->html()` column is not sanitised.
- **A custom TipTap extension must be declared, or its content is lost on save**: under `outputJson()` an undeclared node is dropped with its content, and in HTML its element and attributes are stripped. Declare it for the whole app in a service provider's `boot()` — `app(RichContentExtensions::class)->allowNode('nexusLink', attributes: ['documentId' => AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')->required()], content: true, renderedAs: ['a' => ['data-document-id' => '/^[0-9a-hjkmnp-tv-z]{26}$/i']])` (both in `NyonCode\WireCore\Foundation\Html`) — which every editor and every display surface then keeps; or for one field with `->schemaUsing(fn (TiptapSchema $schema) => $schema->allowNode(…)->withoutNodes(…))` (`NyonCode\WireForms\Support\TiptapSchema`, immutable — return the result; applied after the registry). Rules: `AttributeRule::pattern()`, `oneOf()`, `url()`/`mediaUrl()` (the policy's scheme checks), `integer()`, `using(fn ($v): bool)`, or the short forms regex string / list / Closure. `renderedAs` (tag => attributes) is what HTML and display keep; without it they keep nothing of the node. Children of a custom node are still sanitised; `content: false` makes it a leaf.
- **Autosave is the host's save, triggered by the browser**: `use InteractsWithAutosave` (`NyonCode\WireForms\Concerns`) on the Livewire host, implement `protected function performAutosave(): void` (authorise, then `$this->form->save()`, no redirect; the forms' "saved" notification is silenced for that request), give the form `->optimisticLock()` so a newer version answers `conflict` instead of being overwritten, and render `@@include('wire-forms::partials.autosave', ['config' => $this->autosaveConfig(delay: 2000)])`. `autosave()` returns `['status' => 'saved'|'invalid'|'conflict']`, never throws into the page; override `autosaveConflicted(StaleModelException $e)` to render a conflict state. Indicator: `data-testid="form-autosave"` with `data-status`.
- **The server declaration is only half: the browser editor must be taught the node too**, or ProseMirror drops it while parsing. Register the TipTap code in JS, top level (never in `alpine:init`), with the order-safe array form `(window.WireTiptapExtensions ??= []).push(['nexusLink', ({ Node, Mark, Extension, mergeAttributes, config }) => Node.create({…}), { command: ({ editor, component, config }) => …, isActive: ({ editor }) => … }])` — use the handed-over `Node`/`Mark`, never import a second `@tiptap/core`. Then declare it on the field: `->extensions(['nexusLink'], scripts: Vite::asset('resources/js/nexus-tiptap.js'))` (scripts optional when the code is already in the layout) and optionally `->extensionButton('nexusLink', 'Link a document', icon: '…')`. A declared name that never registers within `->extensionTimeout()` (5000 ms) locks the editor read-only and it never writes the field, so a save keeps the stored value; under `outputJson()` a stored node type the editor does not know locks it the same way.
- `FileUpload::acceptedFileTypes([...])` is checked **on the server** too (`Validation\Rules\AcceptedFileTypes`: an entry with a slash is a MIME type, `image/*` included; anything else an extension, with or without its dot; a file passes when either kind accepts it). Only a fresh upload is checked — a stored path on an edit form passes — and on a `multiple()` field the rule sits on each file. `maxSize()`/`minSize()` are server rules as well. Reuse the rule for any other upload path rather than writing `mimes`/`mimetypes` by hand.
- `DateTimePicker`/`TimePicker` **display** in `config('wire-forms.date_format' | 'time_format' | 'datetime_format')` for their mode unless `->displayFormat()` says otherwise; the **stored** value keeps the state shape (`Y-m-d`, `H:i`, `Y-m-d\TH:i`), which is what `getFormat()` answers. A field that keeps seconds shows its raw state when the configured format has no `s`. `wire-forms.first_day_of_week` drives the calendar and `DateRangePicker`'s "this week".
- Picker bounds: `minDate()`/`maxDate()` bound the days (a time they carry binds on that one day only); `minTime('06:00')->maxTime('18:00')` is a daily window that binds on **every** day of a time or datetime picker (and on both ends of `DateRangePicker::withTime()`), the stricter of the two winning on a bound day. Both are greyed out in the panel and repeated server-side by `DateWithinBounds`; `DateBoundary::timeOfDay()` reads the window and throws on anything but `H:i`/`H:i:s`.
- From the mobile breakpoint up the picker panel is the desktop one (month/year grids behind the header, the clock dial, arrow/PageUp/Home keys, Today/Now); below it the phone's sheet, steppers or `touchOnMobile()` wheel are unchanged. `DateRangePicker` draws one `from – to` box over a two-month panel with the presets beside it on desktop (`wireDateRangePicker`, entangled to both ends' state paths) and its two pickers on a phone — which is why those two are `belowBreakpointOnly()` and say `aria-required` rather than `required`.
- `FileUpload` is **store-on-submit** (orphan-free): `InteractsWithFileUploads` composes Livewire `WithFileUploads`; an upload stays a pending `TemporaryUploadedFile` (Livewire 4 appends new uploads onto a `multiple()` field's existing entries itself — do NOT add an `updated()`/`updating()` hook that merges them again, it double-counts what is already there; a single field keeps the newest) and is moved to the `disk()`/`directory()` only on **save** by a `SaveHandler` step (`FileUpload::storeUploadedFile`). The view lists stored paths + pending uploads with index-based `removeUploadedFile`, which writes through `StateContainer::writeInto()` so it works in an action modal too; `->deletable(false)` is read-only. On save the state may hold only fresh uploads, Livewire's signed temporary-upload references (resolved through Livewire, forged ones dropped) and stored references (disk-relative paths or URLs); **an absolute filesystem path is dropped unread** — store a server-side file yourself with `Storage::putFileAs()` and put the returned path in the state. `removeUploadedFile` needs a shown, editable, deletable field and, with `deletesFromDisk()`, deletes only a path the field's saved record holds; a field with no record deletes nothing, unless `deleteUsing($cb, verifiesPath: true)` promises the callback checks the (browser-sent) path against files it owns — never pass the flag to a callback that deletes the path as given. Files stored by a save that then fails are deleted again.
- `Radio` has display variants: `->cards()` (selectable cards, `->inline()` for a row,
  `->hideIndicator()` to drop the dot), `->segmented()` (pill over a track), and `->buttons()`
  (separate buttons, selected filled; `->inline()` for a row). `->icons([value => name])` and
  `->colors([value => color])` add per-option icons/colors (every variant) and are auto-derived
  from a `HasIcon`/`HasColor` enum passed to `->options(Enum::class)`. The `segmented`/`buttons`
  variants take a size via the shared `HasSize` API (`->sm()`/`->md()`/`->lg()`), and `->color(...)`
  sets one group accent (shared `HasColor`). On mobile the segmented track stretches its segments
  to the full width; from `sm` up it keeps intrinsic width.

### What a save takes from the browser

Every value a save reads came back from the browser, so the server decides what it may write — not the markup:

- **Hidden fields are neither validated nor written** — `hidden()`, `visible(false)`, a `visibleWhen()` that does
  not hold, or any field inside a hidden `Section`/`Fieldset`/tab. The record keeps its value. `Hidden` is the
  exception: it is validated and written as always.
- **Disabled and `readOnly()` fields are validated but not taken from the browser.** On update the record keeps its
  value; on create the field's own `->default()` is written. A layout's `disabled()` cascades to every field in it,
  and a disabled `Repeater` disables every row.
- **A value you set on the server (`$set` from a sibling, a field action) into a disabled or read-only field needs
  `->dehydrated()`**, or it is dropped on save. That opt-in also lets the browser change it — validate it, or
  recompute it in `mutateDataBeforeSave()` instead:

      TextInput::make('total')->disabled()->dehydrated(),

- A hidden or disabled relationship `Repeater` leaves its child rows untouched (an empty array no longer deletes them).
- A relationship `Repeater` filled from its record (`->model($record)` **before** `->fill()`) removes only the rows it
  was filled with — rows another user added since are kept — and a submitted row key the relation no longer has throws
  `StaleModelException` (`$e->relation`) instead of re-creating the row. With `optimisticLock()` a row edited elsewhere
  since is refused too. Fill the item keys (`id`) from the relation; never invent keys for new rows.
- **The declared fields are the allow-list, not `$fillable`.** A form save and the `ManagePage` modals write every
  declared, writable field whatever `$fillable` / `$guarded` say, and never a key the browser added; what
  `mutateDataBeforeSave()` / `form.saving` add is written as given. `BulkEditAction` writes only what
  `StateDehydrator::writesBrowserValue()` allows and additionally skips (and counts) a record that guards a change.
  To add a visibility condition to a component you were handed, use `andVisible()` — `visible()` replaces the
  author's.
- Writing form data yourself (an action modal, `Model::create($data)`) goes through
  `$form->writableData($data)` — declared, writable keys only — and **`writableData($data, creating: true)` for a new
  record**, so a locked field gets its default instead of being left out (and saved as `null`).
- Persist, the relationship rows, self-saving fields (`Tags::relationship()`) and `afterSave()` run in **one DB
  transaction** on the record's connection; a throw anywhere rolls the record back and deletes the files the save
  stored. Do slow side effects (mail, HTTP) after `save()` returns or in a queued job, not in `afterSave()`.
  `optimisticLock()` re-reads the row under `lockForUpdate()` inside that transaction — no `DB::transaction()` wrapper
  is needed around `save()`. A successful save becomes the next baseline (an edit page can save twice), and in a
  `WithForms` component a conflict lands as a validation error on the form's state path (`assertHasErrors(['data'])`)
  instead of an exception. The lock is opt-in everywhere, panel `EditPage` included — turn it on in the resource's
  `form()` for records people edit concurrently; use `HasLockVersion` + `optimisticLock('lock_version')` where two
  saves can land in the same second.
- **Choice fields hold to what they offer.** A `Select`/`Radio`/`CheckboxList` accepts only an offered value, on every
  item for a multiple select or checkbox list (`tags.*`): literal or enum options become `in:`, closure options are
  evaluated again on submit. A remote-search or create-option `Select` accepts a value its `getOptionLabelUsing()` /
  `getOptionLabelsUsing()` resolves (or its create modal made) — without a label callback it refuses unlisted values,
  so add one. `BelongsToSelect` always checks its `modifyOptionsQueryUsing()` scope, whatever its options or search.
  `disabledOptions()` are refused unless the record already holds the value. Opt out with `->allowAnyValue()`; an
  own `in:`/`Rule::in()`/`Rule::enum()` replaces the implicit rule. Edit-option opens/saves only an offered value and
  `updateOptionUsing()` gets `editableData()`; `createOptionUsing()` gets `writableData()`.
- A multiple `Select` and `Tags` enforce `minItems()`/`maxItems()` server-side. `Tags` items: string ≤ 255, distinct
  unless `allowDuplicates()`, and with `allowNew(false)` a suggestion or a scoped related row.
- `MorphToSelect` validates its `{name}_type`/`{name}_id` pair as form rules: a declared type, an id the type's scoped
  query returns, both or neither.
- Shared choice vocabulary: `disabledOptions()`/`allowAnyValue()` (Select, Radio, CheckboxList), `descriptions()`
  (Radio, CheckboxList), `modifyOptionsQueryUsing()` + `titleAttribute()` (BelongsToSelect, Tags, MorphToSelect\Type),
  `boolean(bool $condition = true, ?string $trueLabel = null, ?string $falseLabel = null)` (Radio, Select). For a
  relationship use `BelongsToSelect` — `Select::relationship()` is deprecated (ignored); `isPreload()` → `isPreloaded()`.
- `requiredIf()`/`requiredUnless()`/`visibleWhen()`/`hiddenWhen()`/`disabledWhen()` match across browser shapes: `5`
  matches `"5"`, an enum case matches its value. Still strict: `0` ≠ `false`, `"05"` ≠ `5`. Write the expected value
  in its natural type.
- Browser-called endpoints act only on what the user can see and use: field actions refuse a hidden field or a
  hidden/disabled/unauthorized action (a disabled `Button` runs nothing); remote search and option modals need a
  shown, editable select; repeater add/clone/remove/move obey `addable()`/`maxItems()`/`deletable()`/
  `reorderable()`/`cloneable()` and a Builder adds only declared block types.
- A `Repeater` validates **each row in its own context**: child rules are built on the row's copy of the field and
  mounted at the row's path (`items.0.product`), so `options(fn ($get) …)`, `required(fn ($get) …)` and
  `visible(fn ($get) …)` see that row's siblings. A child hidden in a row has no rules and is **not written**; in a
  relationship row a disabled/read-only child is not written either (new row: its `default()`). Row keys must be
  ints or `[A-Za-z0-9_-]+` — anything else is refused on the repeater path. Only a form without a Livewire
  component, and a `Builder`, use the template's wildcard rules (`items.*.product`).
- A nested `Repeater` validates at its own depth (`contacts.0.phones.1.number`) and dehydrates its rows, uploads included.
- A duplicated row/block copies every value, hidden ids included. Use `->cloneResets(['_id'])` (back to the field's
  `default()`, else null) and/or `->cloneUsing(fn (array $item, $index, ?string $type) => [...])` on the container the
  field lives in; nested repeaters/builders apply their own rules to the copy. A Builder's keys are its block `data`.
- Rows are addressed by index. `->stableItemKey('_key')` adds a UUID per row (kept across moves, new on a duplicate,
  used as `wire:key`); it is stored only if a field of the row declares it (`Hidden::make('_key')`).

### Browser-testing hooks

Every field is wrapped with `data-testid="form-field-{statePath}"` (+ `data-field`), and its label is associated (`<label for>`), so Pest v4 Browser Testing can scope to a field and act on it at the user level. Naming convention: a control is `form-{type}-{statePath}` and sub-controls append `-{action|value|index}` — every interactive control down to the micro level is tagged:
- `form-toggle-{path}`, `form-checkbox-{path}`, `form-slider-{path}`, `form-button-{path}`
- `form-radio-{path}-{value}`, `form-checklist-{path}-{value}` (+ `-select-all` / `-deselect-all` / `-search`)
- `form-repeater-{path}-add|remove-{i}|reorder-{i}`, `form-keyvalue-{path}-add|remove-{i}`
- `form-file-{path}-dropzone|remove-{i}`, `form-tags-{path}-remove-{i}`
- `form-datetime-{path}-trigger|prev-month|next-month|day-{d}|hours-up|hours-down|minutes-up|minutes-down|seconds-up|seconds-down|clear|done`
- `form-color-{path}` (+ `-hex` / `-swatch-{color}`), `form-rating-{path}-star-{n}`, `form-otp-{path}-{i}`
- `form-editor-{path}` (body) + `-{command|index}` toolbar + `-write` / `-preview` tabs
- field/affix/hint actions `field-action-{path}-{name}`

The searchable Select combobox uses the shared `select-trigger` / `select-search` / `select-option-{value}` / `select-clear`, with create/edit-option modals `select-create-save|cancel` / `select-edit-save|cancel`.

### Reactive patterns

Every field closure (`visible()`, `hidden()`, `disabled()`, `afterStateUpdated()`) is evaluated with
Filament-style accessors resolved against the live state bag — works identically in a standalone
`WithForms` form and inside a table action modal:

- `$get('sibling')` — read another field's current value.
- `$get()` — read this field's own value live (reflects a `$set` made earlier in the same closure).
- `$set('sibling', $value)` — write another field (StateContainer-safe, even in action modals).
- `$state` — this field's value, snapshotted at call time.

Conditional field driven by a sibling:

    Select::make('type')->options(['business' => 'Business', 'person' => 'Person'])->live(),
    TextInput::make('vat_id')->visible(fn ($get) => $get('type') === 'business'),

Fluent conditioning shortcuts avoid the Closure for the common "field equals value" case
(pass an array to match "is one of"):

- `->requiredIf('type', 'business')`, `->requiredUnless('type', 'person')`, `->requiredWith('company')`
- `->visibleWhen('type', 'business')`, `->hiddenWhen('type', 'person')`, `->disabledWhen('locked', true)`

`visibleWhen`/`hiddenWhen`/`disabledWhen` are shared Foundation helpers (also on columns, filters,
actions); the `required*` helpers live on the field. Both resolve reactively against live sibling state:

    Select::make('type')->options(['business' => 'Business', 'person' => 'Person'])->live(),
    TextInput::make('vat_id')->visibleWhen('type', 'business')->requiredIf('type', 'business'),

`afterStateUpdated()` runs a callback after the field's value changes (auto-enables `live()`):
the callback receives `$state` (new value), `$old`, `$get`, `$set`, `$component`.

    TextInput::make('type')->afterStateUpdated(
        fn ($state, $set) => $set('vat_id', $state === 'business' ? null : ''),
    );

Hidden fields are skipped during validation, so a `required()` rule on a field hidden by
`visible(fn ($get) => …)` never blocks submit.

Live validation is opt-in per field: `->validateLive()` (validates on each change) or
`->validateOnBlur()` (validates when focus leaves). The host validates just that field during the
reactive roundtrip and refreshes only its error bag entry — the rest of the form is not flagged.
Conditional rules (`requiredIf()` etc.) are honoured live. Cross-field Laravel string rules like
`required_if:other,value` still validate on submit; use `requiredIf()` for the reactive equivalent.

- **`Form::fieldPartials()` answers a field commit with the fields that moved, not the host view.** Opt-in.
  A `live()` field re-renders the whole component otherwise: 19 860 B of HTML to carry one field's 1 562 B on a
  12-field form (12.7× raw, 2.3× gzipped). Three outcomes, and the common one sends **nothing at all** — a
  field's value rides `wire:model` and the data payload rather than its markup (a `TextInput` renders no
  `value` attribute), so an ordinary keystroke moves no markup anywhere. Markup moves only when something
  *derived* does: a sibling whose `options()`/`label()`/`helperText()` closure reads the state, an error
  appearing, a field becoming disabled — those come back as regions. A `visibleWhen()` sibling appearing or
  disappearing changes the SET of fields, which is a shape change no region describes, and falls back to a
  full render on its own. **It decides by comparing rendered markup, never by reasoning about dependencies** —
  a graph would have to understand every closure a field's config can hold, and the one it missed would show
  a stale value silently. **What you trade:** the host's own view does not re-render on a covered commit, so
  anything it draws outside the form (a live preview of `$data`, a heading counting filled fields) keeps its
  previous value until the next full render. Tell consumers that before suggesting the flag.

All of this reactivity works for fields inside `Repeater` items too — `afterStateUpdated()`,
live validation, field actions, remote search and conditional visibility (`visibleWhen()` /
`visible(fn ($get) => …)`) resolve per item, and `$get`/`$set` read/write that item's own bag
(so `$set('slug', …)` on row 2 touches only row 2). `Repeater::itemLabel(string|Closure)` names each
item block next to its number (`fn(array $state, int $index): ?string`, e.g. from a field) — pair with a
`->live()` field to update as the user types.

Selects: `Select` supports server-driven options (`getSearchResultsUsing()` remote search,
`getOptionLabelUsing()`, `preload()`) and create/edit-option modals (`createOptionForm()` +
`createOptionUsing()`, `editOptionForm()` + `fillEditOptionUsing()`/`updateOptionUsing()`) —
both work in standalone forms and inside table action modals, and a created/edited option is
selected and merged into the open combobox immediately (no page refresh). The option schema is
a full form schema, not a field list: a `Wizard` inside `createOptionForm()` gates its steps
(errors land on `createOptionFormData.*`), a nested `Select` reaches remote search, and field
actions resolve — the mounted option form is enumerated as a host form. Give that wizard
`->navigation(false)` and the modal footer drives it (Back/Next beside Cancel, submit only on the
last step); name it, since footer and wizard pair up by name. Opening an option modal
from inside an option form is refused (one mounted path per kind). Both option modals are
configured through the canonical `Modals\Modal` config object —
`->createOptionModal(fn (Modal $modal) => $modal->heading(…)->description(…)->icon(…)->width('2xl')
->closeOnClickAway(false)->stickyFooter()->submitLabel(…)->cancelLabel(…))`, and the same for
`->editOptionModal()`; `createOptionModalHeading()`/`createOptionModalWidth()` (+ `editOption…`
twins) are shorthands writing into that same object. The modal's id/wire:model are not
configurable — they key the teleport Livewire morphs by. The combobox honours
`->live()` — add it when siblings react to the selection. `BelongsToSelect::searchable()`
without `preload()` searches the related table on the server automatically (title-attribute
`like`, limit 50); `preload()` ships the full option list and filters client-side.

    TextInput::make('email')->email()->required()->validateLive(),

Layout components (`Grid`, `Section`, `Fieldset`, …) receive the same `$get`/`$set` accessors in
their `visible()`/`hidden()` closures, so you can show or hide a whole section based on sibling state:

    Section::make('Billing')
        ->schema([TextInput::make('vat_id')])
        ->visible(fn ($get) => $get('type') === 'business'),

### Field-level actions

Attach an interactive `Action` to an input via `suffixAction()`, `prefixAction()` or `hintAction()`.
The action's callback runs on the server with the same `$get`/`$set`/`$state` context as
`afterStateUpdated()` — ideal for lookups (ARES, address verification) or deriving one field from
another:

    TextInput::make('title')->suffixAction(
        Action::make('to_upper')
            ->icon('outline:arrow-up')
            ->action(fn ($get, $set) => $set('title', strtoupper((string) $get('title')))),
    );

For a standalone, design-system-styled button bound to a closure (instead of raw `Html::make()`),
use the `Button` field. Presentation (`label`, `icon`, `color`, `size`, `outlined`) mirrors actions:

    Button::make('generate_slug')
        ->label('Generate slug')
        ->icon('outline:sparkles')
        ->action(fn ($get, $set) => $set('slug', Str::slug((string) $get('title')))),

Both work in standalone `WithForms` hosts and table action modals; the host's `callFieldAction()`
endpoint re-resolves the field and runs the closure — only for a shown field and an action that is
visible, authorized and not disabled on the form's record (an affix action of a disabled field still runs).

`Tags::make('tags')->relationship('tags', 'name')` is a many-to-many: an edit form loads the chips from the
related rows, and after the record is saved the relation is synced to the chips, creating a related row
(`['name' => $title]`) for a new title unless `->allowNew(false)` closes the list (then a new title fails
validation). `->modifyOptionsQueryUsing()` scopes which rows can be attached.

### Prefill a form from an action

Action modal forms read/write the `modal.action.formData` bag. The schema **self-seeds**: every
field starts at its `->default()` or a type-correct blank (`[]` for `CheckboxList`/`Tags`/multi-`Select`,
`false` for `Toggle`, else `null`), so you never hand-list a field just to give an array input its
`[]` — it no longer collapses. Layer record/context prefill on top with `fillFormUsing()` (the
callback receives the record; `null` for header actions); its values override the seed:

    EditAction::make()
        ->form([
            TextInput::make('name')->required(),
            Select::make('role')->options(Role::class)->default('member'),
        ])
        ->fillFormUsing(fn ($record) => [
            'name' => $record->name,
            'role' => $record->role->value,
        ]);

`fillFormUsing` (and a record's stored value) win over `->default()`; the seed only fills keys the
data omits, so an intentional `null` from the record is never overwritten by a default. To opt one
field out of that rule — treating an edit-mode `null` or empty string as unset so its default fills
there too — add `->defaultOnNull()`. Use it only where `null` is not a value the user can choose
(e.g. a column that must always carry a value); otherwise leave it off so a cleared value survives.

Add extra footer buttons that read/write the in-progress form without submitting it via
`modalFooterActions()` — each `ModalFooterAction` callback gets the live `$data` bag and a `$set`
writer (`->submitsForm()` validates first, `->closesModal()` closes after):

    ->modalFooterActions([
        ModalFooterAction::make('generate_slug')
            ->action(fn ($data, $set) => $set('slug', Str::slug($data['name'] ?? ''))),
    ]);

### Standalone actions (`WithActions`)

Run modal/slide-over/wizard/confirmation actions — with forms, validation and the full
lifecycle — in ANY Livewire component, no table required. Add the `WithActions` trait, declare
named actions in `actions()`, and drop the modal host in the view once:

    use NyonCode\WireForms\Concerns\WithActions;

    class EditPanel extends Component
    {
        use WithActions;

        protected function actions(): array
        {
            return [$this->editOfferAction()];
        }

        protected function editOfferAction(): Action
        {
            return Action::make('editOffer')
                ->slideOver()
                ->form([TextInput::make('name')->required()])
                ->fillFormUsing(fn () => ['name' => $this->offer->name])
                ->action(fn (array $data) => $this->offer->update($data));
        }
    }

@verbatim
    {{-- view --}}
    <x-wire-actions::button :action="$this->editOfferAction()" />
    <x-wire-actions::modal-host :component="$this" />
@endverbatim

- The button auto-derives `wire:click="mountAction('<name>')"` when no `wire-click` is given
  (an explicit one, or a `url()` action rendered as a link, wins). Hidden actions render nothing.
- Livewire methods added: `mountAction($name, ['record' => $model])` (opens the modal, or runs a
  plain action immediately), `callMountedAction()` (validate + run), `unmountAction()`,
  `nextActionModalStep()`/`prevActionModalStep()` (wizards), `callModalFooterAction($name)`.
- Modals stack as a live frame array in the public `mountedActions` property; each open modal's
  form-data bag lives at `mountedActions.{depth}.data`. Field actions, `createOptionForm` and
  `fillFormUsing` all work exactly as in a table modal.
- Nested modals can return data: action/footer callbacks receive `$set`/`$setParent`/`$setFrame`/
  `$parentData`/`$arguments` bindings, so a child sub-form can write straight back into its parent.
- Same engine backs `WithTable`: the form-agnostic core lives in
  `NyonCode\WireCore\Actions\Concerns\InteractsWithActions`, the form bridge in
  `NyonCode\WireForms\Concerns\InteractsWithActionForms`. Prefer this over reimplementing action
  handling on a component.

Use `describe-component-api` to see a field's full fluent surface.

- **Warn before a form's unsaved input is left behind** with the fields bundle's controller on the element that
  owns the form: `x-data="wireUnsavedChanges({ path: 'data', method: 'save' })"`. It compares the state bag
  with the last successful save (so typing and putting back is no change), holds off while the save is in
  flight (a redirect from inside it never prompts), and answers `beforeunload` and `wire:navigate`. The
  panel's create and edit pages already arm it — never add a `beforeunload` listener of your own.
