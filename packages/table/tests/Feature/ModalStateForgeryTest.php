<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * The modal state lives in the public tableState, which the browser writes. It
 * may write what a modal's fields and its close button bind to, and nothing
 * else: the halt's validation rules and its redirect, the action a frame runs
 * and the record it runs on are the server's, and a forged write to any of them
 * is refused before it lands.
 */
class MsfRow extends Model
{
    protected $table = 'msf_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class MsfHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(MsfRow::class)
            ->columns([TextColumn::make('name')])
            ->actions([
                Action::make('archive')
                    ->before(function (bool $confirmed, Action $action): void {
                        if (! $confirmed) {
                            $action->halt()
                                ->heading('Why?')
                                ->form([TextInput::make('reason')->required()])
                                ->redirectAfterConfirm('/done');
                        }
                    })
                    ->action(fn (MsfRow $record, array $data) => $record->update(['name' => 'archived:'.($data['reason'] ?? '')])),
                Action::make('rename')
                    ->form([TextInput::make('name')->required()])
                    ->action(fn (MsfRow $record, array $data) => $record->update(['name' => $data['name']])),
            ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    Schema::create('msf_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    MsfRow::insert([['id' => 1, 'name' => 'one'], ['id' => 2, 'name' => 'two']]);
});

afterEach(function () {
    Schema::dropIfExists('msf_rows');
});

function msfHalted(): Testable
{
    return Livewire::test(MsfHost::class)->call('executeTableAction', '1', 'archive')
        ->assertSet('tableState.modal.halt.show', true);
}

it('refuses a forged write to what the server decides about a halt', function (string $path, mixed $value) {
    expect(fn () => msfHalted()->set($path, $value))->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    'its validation rules' => ['tableState.modal.halt.config.formValidation', []],
    'its redirect' => ['tableState.modal.halt.context.redirectAfterConfirm', 'https://evil.example'],
    'the action it re-runs' => ['tableState.modal.halt.actionName', 'rename'],
    'the record it re-runs on' => ['tableState.modal.halt.recordKey', '2'],
    'the whole halt' => ['tableState.modal.halt', ['show' => true, 'actionName' => 'rename']],
    'the whole modal' => ['tableState.modal', []],
]);

it('refuses a forged write to an action frame', function (string $path, mixed $value) {
    $component = Livewire::test(MsfHost::class)->call('openActionModal', '1', 'rename');

    expect(fn () => $component->set($path, $value))->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    'the record it runs on' => ['tableState.modal.actions.0.recordKey', '2'],
    'the action it runs' => ['tableState.modal.actions.0.name', 'archive'],
    'what kind of action it is' => ['tableState.modal.actions.0.isHeaderAction', true],
    'a frame of its own' => ['tableState.modal.actions.1', ['name' => 'rename', 'recordKey' => '2']],
]);

it('still takes what a halt form and its close button write', function () {
    msfHalted()
        ->set('tableState.modal.halt.formData.reason', 'stale')
        ->call('submitHaltModal')
        ->assertRedirect('/done');

    expect(MsfRow::find(1)->name)->toBe('archived:stale');

    msfHalted()->set('tableState.modal.halt.show', false)->assertSet('tableState.modal.halt.show', false);
});

it('still takes what an action form and its close button write', function () {
    Livewire::test(MsfHost::class)
        ->call('openActionModal', '1', 'rename')
        ->set('tableState.modal.actions.0.data.name', 'renamed')
        ->call('submitActionModal');

    expect(MsfRow::find(1)->name)->toBe('renamed');

    Livewire::test(MsfHost::class)
        ->call('openActionModal', '1', 'rename')
        ->set('tableState.modal.open', false)
        ->assertSet('tableState.modal.open', false);
});

it('validates the halt form with the rules the server gave it', function () {
    msfHalted()
        ->set('tableState.modal.halt.formData.reason', '')
        ->call('submitHaltModal')
        ->assertHasErrors();

    expect(MsfRow::find(1)->name)->toBe('one');
});

it('refuses a forged write that replaces the whole table state', function () {
    // Livewire hands a whole-property write no nested path, and the hook's
    // signature refuses it before anything lands.
    $component = msfHalted();
    $state = $component->get('tableState');

    expect(fn () => $component->set('tableState', ['modal' => ['halt' => ['actionName' => 'rename']]] + (is_array($state) ? $state : [])))
        ->toThrow(TypeError::class);

    expect(MsfRow::find(2)->name)->toBe('two');
});

it('does not let the browser claim a halt was already confirmed', function () {
    // The confirmed pass skips the before() hooks; only submitHaltModal() may
    // start it, after the halt's own form has validated.
    Livewire::test(MsfHost::class)
        ->call('executeTableAction', '1', 'archive', true)
        ->assertSet('tableState.modal.halt.show', true);

    expect(MsfRow::find(1)->name)->toBe('one');
});
