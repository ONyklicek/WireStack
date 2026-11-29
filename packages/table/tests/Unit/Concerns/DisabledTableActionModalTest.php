<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

class DtamUser extends Model
{
    protected $table = 'dtam_users';

    protected $guarded = [];

    public $timestamps = false;
}

class DtamComponent extends Component
{
    use WithTable;

    public bool $locked = true;

    public function table(Table $table): Table
    {
        $form = fn () => Form::make()->schema([TextInput::make('note')]);

        return $table
            ->model(DtamUser::class)
            ->paginated(false)
            ->columns([TextColumn::make('name')])
            ->headerActions([
                HeaderAction::make('create')->form($form)->disabled(fn () => $this->locked)->action(fn () => null),
            ])
            ->bulkActions([
                BulkAction::make('archive')->form($form)->disabled(fn () => $this->locked)->action(fn () => null),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

    Schema::create('dtam_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });
});

afterEach(function () {
    Schema::dropIfExists('dtam_users');
});

// A disabled header or bulk action rendered enabled, and a click opened its
// form, which the pipeline then refused at the end.
it('opens no modal for a disabled header or bulk action', function () {
    $test = Livewire::test(DtamComponent::class)
        ->call('openHeaderActionModal', 'create')
        ->call('openBulkActionModal', 'archive');

    expect($test->instance()->tableState->get('modal.actions', []))->toBe([]);
});

it('opens the modal once the action is enabled', function () {
    $test = Livewire::test(DtamComponent::class)
        ->set('locked', false)
        ->call('openHeaderActionModal', 'create');

    expect($test->instance()->tableState->get('modal.actions', []))->toHaveCount(1);
});
