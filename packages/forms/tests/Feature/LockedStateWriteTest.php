<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\Toggle;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * The state a save reads is the browser's. A field the user could not edit —
 * disabled, read-only, hidden, or inside a layout that is — must not be
 * written from it, whatever comes back: the record keeps its value (a new
 * record gets the field's own default). `$guarded` is no protection here, since
 * the save writes attributes one by one.
 */

class LswAccount extends Model
{
    protected $table = 'lsw_accounts';

    protected $guarded = ['role'];

    public $timestamps = false;

    public function notes(): HasMany
    {
        return $this->hasMany(LswNote::class, 'account_id');
    }
}

class LswNote extends Model
{
    protected $table = 'lsw_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class LswHost extends Component
{
    use WithForms;

    /** @var Closure(): array<int, mixed> */
    public static Closure $schema;

    public ?int $accountId = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->model(LswAccount::find($this->accountId) ?? LswAccount::class)
            ->statePath('data')
            ->schema((self::$schema)());
    }

    public function mount(): void
    {
        $account = LswAccount::find($this->accountId);

        $this->form->fill($account === null ? [] : [
            ...$account->attributesToArray(),
            'notes' => $account->notes->map(fn (LswNote $n): array => $n->only(['id', 'body']))->all(),
        ]);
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

beforeEach(function () {
    Schema::create('lsw_accounts', function (Blueprint $t) {
        $t->id();
        $t->string('name')->nullable();
        $t->string('role')->default('user');
        $t->boolean('is_company')->default(false);
        $t->string('vat')->nullable();
    });
    Schema::create('lsw_notes', function (Blueprint $t) {
        $t->id();
        $t->foreignId('account_id');
        $t->string('body');
    });
});

afterEach(function () {
    Schema::dropIfExists('lsw_notes');
    Schema::dropIfExists('lsw_accounts');
});

function lswAccount(array $attributes = []): LswAccount
{
    $account = new LswAccount;
    $account->forceFill(['name' => 'Ann', 'role' => 'user', ...$attributes])->save();

    return $account;
}

it('keeps the record value of a disabled field whatever the browser sends', function () {
    LswHost::$schema = fn (): array => [
        TextInput::make('name'),
        TextInput::make('role')->disabled(),
    ];

    $account = lswAccount();

    Livewire::test(LswHost::class, ['accountId' => $account->id])
        ->set('data.name', 'Bob')
        ->set('data.role', 'admin')
        ->call('save')
        ->assertHasNoErrors();

    expect($account->fresh()->name)->toBe('Bob')
        ->and($account->fresh()->role)->toBe('user');
});

it('keeps the record value of a read-only field', function () {
    LswHost::$schema = fn (): array => [TextInput::make('role')->readOnly()];

    $account = lswAccount();

    Livewire::test(LswHost::class, ['accountId' => $account->id])
        ->set('data.role', 'admin')
        ->call('save');

    expect($account->fresh()->role)->toBe('user');
});

it('writes the field default, not the browser value, for a disabled field on create', function () {
    LswHost::$schema = fn (): array => [
        TextInput::make('name'),
        TextInput::make('role')->default('member')->disabled(),
    ];

    Livewire::test(LswHost::class)
        ->set('data.name', 'New')
        ->set('data.role', 'admin')
        ->call('save')
        ->assertHasNoErrors();

    expect(LswAccount::first()->role)->toBe('member');
});

it('writes a disabled field the owner explicitly dehydrates', function () {
    LswHost::$schema = fn (): array => [TextInput::make('role')->disabled()->dehydrated()];

    $account = lswAccount();

    Livewire::test(LswHost::class, ['accountId' => $account->id])
        ->set('data.role', 'editor')
        ->call('save');

    expect($account->fresh()->role)->toBe('editor');
});

it('treats every field of a disabled section as disabled', function () {
    LswHost::$schema = fn (): array => [
        TextInput::make('name'),
        Section::make('Access')->disabled()->schema([TextInput::make('role')]),
    ];

    $account = lswAccount();

    $component = Livewire::test(LswHost::class, ['accountId' => $account->id])
        ->set('data.role', 'admin')
        ->call('save');

    expect($account->fresh()->role)->toBe('user')
        ->and($component->instance()->form->findComponentByStatePath('data.role')->isDisabled())->toBeTrue();
});

it('neither validates nor writes the fields of a hidden section', function () {
    LswHost::$schema = fn (): array => [
        Toggle::make('is_company'),
        Section::make('Company')->visibleWhen('is_company', true)->schema([
            TextInput::make('vat')->required(),
        ]),
    ];

    $account = lswAccount(['vat' => 'CZ123']);

    Livewire::test(LswHost::class, ['accountId' => $account->id])
        ->set('data.is_company', false)
        ->set('data.vat', 'forged')
        ->call('save')
        ->assertHasNoErrors();

    expect($account->fresh()->vat)->toBe('CZ123');
});

it('still validates and writes the fields of a section that is shown', function () {
    LswHost::$schema = fn (): array => [
        Toggle::make('is_company'),
        Section::make('Company')->visibleWhen('is_company', true)->schema([
            TextInput::make('vat')->required(),
        ]),
    ];

    $account = lswAccount();

    Livewire::test(LswHost::class, ['accountId' => $account->id])
        ->set('data.is_company', true)
        ->set('data.vat', '')
        ->call('save')
        ->assertHasErrors(['data.vat'])
        ->set('data.vat', 'CZ999')
        ->call('save')
        ->assertHasNoErrors();

    expect($account->fresh()->vat)->toBe('CZ999');
});

it('leaves the rows of a hidden relationship repeater alone', function () {
    LswHost::$schema = fn (): array => [
        Toggle::make('is_company'),
        Repeater::make('notes')->relationship('notes')->visibleWhen('is_company', true)->schema([
            TextInput::make('body'),
        ]),
    ];

    $account = lswAccount(['is_company' => true]);
    $account->notes()->create(['body' => 'keep me']);

    Livewire::test(LswHost::class, ['accountId' => $account->id])
        ->set('data.is_company', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($account->notes()->pluck('body')->all())->toBe(['keep me']);
});

it('leaves the rows of a disabled relationship repeater alone', function () {
    LswHost::$schema = fn (): array => [
        Repeater::make('notes')->relationship('notes')->disabled()->schema([
            TextInput::make('body'),
        ]),
    ];

    $account = lswAccount();
    $account->notes()->create(['body' => 'keep me']);

    Livewire::test(LswHost::class, ['accountId' => $account->id])
        ->set('data.notes', [['body' => 'forged']])
        ->call('save')
        ->assertHasNoErrors();

    expect($account->notes()->pluck('body')->all())->toBe(['keep me']);
});

it('still deletes every row of a shown repeater the user emptied', function () {
    LswHost::$schema = fn (): array => [
        Repeater::make('notes')->relationship('notes')->schema([TextInput::make('body')]),
    ];

    $account = lswAccount();
    $account->notes()->create(['body' => 'gone']);

    Livewire::test(LswHost::class, ['accountId' => $account->id])
        ->set('data.notes', [])
        ->call('save')
        ->assertHasNoErrors();

    expect($account->notes()->count())->toBe(0);
});

it('leaves a disabled field out of writableData', function () {
    LswHost::$schema = fn (): array => [
        TextInput::make('name'),
        TextInput::make('role')->disabled(),
        TextInput::make('vat')->hidden(),
    ];

    $form = Livewire::test(LswHost::class)->instance()->form;

    expect($form->writableData(['name' => 'A', 'role' => 'admin', 'vat' => 'x']))->toBe(['name' => 'A']);
});

it('disables the inputs of every row of a disabled repeater', function () {
    LswHost::$schema = fn (): array => [
        Repeater::make('notes')->relationship('notes')->disabled()->schema([TextInput::make('body')]),
    ];

    $account = lswAccount();
    $account->notes()->create(['body' => 'one']);

    $form = Livewire::test(LswHost::class, ['accountId' => $account->id])->instance()->form;

    expect($form->findComponentByStatePath('data.notes.0.body')->isDisabled())->toBeTrue();
});
