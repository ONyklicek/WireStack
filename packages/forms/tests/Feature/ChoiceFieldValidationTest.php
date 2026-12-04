<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\BelongsToSelect;
use NyonCode\WireForms\Components\CheckboxList;
use NyonCode\WireForms\Components\MorphToSelect;
use NyonCode\WireForms\Components\MorphToSelect\Type;
use NyonCode\WireForms\Components\Radio;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Tags;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * Every choice field holds to the values it offers, on the server: options
 * from a closure, a remote search (through the label callbacks), a
 * relationship's scoped query, a closed tag list, a morph type's query — and
 * never a value the field renders disabled, unless the record already holds it.
 */

class CfvCompany extends Model
{
    protected $table = 'cfv_companies';

    protected $guarded = [];

    public $timestamps = false;
}

class CfvTag extends Model
{
    protected $table = 'cfv_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class CfvContact extends Model
{
    protected $table = 'cfv_contacts';

    protected $guarded = [];

    protected $casts = ['labels' => 'array', 'companies' => 'array'];

    public $timestamps = false;

    public function company(): BelongsTo
    {
        return $this->belongsTo(CfvCompany::class, 'company_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(CfvTag::class, 'cfv_contact_tag', 'contact_id', 'tag_id');
    }
}

class CfvHost extends Component
{
    use WithForms;

    /** @var Closure(): array<int, mixed> */
    public static Closure $schema;

    public static bool $withModel = true;

    public static int $calls = 0;

    public ?int $contactId = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        $form->statePath('data')->schema((self::$schema)());

        return self::$withModel ? $form->model(CfvContact::find($this->contactId) ?? CfvContact::class) : $form;
    }

    public function mount(): void
    {
        $this->form->fill(CfvContact::find($this->contactId)?->attributesToArray() ?? []);
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function check(): void
    {
        $this->form->validate();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

function cfvScoped(Builder $query): Builder
{
    return $query->where('tenant', 'mine');
}

beforeEach(function () {
    CfvHost::$withModel = true;
    CfvHost::$calls = 0;

    Schema::create('cfv_companies', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('tenant');
        $t->boolean('vip')->default(false);
    });
    Schema::create('cfv_tags', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('tenant')->default('mine');
    });
    Schema::create('cfv_contacts', function (Blueprint $t) {
        $t->id();
        $t->foreignId('company_id')->nullable();
        $t->string('status')->nullable();
        $t->string('active')->nullable();
        $t->json('labels')->nullable();
        $t->json('companies')->nullable();
        $t->string('target_type')->nullable();
        $t->unsignedBigInteger('target_id')->nullable();
    });
    Schema::create('cfv_contact_tag', function (Blueprint $t) {
        $t->foreignId('contact_id');
        $t->foreignId('tag_id');
    });

    CfvCompany::create(['name' => 'Mine', 'tenant' => 'mine']);
    CfvCompany::create(['name' => 'Theirs', 'tenant' => 'theirs']);
    CfvCompany::create(['name' => 'Mine VIP', 'tenant' => 'mine', 'vip' => true]);
});

afterEach(function () {
    Schema::dropIfExists('cfv_contact_tag');
    Schema::dropIfExists('cfv_contacts');
    Schema::dropIfExists('cfv_tags');
    Schema::dropIfExists('cfv_companies');
});

// ─── A1: options from a closure ───────────────────────────────────

it('refuses a value outside options a closure returns', function (Closure $field, mixed $forged, mixed $valid) {
    CfvHost::$schema = fn (): array => [$field()];

    Livewire::test(CfvHost::class)
        ->set('data.status', $forged)
        ->call('save')
        ->assertHasErrors(['data.status'])
        ->set('data.status', $valid)
        ->call('save')
        ->assertHasNoErrors();
})->with([
    'select' => [fn () => Select::make('status')->options(fn (): array => ['open' => 'Open', 'closed' => 'Closed']), 'forged', 'open'],
    'radio' => [fn () => Radio::make('status')->options(fn (): array => ['open' => 'Open']), 'forged', 'open'],
    'boolean select' => [fn () => Select::make('status')->boolean(), '2', '1'],
    'boolean radio' => [fn () => Radio::make('status')->boolean(), 'maybe', '0'],
]);

it('refuses a single value forged into a list field', function (Closure $field) {
    // A list field's item rules sit at `labels.*`, and Laravel expands that to
    // nothing for a scalar: without a rule on the field's own key, a forged
    // "a" passed and was stored where the column expects a list.
    CfvHost::$schema = fn (): array => [$field()];

    Livewire::test(CfvHost::class)
        ->set('data.labels', 'a')
        ->call('save')
        ->assertHasErrors(['data.labels']);

    expect(CfvContact::count())->toBe(0);
})->with([
    'checkbox list' => [fn () => CheckboxList::make('labels')->options(['a' => 'A', 'b' => 'B'])],
    'multiple select without limits' => [fn () => Select::make('labels')->multiple()->options(['a' => 'A', 'b' => 'B'])],
    'multiple select from a closure' => [fn () => Select::make('labels')->multiple()->options(fn (): array => ['a' => 'A'])],
    'checkbox list that takes any value' => [fn () => CheckboxList::make('labels')->options(['a' => 'A'])->allowAnyValue()],
]);

it('still takes an empty list field when it is optional', function () {
    CfvHost::$schema = fn (): array => [CheckboxList::make('labels')->options(['a' => 'A'])];

    Livewire::test(CfvHost::class)
        ->set('data.labels', [])
        ->call('save')
        ->assertHasNoErrors();
});

it('evaluates closure options against the live state of the form', function () {
    CfvHost::$schema = fn (): array => [
        TextInput::make('active'),
        Select::make('status')->options(fn (callable $get): array => $get('active') === 'yes' ? ['on' => 'On'] : ['off' => 'Off']),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.active', 'yes')
        ->set('data.status', 'off')
        ->call('save')
        ->assertHasErrors(['data.status'])
        ->set('data.status', 'on')
        ->call('save')
        ->assertHasNoErrors();
});

it('checks every item of a list field whose options come from a closure', function () {
    CfvHost::$schema = fn (): array => [CheckboxList::make('labels')->options(fn (): array => ['a' => 'A', 'b' => 'B'])];

    Livewire::test(CfvHost::class)
        ->set('data.labels', ['a', 'z'])
        ->call('save')
        ->assertHasErrors(['data.labels.1'])
        ->set('data.labels', ['a', 'b'])
        ->call('save')
        ->assertHasNoErrors();
});

it('accepts anything once the owner opts out with allowAnyValue()', function () {
    CfvHost::$schema = fn (): array => [Select::make('status')->options(fn (): array => ['open' => 'Open'])->allowAnyValue()];

    Livewire::test(CfvHost::class)
        ->set('data.status', 'free text')
        ->call('save')
        ->assertHasNoErrors();
});

// ─── A2: remote search and create-option ──────────────────────────

it('accepts a remote value only when its label resolves', function () {
    CfvHost::$schema = fn (): array => [
        Select::make('status')
            ->getSearchResultsUsing(fn (string $search): array => ['open' => 'Open'])
            ->getOptionLabelUsing(fn (string $value): ?string => $value === 'open' ? 'Open' : null),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.status', 'forged')
        ->call('save')
        ->assertHasErrors(['data.status'])
        ->set('data.status', 'open')
        ->call('save')
        ->assertHasNoErrors();
});

it('accepts the items of a multiple remote select only when the labels callback knows them', function () {
    CfvHost::$schema = fn (): array => [
        Select::make('labels')->multiple()
            ->getSearchResultsUsing(fn (): array => [])
            ->getOptionLabelsUsing(fn (array $values): array => array_intersect_key(['a' => 'A', 'b' => 'B'], array_flip($values))),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.labels', ['a', 'forged'])
        ->call('save')
        ->assertHasErrors(['data.labels.1'])
        ->set('data.labels', ['a', 'b'])
        ->call('save')
        ->assertHasNoErrors();
});

it('refuses a remote value it cannot verify, unless the owner opts out', function (bool $optOut) {
    CfvHost::$schema = fn (): array => [
        Select::make('status')->getSearchResultsUsing(fn (): array => ['open' => 'Open'])->allowAnyValue($optOut),
    ];

    $test = Livewire::test(CfvHost::class)->set('data.status', 'anything')->call('save');

    $optOut ? $test->assertHasNoErrors() : $test->assertHasErrors(['data.status']);
})->with(['checked' => false, 'opted out' => true]);

it('accepts a value created through the create-option modal', function () {
    CfvHost::$schema = fn (): array => [
        Select::make('status')->options(['open' => 'Open'])
            ->createOptionForm([TextInput::make('name')])
            ->createOptionUsing(fn (array $data): string => 'new-'.$data['name']),
    ];

    Livewire::test(CfvHost::class)
        ->call('mountCreateOption', 'data.status')
        ->set('createOptionFormData.name', 'x')
        ->call('createSelectOption')
        ->assertSet('data.status', 'new-x')
        ->call('save')
        ->assertHasNoErrors()
        ->set('data.status', 'new-forged')
        ->call('save')
        ->assertHasErrors(['data.status']);
});

it('cannot be told by the browser which values it created', function () {
    CfvHost::$schema = fn (): array => [
        Select::make('status')->options(['open' => 'Open'])
            ->createOptionForm([TextInput::make('name')])
            ->createOptionUsing(fn (array $data): string => $data['name']),
    ];

    expect(fn () => Livewire::test(CfvHost::class)->set('createdSelectOptions', ['data.status' => ['forged']]))
        ->toThrow(Exception::class);
});

// ─── A3: relationship select scope ────────────────────────────────

it('checks the scoped relationship whatever the options or search are', function (Closure $field) {
    CfvHost::$schema = fn (): array => [$field()];

    Livewire::test(CfvHost::class)
        ->set('data.company_id', 2)
        ->call('save')
        ->assertHasErrors(['data.company_id'])
        ->set('data.company_id', 1)
        ->call('save')
        ->assertHasNoErrors();
})->with([
    'literal options' => fn () => BelongsToSelect::make('company_id')->relationship('company', 'name')
        ->modifyOptionsQueryUsing(cfvScoped(...))->options([1 => 'Mine', 2 => 'Theirs']),
    'closure options' => fn () => BelongsToSelect::make('company_id')->relationship('company', 'name')
        ->modifyOptionsQueryUsing(cfvScoped(...))->options(fn (): array => [1 => 'Mine', 2 => 'Theirs']),
    'custom search' => fn () => BelongsToSelect::make('company_id')->relationship('company', 'name')
        ->modifyOptionsQueryUsing(cfvScoped(...))
        ->getSearchResultsUsing(fn (): array => [1 => 'Mine', 2 => 'Theirs']),
]);

it('falls back to the label callback when no related model resolves', function () {
    CfvHost::$withModel = false;
    CfvHost::$schema = fn (): array => [
        BelongsToSelect::make('company_id')->relationship('company', 'name')
            ->getSearchResultsUsing(fn (): array => [])
            ->getOptionLabelUsing(fn ($value): ?string => CfvCompany::where('tenant', 'mine')->find($value)?->name),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.company_id', 2)
        ->call('check')
        ->assertHasErrors(['data.company_id'])
        ->set('data.company_id', 1)
        ->call('check')
        ->assertHasNoErrors();
});

// ─── A4: disabled options ─────────────────────────────────────────

it('refuses a disabled option', function (Closure $field, string $key, mixed $forged) {
    CfvHost::$schema = fn (): array => [$field()];

    Livewire::test(CfvHost::class)
        ->set("data.{$key}", $forged)
        ->call('save')
        ->assertHasErrors();

    expect(CfvContact::count())->toBe(0);
})->with([
    'select' => [fn () => Select::make('status')->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b']), 'status', 'b'],
    'select from closure' => [fn () => Select::make('status')->options(fn (): array => ['a' => 'A', 'b' => 'B'])->disabledOptions(fn (): array => ['b']), 'status', 'b'],
    'radio' => [fn () => Radio::make('status')->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b']), 'status', 'b'],
    'checkbox list' => [fn () => CheckboxList::make('labels')->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b']), 'labels', ['a', 'b']],
    'multiple select' => [fn () => Select::make('labels')->multiple()->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b']), 'labels', ['b']],
]);

it('keeps a disabled option the record already holds', function () {
    $contact = CfvContact::create(['status' => 'b', 'labels' => ['b']]);

    CfvHost::$schema = fn (): array => [
        Select::make('status')->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b']),
        CheckboxList::make('labels')->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b']),
    ];

    Livewire::test(CfvHost::class, ['contactId' => $contact->id])
        ->set('data.labels', ['a', 'b'])
        ->call('save')
        ->assertHasNoErrors();

    expect($contact->fresh()->labels)->toBe(['a', 'b']);
});

// ─── A5: tags ─────────────────────────────────────────────────────

it('holds a column tags field to its suggestions, limits, duplicates and length', function (array $tags) {
    CfvHost::$schema = fn (): array => [
        Tags::make('labels')->suggestions(['php', 'go', 'rust', 'js'])->allowNew(false)->minItems(1)->maxItems(3),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.labels', $tags)
        ->call('save')
        ->assertHasErrors();

    expect(CfvContact::count())->toBe(0);
})->with([
    'not suggested' => [['php', 'cobol']],
    'too many' => [['php', 'go', 'rust', 'js']],
    'too few' => [[]],
    'duplicate' => [['php', 'php']],
    'not a string' => [[['php']]],
]);

it('refuses an overlong tag even when new ones are allowed', function () {
    CfvHost::$schema = fn (): array => [Tags::make('labels')];

    Livewire::test(CfvHost::class)
        ->set('data.labels', [str_repeat('x', 300)])
        ->call('save')
        ->assertHasErrors(['data.labels.0'])
        ->set('data.labels', ['fine'])
        ->call('save')
        ->assertHasNoErrors();
});

it('holds a closed relationship tags field to its scoped rows and attaches only those', function () {
    CfvTag::create(['name' => 'php', 'tenant' => 'mine']);
    CfvTag::create(['name' => 'secret', 'tenant' => 'theirs']);

    CfvHost::$schema = fn (): array => [
        Tags::make('tags')->relationship('tags', 'name')->allowNew(false)->modifyOptionsQueryUsing(cfvScoped(...)),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.tags', ['php', 'secret'])
        ->call('save')
        ->assertHasErrors(['data.tags.1'])
        ->set('data.tags', ['php'])
        ->call('save')
        ->assertHasNoErrors();

    expect(CfvContact::first()->tags->pluck('name')->all())->toBe(['php']);
});

it('attaches no row outside the scope when new tags are allowed', function () {
    CfvTag::create(['name' => 'secret', 'tenant' => 'theirs']);

    CfvHost::$schema = fn (): array => [
        Tags::make('tags')->relationship('tags', 'name')->modifyOptionsQueryUsing(cfvScoped(...)),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.tags', ['secret'])
        ->call('save')
        ->assertHasNoErrors();

    $attached = CfvContact::first()->tags;

    expect($attached)->toHaveCount(1)
        ->and($attached->first()->tenant)->toBe('mine');
});

// ─── A6: morph-to select validates as a rule ─────────────────────

it('validates a morph-to pair in the form rules, before any save', function () {
    CfvHost::$schema = fn (): array => [
        MorphToSelect::make('target')->types([
            Type::make(CfvCompany::class)->titleAttribute('name')->modifyOptionsQueryUsing(cfvScoped(...)),
        ]),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.target_type', CfvTag::class)
        ->set('data.target_id', 1)
        ->call('check')
        ->assertHasErrors(['data.target_type'])
        ->set('data.target_type', CfvCompany::class)
        ->set('data.target_id', 2)
        ->call('check')
        ->assertHasErrors(['data.target_id'])
        ->set('data.target_id', 1)
        ->call('check')
        ->assertHasNoErrors();
});

// ─── B7: edit-option endpoint ─────────────────────────────────────

it('opens and saves no edit-option modal for a value the select does not offer', function () {
    CfvHost::$schema = fn (): array => [
        Select::make('status')->options(['a' => 'A'])
            ->editOptionForm([TextInput::make('name')])
            ->fillEditOptionUsing(function (): array {
                CfvHost::$calls++;

                return ['name' => 'x'];
            })
            ->updateOptionUsing(function (): void {
                CfvHost::$calls++;
            }),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.status', 'forged')
        ->call('mountEditOption', 'data.status')
        ->assertSet('mountedEditOptionSelect', null)
        ->set('mountedEditOptionSelect', 'data.status')
        ->call('updateSelectOption');

    expect(CfvHost::$calls)->toBe(0);
});

it('hands the update callback only the declared, editable fields', function () {
    $received = null;

    CfvHost::$schema = function () use (&$received): array {
        return [
            Select::make('status')->options(['a' => 'A'])
                ->editOptionForm([TextInput::make('name'), TextInput::make('tenant')->disabled()])
                ->fillEditOptionUsing(fn (): array => ['name' => 'A', 'tenant' => 'mine'])
                ->updateOptionUsing(function (array $data) use (&$received): void {
                    $received = $data;
                }),
        ];
    };

    Livewire::test(CfvHost::class)
        ->set('data.status', 'a')
        ->call('mountEditOption', 'data.status')
        ->set('editOptionFormData.tenant', 'theirs')
        ->set('editOptionFormData.vip', true)
        ->call('updateSelectOption');

    expect($received)->toBe(['name' => 'A']);
});

// ─── B8 / B9: search endpoint ─────────────────────────────────────

it('keeps a scope ending in orWhere() closed around the search term', function () {
    CfvHost::$schema = fn (): array => [
        BelongsToSelect::make('company_id')->relationship('company', 'name')->searchable()
            ->modifyOptionsQueryUsing(fn (Builder $query): Builder => $query->where('tenant', 'mine')->orWhere('vip', true)),
    ];

    $results = Livewire::test(CfvHost::class)->instance()->searchSelectOptions('data.company_id', 'Theirs');

    expect($results)->toBe([]);
});

it('answers no search for a select that does not search the server', function () {
    CfvHost::$schema = fn (): array => [
        BelongsToSelect::make('company_id')->relationship('company', 'name')->searchable()->preload(),
    ];

    expect(Livewire::test(CfvHost::class)->instance()->searchSelectOptions('data.company_id', ''))->toBe([]);
});

// ─── C10: item limits on a multiple select ────────────────────────

it('enforces the item limits of a multiple select', function () {
    CfvHost::$schema = fn (): array => [
        Select::make('labels')->multiple()->options(['a' => 'A', 'b' => 'B', 'c' => 'C'])->minItems(1)->maxItems(2),
    ];

    Livewire::test(CfvHost::class)
        ->set('data.labels', ['a', 'b', 'c'])
        ->call('save')
        ->assertHasErrors(['data.labels'])
        ->set('data.labels', [])
        ->call('save')
        ->assertHasErrors(['data.labels'])
        ->set('data.labels', ['a', 'b'])
        ->call('save')
        ->assertHasNoErrors();
});

// ─── Rendering ────────────────────────────────────────────────────

it('renders a disabled option disabled, and a description under its option', function () {
    CfvHost::$schema = fn (): array => [
        Radio::make('status')->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b'])->descriptions(['a' => 'First']),
        Radio::make('active')->buttons()->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b']),
        CheckboxList::make('labels')->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b'])->descriptions(['a' => 'Ticked']),
        CheckboxList::make('companies')->segmented()->options(['a' => 'A', 'b' => 'B'])->disabledOptions(['b']),
    ];

    $html = (string) preg_replace('/\s+/', ' ', Livewire::test(CfvHost::class)->html());

    foreach (['form-radio-data.status-b', 'form-radio-data.active-b', 'form-checklist-data.labels-b', 'form-checklist-data.companies-b'] as $testId) {
        expect($html)->toMatch('/data-testid="'.preg_quote($testId, '/').'"[^>]*disabled/');
    }

    foreach (['form-radio-data.status-a', 'form-checklist-data.labels-a'] as $testId) {
        expect($html)->not->toMatch('/data-testid="'.preg_quote($testId, '/').'"[^>]*disabled/');
    }

    expect($html)->toContain('First')
        ->toContain('Ticked')
        ->toMatch('/disabled: [^,]*b/');
});

it('shows the error of either half of a morph-to pair', function () {
    CfvHost::$schema = fn (): array => [
        MorphToSelect::make('target')->types([Type::make(CfvCompany::class)->titleAttribute('name')]),
    ];

    $test = Livewire::test(CfvHost::class)
        ->set('data.target_type', CfvTag::class)
        ->call('check');

    $test->assertSee($test->errors()->first('data.target_type'));
});

// ─── Direct checks ────────────────────────────────────────────────

it('asks a relationship select for a key, a disabled option and its own list before the scope', function () {
    $field = BelongsToSelect::make('company_id')->relationship('company', 'name')
        ->record(new CfvContact)
        ->options([1 => 'Mine', 3 => 'Mine VIP'])
        ->disabledOptions([3]);

    expect($field->offersOption(['1']))->toBeFalse()
        ->and($field->offersOption(3))->toBeFalse()
        ->and($field->offersOption(2))->toBeFalse()
        ->and($field->offersOption(1))->toBeTrue();
});

it('still refuses an undeclared type or an unscoped record when the save checks the pair itself', function () {
    $field = MorphToSelect::make('target')->types([
        Type::make(CfvCompany::class)->titleAttribute('name')->modifyOptionsQueryUsing(cfvScoped(...)),
    ]);

    expect(fn () => $field->columnsFromState(['target_type' => CfvTag::class, 'target_id' => 1]))
        ->toThrow(ValidationException::class)
        ->and(fn () => $field->columnsFromState(['target_type' => CfvCompany::class, 'target_id' => 2]))
        ->toThrow(ValidationException::class)
        ->and($field->columnsFromState(['target_type' => CfvCompany::class, 'target_id' => 1]))
        ->toBe(['target_type' => CfvCompany::class, 'target_id' => 1])
        ->and($field->getTypes()[0]->hasOption(null))->toBeFalse();
});
