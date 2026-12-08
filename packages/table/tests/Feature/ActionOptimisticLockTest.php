<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Support\SubRowKey;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Tests\Support\ServerSideCall;

ServerSideCall::register();

/*
 * A modal action's window is the long one: it opens, the user reads the record,
 * types, and submits some time later. An inline edit carries the version it
 * rendered with and is refused if the row moved; the modal path carried nothing
 * and overwrote whatever had happened in between.
 *
 * optimisticLock() closes exactly that window — from the frame being pushed to
 * the submit — and stays off by default, because "someone else touched this row"
 * only invalidates an action that decided something from what it read.
 */
class ActionLockDoc extends Model
{
    protected $table = 'action_lock_docs';

    protected $guarded = [];
}

class ActionLockHost extends Component
{
    use WithTable;

    public bool $locked = true;

    /** Set by the action so a test can tell whether it ran at all. */
    public string $ranWith = '';

    public function table(Table $table): Table
    {
        $approve = Action::make('approve')
            ->label('Approve')
            ->modalHeading('Approve')
            ->form(fn () => [])
            ->action(function (ActionLockDoc $record): void {
                $this->ranWith = $record->title;
                $record->update(['status' => 'approved']);
            });

        if ($this->locked) {
            $approve->optimisticLock();
        }

        return $table
            ->model(ActionLockDoc::class)
            ->columns([TextColumn::make('title')])
            ->actions([$approve]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

/** The same lock on a child row: its frame is keyed parent~sub~child. */
class ActionLockDocWithLines extends ActionLockDoc
{
    public function lines(): HasMany
    {
        return $this->hasMany(ActionLockLine::class, 'doc_id');
    }
}

class ActionLockLine extends Model
{
    protected $table = 'action_lock_lines';

    protected $guarded = [];
}

class ActionLockSubRowHost extends Component
{
    use WithTable;

    public string $ranWith = '';

    public function table(Table $table): Table
    {
        return $table
            ->model(ActionLockDocWithLines::class)
            ->columns([TextColumn::make('title')])
            ->subRows('lines')
            ->subRowColumns([TextColumn::make('label')])
            ->subRowActions([
                Action::make('approve')
                    ->modalHeading('Approve line')
                    ->form(fn () => [])
                    ->optimisticLock()
                    ->action(function (ActionLockLine $record): void {
                        $this->ranWith = $record->label;
                        $record->update(['status' => 'approved']);
                    }),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

    Schema::create('action_lock_docs', function (Blueprint $t) {
        $t->id();
        $t->string('title');
        $t->string('status')->default('draft');
        $t->timestamps();
    });

    Schema::create('action_lock_lines', function (Blueprint $t) {
        $t->id();
        $t->foreignId('doc_id');
        $t->string('label');
        $t->string('status')->default('draft');
        $t->timestamps();
    });

    ActionLockDoc::create(['id' => 1, 'title' => 'Invoice 1']);
    ActionLockLine::create(['id' => 7, 'doc_id' => 1, 'label' => 'Line 7']);
});

afterEach(function () {
    Schema::dropIfExists('action_lock_lines');
    Schema::dropIfExists('action_lock_docs');
});

/** Move the row on, the way another session would. */
function actionLockTouchRecord(): void
{
    DB::table('action_lock_docs')->where('id', 1)->update([
        'title' => 'Invoice 1 (edited by someone else)',
        'updated_at' => now()->addMinutes(5),
    ]);
}

it('runs a locked action when nothing touched the record', function () {
    $c = Livewire::test(ActionLockHost::class)
        ->call('openActionModal', '1', 'approve')
        ->callServerSide('executeTableActionWithData', '1', 'approve', []);

    expect(ActionLockDoc::find(1)->status)->toBe('approved');
    expect($c->get('ranWith'))->toBe('Invoice 1');
});

it('refuses a locked action whose record moved while the modal was open', function () {
    $c = Livewire::test(ActionLockHost::class)->call('openActionModal', '1', 'approve');

    actionLockTouchRecord();

    $c->callServerSide('executeTableActionWithData', '1', 'approve', []);

    expect(ActionLockDoc::find(1)->status)->toBe('draft');
    expect($c->get('ranWith'))->toBe('');
});

it('closes the modal when it refuses, rather than leaving a stale form up', function () {
    $c = Livewire::test(ActionLockHost::class)->call('openActionModal', '1', 'approve');

    actionLockTouchRecord();

    $c->callServerSide('executeTableActionWithData', '1', 'approve', []);

    expect($c->get('tableState')->get('modal.actions'))->toBe([]);
    expect($c->get('tableState')->get('modal.open'))->toBeFalse();
});

it('leaves an unlocked action alone — the default is off', function () {
    $c = Livewire::test(ActionLockHost::class, ['locked' => false])
        ->call('openActionModal', '1', 'approve');

    actionLockTouchRecord();

    $c->callServerSide('executeTableActionWithData', '1', 'approve', []);

    expect(ActionLockDoc::find(1)->status)->toBe('approved');
    expect($c->get('ranWith'))->toBe('Invoice 1 (edited by someone else)');
});

it('does not refuse when the action was mounted before a baseline was captured', function () {
    // A frame pushed by an older release carries no version. There is nothing to
    // compare, so the action runs — the same reading RecordVersion gives a cell
    // whose client sent no version.
    $c = Livewire::test(ActionLockHost::class)
        ->call('openActionModal', '1', 'approve')
        // Written server-side: the browser may not touch a frame's baseline, or
        // nulling it would be a way past the lock.
        ->callServerSide(fn ($host) => $host->tableState->set('modal.actions.0.recordVersion', null));

    actionLockTouchRecord();

    $c->callServerSide('executeTableActionWithData', '1', 'approve', []);

    expect(ActionLockDoc::find(1)->status)->toBe('approved');
});

it('refuses a browser write that clears the baseline', function () {
    // Nulling the version is the "older frame" case above, and would turn the
    // lock off for any user who wanted it off.
    $c = Livewire::test(ActionLockHost::class)->call('openActionModal', '1', 'approve');

    expect(fn () => $c->set('tableState.modal.actions.0.recordVersion', null))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('shares one answer to "has this row moved" with the inline edit', function () {
    // Not a separate convention: the same RecordVersion object the cell edit
    // compares with, so the two cannot drift.
    $record = ActionLockDoc::find(1);
    $version = app(RecordVersion::class)->stamp($record);

    $c = Livewire::test(ActionLockHost::class)->call('openActionModal', '1', 'approve');

    expect($c->get('tableState')->get('modal.actions.0.recordVersion'))->toBe($version);
});

it('does not compare one record against another record\'s baseline', function () {
    // The stack holds the frame for record 1; a submit arrives for record 2. The
    // two versions have no reason to agree, and comparing them would report a
    // conflict for a record nothing had touched.
    ActionLockDoc::create(['id' => 2, 'title' => 'Invoice 2']);

    // Give record 1 a version that differs from record 2's.
    DB::table('action_lock_docs')->where('id', 1)->update(['updated_at' => now()->addHour()]);

    $c = Livewire::test(ActionLockHost::class)->call('openActionModal', '1', 'approve');

    $c->callServerSide('executeTableActionWithData', '2', 'approve', []);

    expect(ActionLockDoc::find(2)->status)->toBe('approved');
});

it('still refuses when the frame is for the record being submitted', function () {
    // The guard above must not become a way to opt out of the lock entirely.
    $c = Livewire::test(ActionLockHost::class)->call('openActionModal', '1', 'approve');

    actionLockTouchRecord();

    $c->callServerSide('executeTableActionWithData', '1', 'approve', []);

    expect(ActionLockDoc::find(1)->status)->toBe('draft');
});

it('refuses a locked sub-row action whose child row moved while the modal was open', function () {
    // The frame is keyed by the sub-row key, the record handed to the action is
    // the child: the baseline is the child's, and so is the comparison.
    $key = SubRowKey::encode(1, 7);

    $c = Livewire::test(ActionLockSubRowHost::class)->call('openActionModal', $key, 'approve');

    DB::table('action_lock_lines')->where('id', 7)->update([
        'label' => 'Line 7 (edited by someone else)',
        'updated_at' => now()->addMinutes(5),
    ]);

    $c->callServerSide('executeTableActionWithData', $key, 'approve', []);

    expect(ActionLockLine::find(7)->status)->toBe('draft')
        ->and($c->get('ranWith'))->toBe('')
        ->and($c->get('tableState')->get('modal.actions'))->toBe([]);
});

it('runs a locked sub-row action when nothing touched the child row', function () {
    $key = SubRowKey::encode(1, 7);

    $c = Livewire::test(ActionLockSubRowHost::class)
        ->call('openActionModal', $key, 'approve')
        ->callServerSide('executeTableActionWithData', $key, 'approve', []);

    expect(ActionLockLine::find(7)->status)->toBe('approved')
        ->and($c->get('ranWith'))->toBe('Line 7');
});
