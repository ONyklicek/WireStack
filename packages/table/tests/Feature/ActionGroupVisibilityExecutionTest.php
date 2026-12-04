<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * A group's visible()/hidden() is inherited by what it holds — at render and at
 * execution. An action in a hidden group must not run from a forged click, the
 * modal or the testing macro, whichever way the browser calls it.
 */

class AgvRow extends Model
{
    protected $table = 'agv_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class AgvComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        $write = fn (string $value) => fn (AgvRow $record) => $record->update(['name' => $value]);

        return $table
            ->model(AgvRow::class)
            ->paginated(false)
            ->columns([TextColumn::make('name')])
            ->actions([
                ActionGroup::make([
                    Action::make('inHidden')->action($write('ran-hidden')),
                    Action::make('modalInHidden')
                        ->form([TextInput::make('note')])
                        ->action(fn (AgvRow $record, array $data) => $record->update(['name' => 'ran-modal'])),
                ])->hidden(),
                ActionGroup::make([
                    Action::make('perRecord')->action($write('ran-per-record')),
                ])->hidden(fn (AgvRow $record) => $record->name === 'Locked'),
                ActionGroup::make([
                    ActionGroup::make([
                        Action::make('nested')->action($write('ran-nested')),
                    ]),
                    Action::make('beside')->action($write('ran-beside')),
                ])->visible(false),
                ActionGroup::make([
                    Action::make('open')->action($write('ran-open')),
                ]),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('agv_rows', function (Blueprint $table) {
        $table->id();
        $table->string('name')->nullable();
    });
    AgvRow::insert([['id' => 1, 'name' => 'Alpha'], ['id' => 2, 'name' => 'Locked']]);
});

afterEach(fn () => Schema::dropIfExists('agv_rows'));

it('refuses a row action in a hidden group on the direct path', function () {
    Livewire::test(AgvComponent::class)->call('executeTableAction', '1', 'inHidden');

    expect(AgvRow::find(1)->name)->toBe('Alpha');
});

it('refuses a row action in a hidden group on the modal path', function () {
    $component = Livewire::test(AgvComponent::class)->call('openActionModal', '1', 'modalInHidden');

    expect($component->get('tableState.modal.actions'))->toBeEmpty();

    $component->call('submitActionModal');

    expect(AgvRow::find(1)->name)->toBe('Alpha');
});

it('refuses a row action in a hidden group through the testing macro', function () {
    Livewire::test(AgvComponent::class)->callTableAction('inHidden', AgvRow::find(1));
    Livewire::test(AgvComponent::class)->callTableAction('modalInHidden', AgvRow::find(1), ['note' => 'x']);

    expect(AgvRow::find(1)->name)->toBe('Alpha');
});

it('refuses a row action in a group hidden for that record only', function () {
    Livewire::test(AgvComponent::class)
        ->call('executeTableAction', '2', 'perRecord')
        ->callTableAction('perRecord', AgvRow::find(2));

    expect(AgvRow::find(2)->name)->toBe('Locked');

    Livewire::test(AgvComponent::class)->call('executeTableAction', '1', 'perRecord');

    expect(AgvRow::find(1)->name)->toBe('ran-per-record');
});

it('refuses an action inside a nested group of a hidden group', function () {
    Livewire::test(AgvComponent::class)
        ->call('executeTableAction', '1', 'nested')
        ->call('executeTableAction', '1', 'beside');

    expect(AgvRow::find(1)->name)->toBe('Alpha');
});

it('still runs an action in a visible group, and draws no hidden group', function () {
    $component = Livewire::test(AgvComponent::class);

    expect($component->html())->not->toContain('inHidden')
        ->and($component->html())->not->toContain("'nested'");

    $component->call('executeTableAction', '1', 'open');

    expect(AgvRow::find(1)->name)->toBe('ran-open');
});
