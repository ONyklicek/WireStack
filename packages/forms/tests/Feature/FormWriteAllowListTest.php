<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * What a form save may write: the fields the form declares, and nothing the
 * browser adds — whatever the model's $fillable / $guarded say. The schema is
 * the allow-list; mass-assignment protection guards a different door (a request
 * array handed to fill()), and a form never hands the request to the model.
 */

/** No $fillable, so Laravel's default `$guarded = ['*']` — fill() would drop everything. */
class FwaAccount extends Model
{
    protected $table = 'fwa_accounts';

    public $timestamps = false;
}

class FwaHost extends Component
{
    use WithForms;

    public int $accountId;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->model(FwaAccount::query()->findOrFail($this->accountId))
            ->statePath('data')
            ->schema([TextInput::make('name')->required()]);
    }

    public function mount(): void
    {
        $this->form->fill(['name' => FwaAccount::query()->findOrFail($this->accountId)->name]);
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
    Schema::create('fwa_accounts', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->boolean('is_admin')->default(false);
    });

    FwaAccount::query()->insert(['id' => 1, 'name' => 'Eva', 'is_admin' => false]);
});

afterEach(fn () => Schema::dropIfExists('fwa_accounts'));

it('writes a declared field the model does not list as fillable', function () {
    Livewire::test(FwaHost::class, ['accountId' => 1])
        ->set('data.name', 'Eva Nová')
        ->call('save')
        ->assertHasNoErrors();

    expect(FwaAccount::query()->find(1)->name)->toBe('Eva Nová');
});

it('never writes a key the browser added to the form state', function () {
    Livewire::test(FwaHost::class, ['accountId' => 1])
        ->set('data.name', 'Eva')
        ->set('data.is_admin', true)
        ->call('save')
        ->assertHasNoErrors();

    expect((bool) FwaAccount::query()->find(1)->is_admin)->toBeFalse();
});

it('writes what the application\'s own mutateDataBeforeSave() adds', function () {
    $account = FwaAccount::query()->findOrFail(1);

    Form::make()
        ->model($account)
        ->schema([TextInput::make('name')])
        ->mutateDataBeforeSave(fn (array $data): array => [...$data, 'is_admin' => true])
        ->fill(['name' => 'Eva'])
        ->save();

    expect((bool) $account->fresh()->is_admin)->toBeTrue();
});
