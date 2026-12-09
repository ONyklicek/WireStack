<?php

declare(strict_types=1);

use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rules\In;
use NyonCode\WireCore\Foundation\Contracts\Enum\HasLabel;
use NyonCode\WireCore\Foundation\Enums\ModalWidth;
use NyonCode\WireCore\Modals\Modal;
use NyonCode\WireForms\Components\Radio;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Validation\Rules\OfferedOption;

function renderSelect(Select $field): string
{
    view()->share('errors', new ViewErrorBag);

    return view('wire-forms::components.select', ['field' => $field])->render();
}

enum SelectTestStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Published = 'published';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Draft => 'Koncept',
            self::Published => 'Publikováno',
        };
    }
}

enum SelectTestPriority: string
{
    case LowPriority = 'low';
    case HighPriority = 'high';
}

test('make creates select with name', function () {
    $field = Select::make('role');

    expect($field->getName())->toBe('role');
});

test('options can be set as array', function () {
    $field = Select::make('role')->options(['admin' => 'Admin', 'user' => 'User']);

    expect($field->getOptions())->toBe(['admin' => 'Admin', 'user' => 'User']);
});

test('options can be closure', function () {
    $field = Select::make('role')->options(fn () => ['a' => 'A']);

    expect($field->getOptions())->toBe(['a' => 'A']);
});

test('options accept an enum class and use HasLabel labels', function () {
    $field = Select::make('status')->options(SelectTestStatus::class);

    expect($field->getOptions())->toBe([
        'draft' => 'Koncept',
        'published' => 'Publikováno',
    ]);
});

test('options accept an enum class without HasLabel, headlining case names', function () {
    $field = Select::make('priority')->options(SelectTestPriority::class);

    expect($field->getOptions())->toBe([
        'low' => 'Low Priority',
        'high' => 'High Priority',
    ]);
});

test('options accept a closure returning an enum class', function () {
    $field = Select::make('status')->options(fn () => SelectTestStatus::class);

    expect($field->getOptions())->toBe([
        'draft' => 'Koncept',
        'published' => 'Publikováno',
    ]);
});

test('enum options add an implicit in: validation rule', function () {
    $field = Select::make('status')->options(SelectTestStatus::class);

    $inRule = collect($field->getValidationRules())
        ->first(fn ($rule) => $rule instanceof In);

    expect($inRule)->not->toBeNull()
        ->and((string) $inRule)->toBe('in:"draft","published"');
});

test('an optional enum select pairs the implicit in: rule with nullable', function () {
    $field = Select::make('status')->options(SelectTestStatus::class);

    $rules = $field->getValidationRules();

    // Clearing the combobox writes null, not ''; a bare in: rule would reject it.
    expect($rules[0])->toBe('nullable')
        ->and(validator(['status' => null], ['status' => $rules])->passes())->toBeTrue()
        ->and(validator(['status' => 'draft'], ['status' => $rules])->passes())->toBeTrue()
        ->and(validator(['status' => 'bogus'], ['status' => $rules])->passes())->toBeFalse();
});

test('a required enum select rejects null through required, not nullable', function () {
    $field = Select::make('status')->options(SelectTestStatus::class)->required();

    $rules = $field->getValidationRules();

    expect($rules)->not->toContain('nullable')
        ->and(validator(['status' => null], ['status' => $rules])->passes())->toBeFalse()
        ->and(validator(['status' => 'draft'], ['status' => $rules])->passes())->toBeTrue();
});

test('plain array options constrain the value to them, still optional', function () {
    $rules = Select::make('role')->options(['admin' => 'Admin', 'user' => 'User'])->getValidationRules();

    expect(validator(['role' => 'admin'], ['role' => $rules])->passes())->toBeTrue()
        ->and(validator(['role' => null], ['role' => $rules])->passes())->toBeTrue()
        ->and(validator(['role' => 'root'], ['role' => $rules])->passes())->toBeFalse();
});

test('options from a closure, a remote search or a create form are checked by asking the field', function () {
    foreach ([
        Select::make('a')->options(fn () => ['x' => 'X']),
        Select::make('b')->options(['x' => 'X'])->getSearchResultsUsing(fn () => []),
        Select::make('c')->options(['x' => 'X'])->createOptionForm([]),
    ] as $field) {
        $rules = $field->getValidationRules();

        expect($rules[0])->toBe('nullable')
            ->and($rules[1])->toBeInstanceOf(OfferedOption::class)
            ->and(validator(['v' => 'x'], ['v' => $rules])->passes())->toBeTrue()
            ->and(validator(['v' => 'y'], ['v' => $rules])->passes())->toBeFalse();
    }
});

test('allowAnyValue() drops the implicit rule', function () {
    expect(Select::make('a')->options(['x' => 'X'])->allowAnyValue()->getValidationRules())->toBe([])
        ->and(Select::make('a')->allowAnyValue()->allowsAnyValue())->toBeTrue();
});

test('multiple select says it holds a list, and checks its items, not the list, against in:', function () {
    $field = Select::make('tags')->options(SelectTestStatus::class)->multiple();

    expect($field->getValidationRules())->toBe(['nullable', 'array']);
});

test('an explicit in/enum rule is not duplicated by the implicit one', function () {
    $field = Select::make('status')
        ->options(SelectTestStatus::class)
        ->rules(['in:draft']);

    expect($field->getValidationRules())->toBe(['in:draft']);
});

test('searchable flag', function () {
    $field = Select::make('role')->searchable();

    expect($field->isSearchable())->toBeTrue();
});

test('multiple flag', function () {
    $field = Select::make('roles')->multiple();

    expect($field->isMultiple())->toBeTrue();
});

test('native flag', function () {
    $field = Select::make('role')->native();

    expect($field->isNative())->toBeTrue();
});

test('renders the shared combobox without a search input by default (not searchable)', function () {
    $html = renderSelect(Select::make('role')->options(['a' => 'A', 'b' => 'B']));

    // Unified design: a non-searchable, non-native select is the same combobox as
    // the searchable one, just without the in-panel search input.
    expect($html)
        ->toContain('x-teleport')
        ->toContain('$wire.entangle(')
        ->not->toContain('<select')
        ->not->toContain('x-ref="searchInput"');
});

test('searchable renders the shared combobox with a search input (regression: searchable() was a no-op)', function () {
    $html = renderSelect(Select::make('role')->options(['a' => 'A', 'b' => 'B'])->searchable());

    expect($html)
        ->toContain('x-teleport')
        ->toContain('$wire.entangle(')
        ->toContain('x-ref="searchInput"')
        ->not->toContain('<select');
});

test('live() entangles the combobox with the .live modifier (regression: selection synced only on the next roundtrip)', function () {
    $html = renderSelect(Select::make('role')->options(['a' => 'A'])->live());

    expect($html)->toContain("\$wire.entangle('role').live");
});

test('a non-live combobox entangles deferred', function () {
    $html = renderSelect(Select::make('role')->options(['a' => 'A']));

    expect($html)
        ->toContain("\$wire.entangle('role')")
        ->not->toContain('.live');
});

test('the combobox listens for created/updated option events scoped to its state path', function () {
    $html = renderSelect(Select::make('role')->options(['a' => 'A']));

    expect($html)
        ->toContain('select-option-created.window')
        ->toContain('select-option-updated.window')
        ->toContain('upsertOption');
});

test('a chosen option is persisted into the seed so its label survives the post-select search reset', function () {
    // Regression: picking a remote-searched option reset `search`, which fired
    // fetchRemote('') and rebuilt `options` from `initialOptions` only — dropping
    // the just-chosen label so the trigger went blank. select() must mirror
    // upsertOption and merge the choice into initialOptions before resetting.
    // The combobox body is `wireSearchableSelect` in core's dropdown bundle now
    // (seven surfaces across forms and table include the partial), so the
    // ordering this regression is about is asserted where the code lives. The
    // markup only carries config, which the assertion below it covers.
    $controller = file_get_contents(
        __DIR__.'/../../../../core/resources/js/select/controller.js',
    );

    expect($controller)
        // The seed-persist helper exists and writes into initialOptions.
        ->toContain('persistSelectedOption(value)')
        ->toContain('this.initialOptions = { ...this.initialOptions, [value]: label }')
        // Single-select: persist runs BEFORE the search reset that would wipe options.
        ->toContain("this.persistSelectedOption(value)\n            this.selected = value")
        // Multi-select: persist runs when a value is added (not on removal).
        ->toContain("list.push(value)\n                    this.persistSelectedOption(value)");
});

test('native() forces a native select even when searchable', function () {
    $html = renderSelect(Select::make('role')->options(['a' => 'A'])->searchable()->native());

    expect($html)
        ->toContain('<select')
        ->not->toContain('x-teleport');
});

test('max and min items', function () {
    $field = Select::make('tags')->multiple()->minItems(1)->maxItems(5);

    expect($field->getMinItems())->toBe(1)
        ->and($field->getMaxItems())->toBe(5);
});

test('relationship', function () {
    $field = Select::make('category_id')->relationship('category', 'name');

    expect($field->getRelationship())->toBe('category')
        ->and($field->getTitleAttribute())->toBe('name');
});

test('boolean helper', function () {
    $field = Select::make('active')->boolean();

    $options = $field->getOptions();
    expect($options)->toHaveCount(2);
});

// allowHtml() was documented but dead: the combobox renders every label through
// x-text, so nothing ever rendered HTML. Removed rather than switched on —
// x-html here would open an XSS hole in a library that escapes everywhere else.
// Guards against it being re-added without that conversation.
test('select exposes no allowHtml, which would have meant unescaped labels', function () {
    expect(method_exists(Select::class, 'allowHtml'))->toBeFalse()
        ->and(method_exists(Select::class, 'isAllowHtml'))->toBeFalse();
});

test('state type is string for single and array for multiple (regression)', function () {
    expect(Select::make('status')->getStateType())->toBe('string')
        ->and(Select::make('tags')->multiple()->getStateType())->toBe('array');
});

// ─── Remote search (getSearchResultsUsing / preload / option labels) ──────────

test('preload flag defaults to false and is settable', function () {
    expect(Select::make('user')->isPreloaded())->toBeFalse()
        ->and(Select::make('user')->preload()->isPreloaded())->toBeTrue();
});

test('getSearchResultsUsing implies searchable', function () {
    $field = Select::make('user')->getSearchResultsUsing(fn () => []);

    expect($field->isSearchable())->toBeTrue()
        ->and($field->hasSearchResultsCallback())->toBeTrue();
});

test('a plain searchable select is not remote search', function () {
    $field = Select::make('user')->options(['a' => 'A'])->searchable();

    expect($field->isRemoteSearch())->toBeFalse();
});

test('remote search requires a callback, searchable, and non-native', function () {
    expect(Select::make('user')->getSearchResultsUsing(fn () => [])->isRemoteSearch())->toBeTrue()
        ->and(Select::make('user')->getSearchResultsUsing(fn () => [])->native()->isRemoteSearch())->toBeFalse();
});

test('getSearchResults runs the callback with the search term', function () {
    $field = Select::make('user')->getSearchResultsUsing(
        fn (string $search) => ['u1' => "Match: {$search}"],
    );

    expect($field->getSearchResults('ab'))->toBe(['u1' => 'Match: ab']);
});

test('getSearchResults with no callback returns an empty array', function () {
    expect(Select::make('user')->getSearchResults('x'))->toBe([]);
});

test('getSearchResults coerces a non-array callback result to an empty array', function () {
    $field = Select::make('user')->getSearchResultsUsing(fn () => 'nonsense');

    expect($field->getSearchResults('x'))->toBe([]);
});

test('getSearchResults normalizes an enum class result', function () {
    $field = Select::make('status')->getSearchResultsUsing(fn () => SelectTestStatus::class);

    expect($field->getSearchResults(''))->toBe([
        'draft' => 'Koncept',
        'published' => 'Publikováno',
    ]);
});

test('getPreloadedOptions returns the full list for a client-side select', function () {
    $field = Select::make('role')->options(['a' => 'A', 'b' => 'B'])->searchable();

    expect($field->getPreloadedOptions())->toBe(['a' => 'A', 'b' => 'B']);
});

test('getPreloadedOptions is empty for a non-preloaded remote select', function () {
    $field = Select::make('user')->getSearchResultsUsing(fn () => ['u1' => 'One']);

    expect($field->getPreloadedOptions())->toBe([]);
});

test('getPreloadedOptions eagerly seeds a preloaded remote select', function () {
    $field = Select::make('user')
        ->getSearchResultsUsing(fn (string $search) => $search === '' ? ['u1' => 'One'] : [])
        ->preload();

    expect($field->getPreloadedOptions())->toBe(['u1' => 'One']);
});

test('getOptionLabel falls back to the preloaded option map', function () {
    $field = Select::make('role')->options(['admin' => 'Admin']);

    expect($field->getOptionLabel('admin'))->toBe('Admin')
        ->and($field->getOptionLabel('missing'))->toBeNull()
        ->and($field->getOptionLabel(null))->toBeNull();
});

test('getOptionLabel uses a dedicated callback when set', function () {
    $field = Select::make('user')->getOptionLabelUsing(fn ($value) => "User #{$value}");

    expect($field->getOptionLabel('7'))->toBe('User #7');
});

test('getOptionLabels uses the labels callback when set', function () {
    $field = Select::make('users')->multiple()->getOptionLabelsUsing(
        fn (array $values) => collect($values)->mapWithKeys(fn ($v) => [$v => "User #{$v}"])->all(),
    );

    expect($field->getOptionLabels(['7', '8']))->toBe(['7' => 'User #7', '8' => 'User #8']);
});

test('getOptionLabels falls back to per-value resolution', function () {
    $field = Select::make('roles')->multiple()->options(['admin' => 'Admin', 'user' => 'User']);

    expect($field->getOptionLabels(['admin', 'user']))->toBe(['admin' => 'Admin', 'user' => 'User']);
});

test('getSelectedOptionLabels resolves a single scalar value', function () {
    $field = Select::make('user')->getOptionLabelUsing(fn ($value) => "User #{$value}");

    expect($field->getSelectedOptionLabels('7'))->toBe(['7' => 'User #7'])
        ->and($field->getSelectedOptionLabels(null))->toBe([]);
});

test('getSelectedOptionLabels ignores an array value on a single select', function () {
    $field = Select::make('user')->getOptionLabelUsing(fn ($value) => "User #{$value}");

    expect($field->getSelectedOptionLabels(['7', '8']))->toBe([]);
});

test('getSelectedOptionLabels resolves a multiple value array', function () {
    $field = Select::make('users')->multiple()->getOptionLabelsUsing(
        fn (array $values) => collect($values)->mapWithKeys(fn ($v) => [$v => "User #{$v}"])->all(),
    );

    expect($field->getSelectedOptionLabels(['7', '8']))->toBe(['7' => 'User #7', '8' => 'User #8'])
        ->and($field->getSelectedOptionLabels([]))->toBe([]);
});

test('remote searchable select renders the async combobox wiring', function () {
    $html = renderSelect(
        Select::make('user')->getSearchResultsUsing(fn () => ['u1' => 'One']),
    );

    // `statePath` is config now: the controller calls
    // $wire.searchSelectOptions(this.statePath, term), so what the markup has to
    // carry is the path, and the call itself is pinned in the bundle test.
    expect($html)
        ->toContain('remote: true')
        ->toContain("statePath: 'user'");
});

test('a client-side searchable select is not flagged for remote search', function () {
    $html = renderSelect(Select::make('role')->options(['a' => 'A'])->searchable());

    expect($html)->toContain('remote: false');
});

// ─── Create option modal (createOptionForm / createOptionUsing) ───────────────

test('createOptionForm flags the field and implies searchable', function () {
    $field = Select::make('category')->createOptionForm([TextInput::make('name')]);

    expect($field->hasCreateOptionForm())->toBeTrue()
        ->and($field->isSearchable())->toBeTrue();
});

test('a select has no create option form by default', function () {
    expect(Select::make('category')->hasCreateOptionForm())->toBeFalse();
});

test('getCreateOptionForm builds a form bound to the create-option state path', function () {
    $field = Select::make('category')->createOptionForm([TextInput::make('name')]);

    $form = $field->getCreateOptionForm();

    expect($form)->toBeInstanceOf(Form::class)
        ->and($form->getFlatComponents())->toHaveCount(1);
});

test('getCreateOptionForm accepts a closure schema', function () {
    $field = Select::make('category')->createOptionForm(fn () => [TextInput::make('name')]);

    expect($field->getCreateOptionForm())->toBeInstanceOf(Form::class);
});

test('getCreateOptionForm returns null without a schema', function () {
    expect(Select::make('category')->getCreateOptionForm())->toBeNull();
});

test('getCreateOptionForm returns null when the closure schema is not an array', function () {
    $field = Select::make('category')->createOptionForm(fn () => 'nonsense');

    expect($field->getCreateOptionForm())->toBeNull();
});

test('createOption returns null without a callback', function () {
    $field = Select::make('category')->createOptionForm([TextInput::make('name')]);

    expect($field->createOption(['name' => 'Books']))->toBeNull();
});

test('createOption returns a scalar value from the callback', function () {
    $field = Select::make('category')->createOptionUsing(fn (array $data) => 'cat-'.$data['name']);

    expect($field->createOption(['name' => 'books']))->toBe('cat-books');
});

test('createOption returns the raw callback result for the host to normalize', function () {
    $model = new class
    {
        public function getKey(): int
        {
            return 42;
        }
    };

    $field = Select::make('category')->createOptionUsing(fn () => $model);

    expect($field->createOption([]))->toBe($model);
});

test('normalizeOptionValue extracts the key from a model-like object', function () {
    $result = Select::normalizeOptionValue(new class
    {
        public function getKey(): int
        {
            return 42;
        }
    });

    expect($result)->toBe(42);
});

test('normalizeOptionValue passes scalar keys through', function () {
    expect(Select::normalizeOptionValue('cat-1'))->toBe('cat-1')
        ->and(Select::normalizeOptionValue(7))->toBe(7);
});

test('normalizeOptionValue returns null for a non-scalar, non-model result', function () {
    expect(Select::normalizeOptionValue(['not', 'a', 'key']))->toBeNull()
        ->and(Select::normalizeOptionValue(null))->toBeNull();
});

test('create option modal heading defaults and is overridable', function () {
    expect(Select::make('category')->getCreateOptionModalHeading())->toBe('Create option')
        ->and(Select::make('category')->createOptionModalHeading('New tag')->getCreateOptionModalHeading())->toBe('New tag');
});

test('option modal widths default to md and accept a token or the enum', function () {
    expect(Select::make('category')->getCreateOptionModalWidth())->toBe('md')
        ->and(Select::make('category')->getEditOptionModalWidth())->toBe('md')
        ->and(Select::make('category')->createOptionModalWidth('3xl')->getCreateOptionModalWidth())->toBe('3xl')
        ->and(Select::make('category')->editOptionModalWidth(ModalWidth::Xl)->getEditOptionModalWidth())->toBe('xl');
});

test('createOptionModal exposes the canonical modal config and its defaults', function () {
    $modal = Select::make('category')->getCreateOptionModal();

    expect($modal)->toBeInstanceOf(Modal::class)
        ->and($modal->getHeading())->toBe('Create option')
        ->and($modal->getSubmitLabel())->toBe('Create')
        ->and($modal->getCancelLabel())->toBe('Cancel')
        ->and(Select::make('category')->getEditOptionModal()->getSubmitLabel())->toBe('Save');
});

test('createOptionModal configures the modal in place and keeps one config object', function () {
    $field = Select::make('category')
        ->createOptionModal(fn (Modal $modal) => $modal
            ->description('Pick a name')
            ->icon('outline:folder-plus')
            ->width('4xl')
            ->closeOnClickAway(false)
            ->stickyFooter()
            ->submitLabel('Add it'));

    $modal = $field->getCreateOptionModal();

    expect($modal->getDescription())->toBe('Pick a name')
        ->and($modal->getWidth())->toBe('4xl')
        ->and($modal->shouldCloseOnClickAway())->toBeFalse()
        ->and($modal->hasStickyFooter())->toBeTrue()
        ->and($modal->getSubmitLabel())->toBe('Add it')
        // The narrow setters write into that same object rather than a parallel bag.
        ->and($field->createOptionModalWidth('2xl')->getCreateOptionModalWidth())->toBe('2xl')
        ->and($field->getCreateOptionModal())->toBe($modal);
});

test('a modal returned from the configurator replaces the config', function () {
    $replacement = Modal::make()->heading('Replaced')->width('lg');

    $field = Select::make('category')->createOptionModal(fn () => $replacement);

    expect($field->getCreateOptionModal())->toBe($replacement)
        ->and($field->getCreateOptionModalHeading())->toBe('Replaced')
        ->and($field->getCreateOptionModalWidth())->toBe('lg');
});

test('a closure heading is evaluated with the field as context', function () {
    $field = Select::make('category')
        ->editOptionModal(fn (Modal $modal) => $modal->heading(fn (Select $f) => 'Edit '.$f->getName()));

    expect($field->getEditOptionModalHeading())->toBe('Edit category');
});

test('the option modal headings fall back to their defaults when nulled', function () {
    expect(Select::make('category')->createOptionModalHeading('X')->createOptionModalHeading(null)->getCreateOptionModalHeading())->toBe('Create option')
        ->and(Select::make('category')->editOptionModalHeading('X')->editOptionModalHeading(null)->getEditOptionModalHeading())->toBe('Edit option')
        ->and(Select::make('category')->createOptionModal(fn (Modal $m) => $m->heading(null))->getCreateOptionModalHeading())->toBe('Create option')
        ->and(Select::make('category')->editOptionModal(fn (Modal $m) => $m->heading(null))->getEditOptionModalHeading())->toBe('Edit option');
});

test('an unknown or null option modal width falls back to md', function () {
    expect(Select::make('category')->createOptionModalWidth('enormous')->getCreateOptionModalWidth())->toBe('md')
        ->and(Select::make('category')->createOptionModalWidth('3xl')->createOptionModalWidth(null)->getCreateOptionModalWidth())->toBe('md')
        ->and(Select::make('category')->editOptionModalWidth('enormous')->getEditOptionModalWidth())->toBe('md')
        ->and(Select::make('category')->editOptionModalWidth('xl')->editOptionModalWidth(null)->getEditOptionModalWidth())->toBe('md');
});

// ─── Edit option modal (editOptionForm / fillEditOptionUsing / updateOptionUsing) ─

test('editOptionForm flags the field and implies searchable', function () {
    $field = Select::make('category')->editOptionForm([TextInput::make('name')]);

    expect($field->hasEditOptionForm())->toBeTrue()
        ->and($field->isSearchable())->toBeTrue();
});

test('a select has no edit option form by default', function () {
    expect(Select::make('category')->hasEditOptionForm())->toBeFalse();
});

test('getEditOptionForm builds a form bound to the edit-option state path', function () {
    $field = Select::make('category')->editOptionForm([TextInput::make('name')]);

    $form = $field->getEditOptionForm();

    expect($form)->toBeInstanceOf(Form::class)
        ->and($form->getFlatComponents())->toHaveCount(1);
});

test('getEditOptionForm accepts a closure schema', function () {
    $field = Select::make('category')->editOptionForm(fn () => [TextInput::make('name')]);

    expect($field->getEditOptionForm())->toBeInstanceOf(Form::class);
});

test('getEditOptionForm returns null without a schema', function () {
    expect(Select::make('category')->getEditOptionForm())->toBeNull();
});

test('getEditOptionForm returns null when the closure schema is not an array', function () {
    $field = Select::make('category')->editOptionForm(fn () => 'nonsense');

    expect($field->getEditOptionForm())->toBeNull();
});

test('getEditOptionFormData returns an empty array without a fill callback', function () {
    $field = Select::make('category')->editOptionForm([TextInput::make('name')]);

    expect($field->getEditOptionFormData('c1'))->toBe([]);
});

test('getEditOptionFormData runs the fill callback with the selected value', function () {
    $field = Select::make('category')->fillEditOptionUsing(fn ($value) => ['name' => "Record {$value}"]);

    expect($field->getEditOptionFormData('c1'))->toBe(['name' => 'Record c1']);
});

test('getEditOptionFormData coerces a non-array fill result to an empty array', function () {
    $field = Select::make('category')->fillEditOptionUsing(fn () => 'nope');

    expect($field->getEditOptionFormData('c1'))->toBe([]);
});

test('updateOption runs the update callback with the value and data', function () {
    $captured = null;
    $field = Select::make('category')->updateOptionUsing(function ($value, array $data) use (&$captured) {
        $captured = [$value, $data];
    });

    $field->updateOption('c1', ['name' => 'Renamed']);

    expect($captured)->toBe(['c1', ['name' => 'Renamed']]);
});

test('updateOption is a no-op without an update callback', function () {
    $field = Select::make('category')->editOptionForm([TextInput::make('name')]);

    expect(fn () => $field->updateOption('c1', ['name' => 'X']))->not->toThrow(Exception::class);
});

test('edit option modal heading defaults and is overridable', function () {
    expect(Select::make('category')->getEditOptionModalHeading())->toBe('Edit option')
        ->and(Select::make('category')->editOptionModalHeading('Change')->getEditOptionModalHeading())->toBe('Change');
});

test('searchable selects default to a floating dropdown on mobile, plain ones to a sheet', function () {
    // A searchable/remote select keeps the classic floating dropdown on mobile so
    // the search input stays usable; a plain select follows the global sheet
    // default; an explicit ->sheetOnMobile() always wins.
    expect(Select::make('role')->usesSheetOnMobile())->toBeTrue()
        ->and(Select::make('role')->searchable()->usesSheetOnMobile())->toBeFalse()
        ->and(Select::make('role')->searchable()->sheetOnMobile()->usesSheetOnMobile())->toBeTrue()
        ->and(Select::make('role')->sheetOnMobile(false)->usesSheetOnMobile())->toBeFalse();
});

test('per-component mobile breakpoint overrides the global default', function () {
    config(['wire-core.mobile.breakpoint' => 'sm']);

    expect(Select::make('r')->getMobileBreakpoint())->toBe('sm')
        ->and(Select::make('r')->mobileBreakpoint('lg')->getMobileBreakpoint())->toBe('lg')
        ->and(Select::make('r')->mobileBreakpoint('md')->getMobileBreakpoint())->toBe('md')
        // Unknown value normalizes to sm.
        ->and(Select::make('r')->mobileBreakpoint('bogus')->getMobileBreakpoint())->toBe('sm');

    // Global default applies when not overridden per instance.
    config(['wire-core.mobile.breakpoint' => 'md']);
    expect(Select::make('r')->getMobileBreakpoint())->toBe('md')
        ->and(Select::make('r')->mobileBreakpoint('sm')->getMobileBreakpoint())->toBe('sm');

    config(['wire-core.mobile.breakpoint' => 'sm']);
});

// ─── Native on mobile ────────────────────────────────────────────────────────

test('nativeOnMobile() renders the combobox and a native twin split at the breakpoint', function () {
    $html = renderSelect(Select::make('role')->label('Role')->options(['a' => 'A', 'b' => 'B'])->nativeOnMobile()->required());

    expect($html)
        ->toContain('class="relative max-sm:hidden"')
        ->toContain('<div class="hidden max-sm:block">')
        ->toContain('wireSearchableSelect(')
        ->toContain('<select')
        ->toContain('aria-label="Role"')
        ->toContain('aria-required="true"');
});

test('nativeOnMobile() follows the field mobile breakpoint', function () {
    expect(renderSelect(Select::make('role')->options(['a' => 'A'])->nativeOnMobile()->mobileBreakpoint('lg')))
        ->toContain('class="relative max-lg:hidden"')
        ->toContain('<div class="hidden max-lg:block">');
});

test('a phone keeps the combobox when the native select would lose a feature', function () {
    $remote = Select::make('user')->getSearchResultsUsing(fn () => [])->nativeOnMobile();
    $create = Select::make('user')->options(['a' => 'A'])->createOptionForm([TextInput::make('name')])->nativeOnMobile();
    $edit = Select::make('user')->options(['a' => 'A'])->editOptionForm([TextInput::make('name')])->nativeOnMobile();
    $plain = Select::make('user')->options(['a' => 'A'])->searchable()->nativeOnMobile();

    expect($remote->isNativeOnMobile())->toBeFalse()
        ->and($create->isNativeOnMobile())->toBeFalse()
        ->and($edit->isNativeOnMobile())->toBeFalse()
        // A client-side search is only a convenience; the native list has every option.
        ->and($plain->isNativeOnMobile())->toBeTrue()
        ->and(Select::make('tags')->options(['a' => 'A'])->multiple()->nativeOnMobile()->isNativeOnMobile())->toBeTrue();
});

test('the global mobile native config reaches a select that never chose', function () {
    config(['wire-core.mobile.native' => true]);

    expect(Select::make('role')->options(['a' => 'A'])->isNativeOnMobile())->toBeTrue()
        ->and(Select::make('role')->options(['a' => 'A'])->native(false)->isNativeOnMobile())->toBeFalse();
});

test('disabled options reach the combobox, not only the native select', function () {
    // Regression: disabledOptions() reached the native <select> only, and the
    // combobox — the default — let a disabled option be picked.
    $html = renderSelect(Select::make('role')->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b']));

    expect($html)
        ->toContain('disabledValues: ')
        ->toContain(':disabled="$data.isOptionDisabled?.(row.value)"');
});

test('rendered options resolve a label only for a selection the list does not carry', function () {
    $calls = 0;
    $field = Select::make('role')
        ->options(['a' => 'A', 'b' => 'B'])
        ->getOptionLabelUsing(function ($value) use (&$calls) {
            $calls++;

            return 'Label '.$value;
        });

    expect($field->getRenderedOptions('a'))->toBe(['a' => 'A', 'b' => 'B'])
        ->and($field->getRenderedOptions(null))->toBe(['a' => 'A', 'b' => 'B'])
        ->and($field->getRenderedOptions(''))->toBe(['a' => 'A', 'b' => 'B'])
        ->and($calls)->toBe(0)
        // The list order is kept; the missing selection is appended, not prepended.
        ->and($field->getRenderedOptions('z'))->toBe(['a' => 'A', 'b' => 'B', 'z' => 'Label z'])
        ->and($calls)->toBe(1);
});

test('rendered options of a multiple select append only the missing values', function () {
    $field = Select::make('roles')
        ->multiple()
        ->options(['a' => 'A'])
        ->getOptionLabelsUsing(fn (array $values) => array_combine($values, array_map(fn ($v) => 'L'.$v, $values)));

    expect($field->getRenderedOptions(['a', 'x']))->toBe(['a' => 'A', 'x' => 'Lx'])
        ->and($field->getRenderedOptions(['a']))->toBe(['a' => 'A']);
});

test('touchOnMobile() renders the touch sheet and keeps remote search and create-option', function () {
    $remote = Select::make('user')->label('User')->getSearchResultsUsing(fn () => [])->touchOnMobile();

    // Unlike the browser's control, the touch sheet keeps what the combobox does.
    expect($remote->usesTouchOnMobile())->toBeTrue()
        ->and(renderSelect($remote))
        ->toContain('select-touch-sheet')
        ->toContain('remote: true');
});

test('a radio with a literal array of options is held to them too', function () {
    $rules = Radio::make('size')->options(['s' => 'S', 'm' => 'M'])->getValidationRules();

    expect(validator(['size' => 'xl'], ['size' => $rules])->passes())->toBeFalse()
        ->and(validator(['size' => 'm'], ['size' => $rules])->passes())->toBeTrue();
});
