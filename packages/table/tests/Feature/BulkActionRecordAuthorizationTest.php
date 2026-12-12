<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\DeleteBulkAction;
use NyonCode\WireCore\Actions\Jobs\RunActionJob;
use NyonCode\WireCore\Actions\ModalFooterAction;
use NyonCode\WireCore\Notifications\Contracts\NotificationDriver;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireCore\Notifications\NotificationManager;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireTable\Actions\BulkEditAction;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Support\InactiveRow;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Tests\Support\ServerSideCall;

ServerSideCall::register();

/*
 * A bulk action runs over records, so it is authorized per record: a policy
 * ability on the action, the table's own rules, and the inactive-row locks are
 * each asked of every selected record. The records refused are left out of the
 * run and counted; a run with nothing left is refused out loud.
 */
class BraTicket extends Model
{
    protected $table = 'bra_tickets';

    protected $guarded = [];

    public $timestamps = false;
}

class BraTicketPolicy
{
    public function delete(User $user, BraTicket $ticket): bool
    {
        return $ticket->status === 'draft';
    }

    public function update(User $user, BraTicket $ticket): bool
    {
        return $ticket->status !== 'closed';
    }
}

class BraUser extends User
{
    protected $guarded = [];
}

class BraHost extends Component
{
    use WithTable;

    /** @var Closure(Table): Table|null */
    public static ?Closure $configure = null;

    /** @var array<string, list<int>> */
    public static array $ran = [];

    public function table(Table $table): Table
    {
        $record = static fn (string $name): Closure => function (Collection $records) use ($name): void {
            static::$ran[$name] = $records->map(fn (BraTicket $t) => (int) $t->getKey())->sort()->values()->all();
        };

        $table = $table
            ->model(BraTicket::class)
            ->paginated(false)
            ->selectable()
            ->columns([TextColumn::make('title'), TextColumn::make('status')])
            ->bulkActions([
                BulkAction::make('purge')->authorize('delete')->action($record('purge')),
                BulkAction::make('own')
                    ->authorizeUsing(fn ($user, ?BraTicket $ticket) => $ticket === null || $ticket->title !== 'Theirs')
                    ->action($record('own')),
                BulkAction::make('typed')
                    ->authorizeUsing(fn ($user, BraTicket $ticket) => $ticket->title !== 'Theirs')
                    ->action($record('typed')),
                BulkAction::make('staff')
                    ->authorizeUsing(fn ($user) => $user->getKey() === 1)
                    ->action($record('staff')),
                BulkAction::make('tag')->action($record('tag')),
                BulkAction::make('review')
                    ->authorize('delete')
                    ->form([TextInput::make('note')])
                    ->fillFormUsing(fn (Collection $records) => ['note' => $records->pluck('id')->sort()->implode(',')])
                    ->modalFooterActions([ModalFooterAction::make('peek')->action($record('peek'))])
                    ->action($record('review')),
                BulkAction::make('confirm')
                    ->authorize('delete')
                    ->before(function (bool $confirmed, BulkAction $action): void {
                        if (! $confirmed) {
                            $action->halt()->heading('Sure?');
                        }
                    })
                    ->action($record('confirm')),
                BulkAction::make('later')->authorize('delete')->queue()->action($record('later')),
                BulkAction::make('stream')->authorize('delete')->action(function (): void {
                    static::$ran['stream'] = true;
                }),
                BulkAction::make('drift')->queue()->action($record('drift')),
                DeleteBulkAction::make()->action(fn (Collection $records) => $records->each->delete()),
                BulkEditAction::make()->fields([TextInput::make('title')]),
            ]);

        return static::$configure !== null ? (static::$configure)($table) : $table;
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

function braNotifications(): array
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

    return [$sent];
}

beforeEach(function () {
    Schema::create('bra_tickets', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->string('status');
    });

    BraTicket::insert([
        ['id' => 1, 'title' => 'Mine', 'status' => 'draft'],
        ['id' => 2, 'title' => 'Theirs', 'status' => 'posted'],
        ['id' => 3, 'title' => 'Void', 'status' => 'void'],
        ['id' => 4, 'title' => 'Closed', 'status' => 'closed'],
    ]);

    Gate::policy(BraTicket::class, BraTicketPolicy::class);

    BraHost::$configure = null;
    BraHost::$ran = [];

    $this->actingAs(new BraUser(['id' => 1]));
});

afterEach(function () {
    NotificationManager::reset();
    Schema::dropIfExists('bra_tickets');
});

it('runs a bulk action authorized by a policy ability on the records it allows', function () {
    [$sent] = braNotifications();

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'purge');

    expect(BraHost::$ran)->toBe(['purge' => [1]])
        ->and($sent->getArrayCopy())->toContain('warning:'.trans_choice('wire-table::messages.bulk_records_skipped', 1, ['count' => 1]));
});

it('asks an authorizeUsing() callback with each record', function () {
    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'own');

    expect(BraHost::$ran)->toBe(['own' => [1]]);
});

it('draws a bulk action whose authorizeUsing() callback takes the record, and asks it per record', function () {
    $test = Livewire::test(BraHost::class);
    $typed = collect($test->instance()->getTable()->getBulkActions())->first(fn ($a) => $a->getName() === 'typed');

    expect($typed->canExecute())->toBeTrue();

    $test->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'typed');

    expect(BraHost::$ran)->toBe(['typed' => [1]]);
});

it('still asks a user-only authorizeUsing() callback before any record', function () {
    $staff = fn () => collect(Livewire::test(BraHost::class)->instance()->getTable()->getBulkActions())
        ->first(fn ($a) => $a->getName() === 'staff');

    expect($staff()->canExecute())->toBeTrue();

    $this->actingAs(new BraUser(['id' => 2]));

    expect($staff()->canExecute())->toBeFalse();
});

it('refuses a run whose every record is refused, and says so', function () {
    [$sent] = braNotifications();

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '2')
        ->callServerSide('executeBulkActionWithData', 'purge', []);

    expect(BraHost::$ran)->toBe([])
        ->and($sent->getArrayCopy())->toBe(['error:'.__('wire-table::messages.bulk_no_records_allowed')]);
});

it('asks the table for a delete on each record', function () {
    BraHost::$configure = fn (Table $table) => $table->authorize();

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'delete');

    expect(BraTicket::pluck('id')->all())->toBe([2, 3, 4]);
});

it('leaves an inactive record that may not be selected out of an all-matching selection', function () {
    BraHost::$configure = fn (Table $table) => $table->rowInactive(
        fn (BraTicket $ticket) => $ticket->status === 'void',
        fn (InactiveRow $row) => $row->selectable(false),
    );

    Livewire::test(BraHost::class)
        ->call('selectAllMatchingRecords')
        ->call('executeBulkAction', 'tag');

    expect(BraHost::$ran)->toBe(['tag' => [1, 2, 4]]);
});

it('keeps a bulk edit off a record the table locks for editing', function () {
    BraHost::$configure = fn (Table $table) => $table->rowInactive(fn (BraTicket $ticket) => $ticket->status === 'void');

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '3')
        ->callServerSide('executeBulkActionWithData', 'bulkEdit', ['__change_title' => true, 'title' => 'Renamed']);

    expect(BraTicket::find(1)->title)->toBe('Renamed')
        ->and(BraTicket::find(3)->title)->toBe('Void');
});

it('keeps a bulk edit off a record the table refuses to update', function () {
    BraHost::$configure = fn (Table $table) => $table->authorizeUpdate(fn (BraTicket $ticket) => $ticket->getKey() !== 2);

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->callServerSide('executeBulkActionWithData', 'bulkEdit', ['__change_title' => true, 'title' => 'Renamed']);

    expect(BraTicket::find(1)->title)->toBe('Renamed')
        ->and(BraTicket::find(2)->title)->toBe('Theirs');
});

it('writes a bulk edit to a record the table update override allows over the policy', function () {
    BraHost::$configure = fn (Table $table) => $table->authorize()->authorizeUpdate(fn (BraTicket $ticket) => true);

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '4')
        ->callServerSide('executeBulkActionWithData', 'bulkEdit', ['__change_title' => true, 'title' => 'Renamed']);

    expect(BraTicket::find(1)->title)->toBe('Renamed')
        ->and(BraTicket::find(4)->title)->toBe('Renamed');
});

it('draws a bulk action whose ability is a question about each record', function () {
    $table = Livewire::test(BraHost::class)->instance()->getTable();
    $purge = collect($table->getBulkActions())->first(fn ($a) => $a->getName() === 'purge');

    expect($purge->canExecute())->toBeTrue();
});

it('changes nothing for a bulk action and a table that authorize nothing', function () {
    [$sent] = braNotifications();

    Livewire::test(BraHost::class)
        ->call('selectAllMatchingRecords')
        ->call('executeBulkAction', 'tag');

    expect(BraHost::$ran)->toBe(['tag' => [1, 2, 3, 4]])
        ->and($sent->getArrayCopy())->toBe([]);
});

it('queues a bulk action with the keys of the records it allows, and nothing else', function () {
    Queue::fake();

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'later');

    Queue::assertPushed(RunActionJob::class, fn (RunActionJob $job): bool => $job->actionName === 'later'
        && array_map('intval', $job->recordKeys) === [1]);
});

it('queues a bulk action with every key when no selected record is refused', function () {
    Queue::fake();
    [$sent] = braNotifications();

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('executeBulkAction', 'later');

    Queue::assertPushed(RunActionJob::class, fn (RunActionJob $job): bool => $job->actionName === 'later'
        && array_map('intval', $job->recordKeys) === [1]);
    expect(collect($sent->getArrayCopy())->filter(fn (string $note) => str_starts_with($note, 'warning:') || str_starts_with($note, 'error:'))->all())->toBe([]);
});

it('queues nothing when every selected record is refused, and says so', function () {
    Queue::fake();
    [$sent] = braNotifications();

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '2')
        ->call('toggleRecordSelection', '3')
        ->call('executeBulkAction', 'later');

    Queue::assertNothingPushed();
    expect($sent->getArrayCopy())->toBe(['error:'.__('wire-table::messages.bulk_no_records_allowed')]);
});

it('queues the frozen keys of a plain action on a plain table without reading a record', function () {
    Queue::fake();

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '2')
        ->call('toggleRecordSelection', '3')
        ->call('executeBulkAction', 'drift');

    Queue::assertPushed(RunActionJob::class, fn (RunActionJob $job): bool => $job->actionName === 'drift'
        && array_map('intval', $job->recordKeys) === [2, 3]);
});

it('streams a bulk run over the allowed records and counts the ones left out', function () {
    [$sent] = braNotifications();

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'stream');

    expect(BraHost::$ran)->toBe(['stream' => true])
        ->and($sent->getArrayCopy())->toContain('warning:'.trans_choice('wire-table::messages.bulk_records_skipped', 1, ['count' => 1]));
});

it('streams nothing when every selected record is refused', function () {
    [$sent] = braNotifications();

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'stream');

    expect(BraHost::$ran)->toBe([])
        ->and($sent->getArrayCopy())->toBe(['error:'.__('wire-table::messages.bulk_no_records_allowed')]);
});

it('walks only the allowed records when a streamed callback walks the selection itself', function () {
    BraHost::$configure = fn (Table $table) => $table->bulkMaxRecords(null)->bulkActions([
        BulkAction::make('walk')->authorize('delete')->action(function ($component): void {
            $component->eachSelectedRecord(function (BraTicket $ticket): void {
                BraHost::$ran['walk'][] = (int) $ticket->getKey();
            });
        }),
    ]);

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('toggleRecordSelection', '3')
        ->call('executeBulkAction', 'walk');

    // Only the draft is deletable: 2 and 3 are refused, and never walked.
    expect(BraHost::$ran)->toBe(['walk' => [1]]);
});

it('hands the allowed records only to a callback that reads the selection itself', function () {
    BraHost::$configure = fn (Table $table) => $table->bulkActions([
        BulkAction::make('read')->authorize('delete')->action(function (Collection $records, $component): void {
            BraHost::$ran['read'] = $component->getSelectedRecords()->map(fn (BraTicket $t) => (int) $t->getKey())->all();
        }),
    ]);

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'read');

    expect(BraHost::$ran)->toBe(['read' => [1]]);
});

it('walks the whole selection for an action that asks nothing of any record', function () {
    BraHost::$configure = fn (Table $table) => $table->bulkMaxRecords(null)->bulkActions([
        BulkAction::make('walk')->action(function ($component): void {
            $component->eachSelectedRecord(function (BraTicket $ticket): void {
                BraHost::$ran['walk'][] = (int) $ticket->getKey();
            });
        }),
    ]);

    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'walk');

    expect(BraHost::$ran)->toBe(['walk' => [1, 2]]);
});

// ─── Every path that hands a selection to a callback ─────────────

it('seeds a bulk modal and runs its footer action with the allowed records only', function () {
    $test = Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('openBulkActionModal', 'review');

    expect($test->instance()->tableState->get('modal.actions.0.data.note'))->toBe('1');

    $test->call('callModalFooterAction', 'peek');

    expect(BraHost::$ran)->toBe(['peek' => [1]]);

    $test->call('submitActionModal');

    expect(BraHost::$ran['review'])->toBe([1]);
});

it('opens no bulk modal whose every record is refused', function () {
    [$sent] = braNotifications();

    $test = Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '2')
        ->call('openBulkActionModal', 'review');

    expect($test->instance()->tableState->get('modal.actions', []))->toBe([])
        ->and($sent->getArrayCopy())->toBe(['error:'.__('wire-table::messages.bulk_no_records_allowed')]);
});

it('runs no footer action on a bulk frame whose records were all refused since it opened', function () {
    $test = Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('openBulkActionModal', 'review');

    BraTicket::whereKey(1)->update(['status' => 'posted']);

    $test->call('callModalFooterAction', 'peek');

    expect(BraHost::$ran)->toBe([]);
});

it('hands the confirmed pass of a halted bulk action the allowed records only', function () {
    Livewire::test(BraHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'confirm')
        ->assertSet('tableState.modal.halt.show', true)
        ->call('submitHaltModal');

    expect(BraHost::$ran)->toBe(['confirm' => [1]]);
});
