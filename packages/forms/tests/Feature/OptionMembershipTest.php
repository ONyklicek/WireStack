<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\BelongsToSelect;
use NyonCode\WireForms\Components\CheckboxList;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A choice field's value comes back from the browser and must be one the
 * field offers. For a relationship select that is a row its (scoped) options
 * query returns — whether it ships the list or searches the server — and the
 * option modals reach only such a row. A list field checks every item.
 */

class OmCompany extends Model
{
    protected $table = 'om_companies';

    protected $guarded = [];

    public $timestamps = false;
}

class OmContact extends Model
{
    protected $table = 'om_contacts';

    protected $guarded = [];

    protected $casts = ['tags' => 'array', 'companies' => 'array'];

    public $timestamps = false;

    public function company(): BelongsTo
    {
        return $this->belongsTo(OmCompany::class, 'company_id');
    }
}

class OmHost extends Component
{
    use WithForms;

    /** @var Closure(): array<int, mixed> */
    public static Closure $schema;

    public static int $calls = 0;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form->model(OmContact::class)->statePath('data')->schema((self::$schema)());
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

function omCompanySelect(string $name = 'company_id'): BelongsToSelect
{
    return BelongsToSelect::make($name)
        ->relationship('company', 'name')
        ->modifyOptionsQueryUsing(fn (Builder $query): Builder => $query->where('tenant', 'mine'));
}

beforeEach(function () {
    Schema::create('om_companies', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('tenant');
        $t->boolean('vip')->default(false);
    });
    Schema::create('om_contacts', function (Blueprint $t) {
        $t->id();
        $t->foreignId('company_id')->nullable();
        $t->json('tags')->nullable();
        $t->json('companies')->nullable();
    });

    OmCompany::create(['name' => 'Mine', 'tenant' => 'mine']);
    OmCompany::create(['name' => 'Theirs', 'tenant' => 'theirs']);
});

afterEach(function () {
    Schema::dropIfExists('om_contacts');
    Schema::dropIfExists('om_companies');
});

// ─── BelongsToSelect membership ───────────────────────────────────

it('refuses a related row outside the scoped options, listed or searched', function (bool $remote) {
    OmHost::$schema = fn (): array => [$remote ? omCompanySelect()->searchable() : omCompanySelect()];

    Livewire::test(OmHost::class)
        ->set('data.company_id', 2)
        ->call('save')
        ->assertHasErrors(['data.company_id']);

    expect(OmContact::count())->toBe(0);
})->with(['listed' => false, 'remote' => true]);

it('accepts a related row inside the scope, and an empty value', function () {
    OmHost::$schema = fn (): array => [omCompanySelect()->searchable()];

    Livewire::test(OmHost::class)
        ->set('data.company_id', 1)
        ->call('save')
        ->assertHasNoErrors()
        ->set('data.company_id', null)
        ->call('save')
        ->assertHasNoErrors();

    expect(OmContact::pluck('company_id')->all())->toBe([1, null]);
});

it('checks every item of a multiple relationship select', function () {
    OmHost::$schema = fn (): array => [omCompanySelect('companies')->searchable()->multiple()];

    Livewire::test(OmHost::class)
        ->set('data.companies', [1, 2])
        ->call('save')
        ->assertHasErrors(['data.companies.1'])
        ->set('data.companies', [1])
        ->call('save')
        ->assertHasNoErrors();
});

// ─── Option modals ────────────────────────────────────────────────

it('opens no edit-option modal on a row outside the scope', function () {
    OmHost::$schema = fn (): array => [omCompanySelect()->editOptionForm([TextInput::make('name')])];

    Livewire::test(OmHost::class)
        ->set('data.company_id', 2)
        ->call('mountEditOption', 'data.company_id')
        ->assertSet('editOptionFormData', [])
        ->set('editOptionFormData.name', 'Hijacked')
        ->set('mountedEditOptionSelect', 'data.company_id')
        ->call('updateSelectOption');

    expect(OmCompany::find(2)->name)->toBe('Theirs');
});

it('runs no updateOptionUsing callback for a row outside the scope', function () {
    OmHost::$calls = 0;

    OmHost::$schema = fn (): array => [
        omCompanySelect()->editOptionForm([TextInput::make('name')])
            ->updateOptionUsing(function (): void {
                OmHost::$calls++;
            }),
    ];

    Livewire::test(OmHost::class)
        ->set('data.company_id', 2)
        ->set('mountedEditOptionSelect', 'data.company_id')
        ->call('updateSelectOption')
        ->set('data.company_id', 1)
        ->set('mountedEditOptionSelect', 'data.company_id')
        ->call('updateSelectOption');

    expect(OmHost::$calls)->toBe(1);
});

it('still edits a row inside the scope', function () {
    OmHost::$schema = fn (): array => [omCompanySelect()->editOptionForm([TextInput::make('name')])];

    Livewire::test(OmHost::class)
        ->set('data.company_id', 1)
        ->call('mountEditOption', 'data.company_id')
        ->assertSet('editOptionFormData.name', 'Mine')
        ->set('editOptionFormData.name', 'Renamed')
        ->call('updateSelectOption');

    expect(OmCompany::find(1)->name)->toBe('Renamed');
});

it('creates an option from the fields its form declares, not from extra keys', function () {
    OmHost::$schema = fn (): array => [
        omCompanySelect()->createOptionForm([TextInput::make('name'), TextInput::make('tenant')->default('mine')->disabled()]),
    ];

    Livewire::test(OmHost::class)
        ->call('mountCreateOption', 'data.company_id')
        ->set('createOptionFormData.name', 'Fresh')
        ->set('createOptionFormData.tenant', 'theirs')
        ->set('createOptionFormData.vip', true)
        ->call('createSelectOption');

    $created = OmCompany::where('name', 'Fresh')->first();

    expect($created->tenant)->toBe('mine')
        ->and((bool) $created->vip)->toBeFalse();
});

// ─── List fields check every item ─────────────────────────────────

it('refuses an item outside the options of a list field', function (Closure $field) {
    OmHost::$schema = fn (): array => [$field()];

    Livewire::test(OmHost::class)
        ->set('data.tags', ['a', 'forged'])
        ->call('save')
        ->assertHasErrors(['data.tags.1'])
        ->set('data.tags', ['a', 'b'])
        ->call('save')
        ->assertHasNoErrors();
})->with([
    'checkbox list' => fn () => CheckboxList::make('tags')->options(['a' => 'A', 'b' => 'B']),
    'grouped checkbox list' => fn () => CheckboxList::make('tags')->grouped()->groups(['G' => ['a' => 'A', 'b' => 'B']]),
    'multiple select' => fn () => Select::make('tags')->multiple()->options(['a' => 'A', 'b' => 'B']),
]);

it('takes an item beyond the options of a remote list field only when the owner allows any value', function (bool $any) {
    OmHost::$schema = fn (): array => [
        Select::make('tags')->multiple()->searchable()->getSearchResultsUsing(fn (): array => ['x' => 'X'])->allowAnyValue($any),
    ];

    $test = Livewire::test(OmHost::class)
        ->set('data.tags', ['anything'])
        ->call('save');

    $any ? $test->assertHasNoErrors() : $test->assertHasErrors(['data.tags.0']);
})->with(['unverifiable' => false, 'allowed' => true]);

// ─── Queries ──────────────────────────────────────────────────────

it('queries the relationship options once per request and the labels of a multiple remote select at once', function () {
    $field = omCompanySelect()->preload()->record(new OmContact);

    DB::enableQueryLog();

    $field->getOptions();
    $field->getOptions();
    $field->getValidationRules();

    expect(DB::getQueryLog())->toHaveCount(1);

    $remote = omCompanySelect()->searchable()->multiple()->record(new OmContact);

    DB::flushQueryLog();

    expect($remote->getOptionLabels([1, 2]))->toBe([1 => 'Mine'])
        ->and(DB::getQueryLog())->toHaveCount(1);
});

it('requires a related row of a required remote select, and refuses a list for a single one', function () {
    OmHost::$schema = fn (): array => [omCompanySelect()->searchable()->required()];

    Livewire::test(OmHost::class)
        ->set('data.company_id', [1])
        ->call('save')
        ->assertHasErrors(['data.company_id'])
        ->set('data.company_id', 2)
        ->call('save')
        ->assertHasErrors(['data.company_id'])
        ->set('data.company_id', 1)
        ->call('save')
        ->assertHasNoErrors();
});

it('leaves the labels of a select with its own label callback to that callback', function () {
    $field = omCompanySelect()->searchable()->multiple()->record(new OmContact)
        ->getOptionLabelsUsing(fn (array $values): array => array_fill_keys($values, 'custom'));

    expect($field->getOptionLabels([1, 2]))->toBe([1 => 'custom', 2 => 'custom']);
});
