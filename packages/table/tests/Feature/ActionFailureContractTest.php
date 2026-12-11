<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Core\Events\ActionExecuted;
use NyonCode\WireCore\Core\Events\ActionFailed;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * What happens when an action's callback throws.
 *
 * Before: nothing caught it. A bulk callback that died at record 2 of 3 left
 * record 1 written, the user got Livewire's error modal, `ActionExecuted` never
 * fired and the configured failure notification never showed. Now the failure
 * is reported, announced (`ActionFailed`, and `ActionExecuted` with
 * success=false so a listener pairing it with `ActionExecuting` is closed), and
 * told to the user; `->transaction()` takes the partial writes back.
 */
class AfcRow extends Model
{
    protected $table = 'afc_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class AfcHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        $stamp = function ($records) {
            foreach ($records as $record) {
                if ($record->id === 2) {
                    throw new RuntimeException('Ledger unavailable');
                }

                $record->update(['status' => 'posted']);
            }
        };

        return $table
            ->model(AfcRow::class)
            ->paginated(false)
            ->columns([TextColumn::make('status')])
            ->actions([
                Action::make('explode')->action(fn () => throw new RuntimeException('boom')),
                Action::make('invalid')->action(fn () => throw ValidationException::withMessages(['qty' => 'Too many.'])),
            ])
            ->bulkActions([
                BulkAction::make('post')->action($stamp),
                BulkAction::make('postAtomically')->transaction()->action($stamp),
                BulkAction::make('postLoudly')->failureNotification('Posting failed.')->action($stamp),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('afc_rows', function (Blueprint $t) {
        $t->id();
        $t->string('status');
    });

    AfcRow::insert([
        ['id' => 1, 'status' => 'draft'],
        ['id' => 2, 'status' => 'draft'],
        ['id' => 3, 'status' => 'draft'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('afc_rows');
});

it('turns a throwing callback into a reported failure instead of an error page', function () {
    Exceptions::fake();
    Event::fake([ActionExecuted::class, ActionFailed::class]);

    Livewire::test(AfcHost::class)
        ->call('selectAllMatchingRecords')
        ->call('executeBulkAction', 'post')
        ->assertOk()
        ->assertDispatched('table-notification', fn (string $name, array $params) => ($params['type'] ?? null) === 'error');

    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Ledger unavailable');

    Event::assertDispatched(ActionFailed::class, fn (ActionFailed $e) => $e->actionName === 'post'
        && $e->recordIds === [1, 2, 3]
        && $e->exception->getMessage() === 'Ledger unavailable');

    // Closed for a listener that pairs it with ActionExecuting.
    Event::assertDispatched(ActionExecuted::class, fn (ActionExecuted $e) => $e->actionName === 'post' && $e->success === false);
});

it('leaves what ran before the throw written when the action is not transactional', function () {
    Exceptions::fake();

    Livewire::test(AfcHost::class)
        ->call('selectAllMatchingRecords')
        ->call('executeBulkAction', 'post');

    expect(AfcRow::orderBy('id')->pluck('status')->all())->toBe(['posted', 'draft', 'draft']);
});

it('takes the partial writes back when the action runs in a transaction', function () {
    Exceptions::fake();

    Livewire::test(AfcHost::class)
        ->call('selectAllMatchingRecords')
        ->call('executeBulkAction', 'postAtomically')
        ->assertOk();

    expect(AfcRow::orderBy('id')->pluck('status')->all())->toBe(['draft', 'draft', 'draft']);
});

it('says the configured failure notification when the callback throws', function () {
    Exceptions::fake();

    Livewire::test(AfcHost::class)
        ->call('selectAllMatchingRecords')
        ->call('executeBulkAction', 'postLoudly')
        ->assertDispatched('table-notification', fn (string $name, array $params) => ($params['message'] ?? null) === 'Posting failed.');
});

it('fails a row action the same way', function () {
    Exceptions::fake();
    Event::fake([ActionFailed::class]);

    Livewire::test(AfcHost::class)
        ->call('executeTableAction', '1', 'explode')
        ->assertOk()
        ->assertDispatched('table-notification');

    Event::assertDispatched(ActionFailed::class, fn (ActionFailed $e) => $e->recordIds === [1]);
});

it('still lets a validation error through to the form', function () {
    // A callback that throws ValidationException is asking for field errors,
    // which Livewire turns into messages; that is not a failure to swallow.
    Livewire::test(AfcHost::class)
        ->call('executeTableAction', '1', 'invalid')
        ->assertHasErrors(['qty']);
});
