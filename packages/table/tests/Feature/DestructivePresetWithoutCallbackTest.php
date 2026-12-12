<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\DeleteAction;
use NyonCode\WireCore\Actions\DeleteBulkAction;
use NyonCode\WireCore\Actions\ForceDeleteAction;
use NyonCode\WireCore\Actions\ForceDeleteBulkAction;
use NyonCode\WireCore\Actions\RestoreAction;
use NyonCode\WireCore\Actions\RestoreBulkAction;
use NyonCode\WireCore\Notifications\Contracts\NotificationDriver;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireCore\Notifications\NotificationManager;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Tests\Support\ServerSideCall;

ServerSideCall::register();

/*
 * The destructive presets carry a label, an icon and a confirmation — not a
 * callback. Run without one they deleted nothing and still reported success,
 * so a user confirmed a delete that never happened. Until they are given a
 * default of their own, a preset with no callback refuses with a message that
 * says what is missing; one with a callback runs it as before.
 */
class DpwNote extends Model
{
    use SoftDeletes;

    protected $table = 'dpw_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class DpwHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(DpwNote::class)
            ->query(DpwNote::withTrashed())
            ->paginated(false)
            ->columns([TextColumn::make('title')])
            ->actions([
                DeleteAction::make(),
                ForceDeleteAction::make(),
                RestoreAction::make(),
                DeleteAction::make('deleteWired')->action(fn (DpwNote $record) => $record->delete()),
            ])
            ->bulkActions([
                DeleteBulkAction::make(),
                ForceDeleteBulkAction::make(),
                RestoreBulkAction::make(),
            ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

function dpwNotifications(): ArrayObject
{
    $sent = new ArrayObject;

    NotificationManager::setDefaultDriver(new class($sent) implements NotificationDriver
    {
        public function __construct(public ArrayObject $sent) {}

        public function send(Notification $notification, mixed $livewireComponent = null): void
        {
            $this->sent[] = $notification->type.':'.$notification->message;
        }
    });

    return $sent;
}

beforeEach(function () {
    Schema::create('dpw_notes', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->softDeletes();
    });

    DpwNote::insert([
        ['id' => 1, 'title' => 'One', 'deleted_at' => null],
        ['id' => 2, 'title' => 'Two', 'deleted_at' => now()],
    ]);
});

afterEach(function () {
    NotificationManager::reset();
    Schema::dropIfExists('dpw_notes');
});

it('refuses a row preset with no callback instead of reporting a delete that did not happen', function (string $action, string $key) {
    $sent = dpwNotifications();

    Livewire::test(DpwHost::class)->callServerSide('executeTableActionWithData', $key, $action, [], true);

    expect(DpwNote::withTrashed()->count())->toBe(2)
        ->and(DpwNote::withTrashed()->find((int) $key)->trashed())->toBe($key === '2')
        ->and($sent->getArrayCopy())->toBe(['error:'.__('wire-core::actions.preset_without_action')]);
})->with([
    'delete' => ['delete', '1'],
    'force delete' => ['forceDelete', '2'],
    'restore' => ['restore', '2'],
]);

it('refuses a bulk preset with no callback the same way', function (string $action) {
    $sent = dpwNotifications();

    Livewire::test(DpwHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->callServerSide('executeBulkActionWithData', $action, [], true);

    expect(DpwNote::withTrashed()->count())->toBe(2)
        ->and(DpwNote::find(1))->not->toBeNull()
        ->and(DpwNote::withTrashed()->find(2)->trashed())->toBeTrue()
        ->and($sent->getArrayCopy())->toBe(['error:'.__('wire-core::actions.preset_without_action')]);
})->with(['delete', 'forceDelete', 'restore']);

it('runs the callback a preset was given', function () {
    $sent = dpwNotifications();

    Livewire::test(DpwHost::class)->callServerSide('executeTableActionWithData', '1', 'deleteWired', [], true);

    expect(DpwNote::find(1))->toBeNull()
        ->and($sent->getArrayCopy())->each->toStartWith('success:');
});
