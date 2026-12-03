<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use NyonCode\WireCore\Notifications\Contracts\NotificationDriver;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireCore\Notifications\NotificationManager;
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Columns\ToggleColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

// ─── Test model & component ──────────────────────────────────────

class WtiUser extends Model
{
    protected $table = 'wti_users';

    protected $guarded = [];

    public $timestamps = false;
}

class WtiComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(WtiUser::class)
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->toggleable(),
                TextColumn::make('status')->toggleable()->filterAsSelect(['open' => 'Open', 'closed' => 'Closed']),
                TextColumn::make('priority')->sortable()->toggleable(),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

class WtiEditableComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(WtiUser::class)
            ->paginated(false)
            ->columns([
                TextInputColumn::make('name')->required(),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

/**
 * The two branches of updateTableCell() that the concrete editable columns never
 * reach. TextInputColumn declares no record-less rules — it validates through
 * its own validate() with the locked record — so only a column configured with
 * editableRules() is refused before the transaction opens. And nothing else
 * makes the write itself throw.
 */
class WtiHostBranchComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(WtiUser::class)
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->editable()->editableRules(fn () => ['required']),
                TextColumn::make('status')->editable()->editableUsing(function (): void {
                    throw new RuntimeException('storage is on fire');
                }),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

function wtiHostBranchComponent(): WtiHostBranchComponent
{
    $component = new WtiHostBranchComponent;
    $component->mountWithTable();

    return $component;
}

class WtiToggleSelectComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(WtiUser::class)
            ->paginated(false)
            ->columns([
                // Record id 2 is disabled per-record; the rest are editable.
                ToggleColumn::make('active')->disabled(fn (WtiUser $record) => (int) $record->getKey() === 2),
                SelectColumn::make('status')
                    ->options(['open' => 'Open', 'closed' => 'Closed'])
                    ->disabled(fn (WtiUser $record) => (int) $record->getKey() === 2),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

class WtiTsUser extends Model
{
    protected $table = 'wti_ts_users';

    protected $guarded = [];
    // Timestamped: updated_at drives optimistic-lock versioning.
}

class WtiTsComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(WtiTsUser::class)
            ->paginated(false)
            ->columns([TextInputColumn::make('name')]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

/** Two editable columns on one row — the shape that produced the false conflict. */
class WtiRaceComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(WtiTsUser::class)
            ->paginated(false)
            ->columns([
                TextInputColumn::make('name'),
                TextInputColumn::make('email'),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

function wtiRaceComponent(): WtiRaceComponent
{
    $component = new WtiRaceComponent;
    $component->mountWithTable();

    return $component;
}

function wtiComponent(): WtiComponent
{
    $component = new WtiComponent;
    $component->mountWithTable();

    return $component;
}

/**
 * Counts how many times its beforeSave() closure runs per updateTableCell().
 * A non-idempotent transform (append) makes a double application visible in the
 * stored value rather than only in the counter.
 */
class WtiDehydrateComponent extends Component
{
    use WithTable;

    public static int $beforeSaveCalls = 0;

    public function table(Table $table): Table
    {
        return $table
            ->model(WtiUser::class)
            ->paginated(false)
            ->columns([
                TextInputColumn::make('name')
                    ->trim()
                    ->uppercase()
                    ->beforeSave(function (mixed $value): mixed {
                        static::$beforeSaveCalls++;

                        return $value.'!';
                    }),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

function wtiDehydrateComponent(): WtiDehydrateComponent
{
    WtiDehydrateComponent::$beforeSaveCalls = 0;
    $component = new WtiDehydrateComponent;
    $component->mountWithTable();

    return $component;
}

class WtiTsNotifyComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(WtiTsUser::class)
            ->paginated(false)
            ->columns([TextInputColumn::make('name')])
            ->notifyEditConflicts(); // opt in to a toast on conflict
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

function wtiTsComponent(): WtiTsComponent
{
    $component = new WtiTsComponent;
    $component->mountWithTable();

    return $component;
}

function wtiTsNotifyComponent(): WtiTsNotifyComponent
{
    $component = new WtiTsNotifyComponent;
    $component->mountWithTable();

    return $component;
}

function wtiToggleSelectComponent(): WtiToggleSelectComponent
{
    $component = new WtiToggleSelectComponent;
    $component->mountWithTable();

    return $component;
}

function wtiEditableComponent(): WtiEditableComponent
{
    $component = new WtiEditableComponent;
    $component->mountWithTable();

    return $component;
}

beforeEach(function () {
    Schema::create('wti_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('status')->default('open');
        $table->integer('priority')->default(1);
        $table->boolean('active')->default(false);
    });

    WtiUser::insert([
        ['name' => 'Carol', 'status' => 'open', 'priority' => 3],
        ['name' => 'Alice', 'status' => 'closed', 'priority' => 1],
        ['name' => 'Bob', 'status' => 'open', 'priority' => 2],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('wti_users');
});

// ─── Records ─────────────────────────────────────────────────────

it('loads table records', function () {
    $records = wtiComponent()->getTableRecords();

    expect($records)->toBeInstanceOf(Collection::class)
        ->and($records)->toHaveCount(3);
});

// ─── Column visibility ───────────────────────────────────────────

it('toggles column visibility and protects the last visible column', function () {
    $c = wtiComponent();

    expect($c->isColumnVisible('priority'))->toBeTrue();

    $c->toggleColumn('priority');
    expect($c->isColumnVisible('priority'))->toBeFalse();

    $c->toggleColumn('priority');
    expect($c->isColumnVisible('priority'))->toBeTrue();

    // Hiding down to a single visible column is blocked.
    $c->toggleColumn('status');
    $c->toggleColumn('priority');
    $c->toggleColumn('name'); // would hide the last → ignored

    expect($c->isColumnVisible('name'))->toBeTrue();
});

// ─── Sorting ─────────────────────────────────────────────────────

it('sorts ascending then toggles to descending', function () {
    $c = wtiComponent();

    $c->sortTable('name');
    $c->invalidateTable();
    expect($c->getTableRecords()->first()->name)->toBe('Alice');

    $c->sortTable('name');
    $c->invalidateTable();
    expect($c->getTableRecords()->first()->name)->toBe('Carol');

    // Switching to a different column resets to ascending.
    $c->sortTable('priority');
    $c->invalidateTable();
    expect($c->getTableRecords()->first()->priority)->toBe(1);
});

// ─── Selection ───────────────────────────────────────────────────

it('manages record selection state', function () {
    $c = wtiComponent();

    expect($c->getSelectedRecordsCount())->toBe(0)
        ->and($c->areSomeVisibleSelected())->toBeFalse()
        ->and($c->areAllVisibleSelected())->toBeFalse();

    $c->toggleRecordSelection('1');
    expect($c->isRecordSelected('1'))->toBeTrue()
        ->and($c->getSelectedRecordsCount())->toBe(1)
        ->and($c->areSomeVisibleSelected())->toBeTrue()
        ->and($c->areAllVisibleSelected())->toBeFalse()
        ->and($c->getSelectedRecords())->toHaveCount(1);

    // Toggling again removes it.
    $c->toggleRecordSelection('1');
    expect($c->isRecordSelected('1'))->toBeFalse();

    $c->selectAllRecords();
    expect($c->areAllVisibleSelected())->toBeTrue()
        ->and($c->getSelectedRecordsCount())->toBe(3)
        ->and($c->getSelectedRecordKeys())->toHaveCount(3)
        ->and($c->getSelectedRecords())->toHaveCount(3);

    $c->deselectAllRecords();
    expect($c->getSelectedRecordsCount())->toBe(0)
        ->and($c->getSelectedRecords())->toBeEmpty();
});

// ─── Polling ─────────────────────────────────────────────────────

it('exposes polling controls with sane defaults', function () {
    $c = wtiComponent();

    expect($c->shouldPoll())->toBeFalse()
        ->and($c->getTablePollingConfig())->toBe(['enabled' => false])
        ->and($c->getTablePollingAttribute())->toBeNull();

    $c->resumeTablePolling();
    $c->pauseTablePolling();
    $c->toggleTablePolling();

    // Not configured to poll, so still resolves to false.
    expect($c->shouldPoll())->toBeFalse();
});

// ─── Filter resets ───────────────────────────────────────────────

it('resets filters without breaking the query', function () {
    $c = wtiComponent();

    $c->resetColumnFilters();
    $c->removeTableFilter('status');
    $c->removeTableFilter('relation.field');
    $c->resetTableFilters();

    expect($c->getTableRecords())->toHaveCount(3);
});

// ─── SQL & column debug helpers ──────────────────────────────────

it('exposes SQL and column debug helpers', function () {
    $c = wtiComponent();

    expect(strtolower($c->getTableSql()))->toContain('select')
        ->and($c->getTableRawSql())->toBeArray()
        ->and($c->getTableColumnNames())->toContain('name', 'status', 'priority')
        ->and($c->getTableColumnsInfo())->toBeArray()
        ->and($c->getTableDatabaseColumns())->toBeArray()
        ->and($c->getTableDatabaseColumnsInfo())->toBeArray();
});

// ─── Row expansion ───────────────────────────────────────────────

it('toggles row expansion state', function () {
    $c = wtiComponent();

    expect($c->isRowExpanded('1'))->toBeFalse();

    $c->toggleRowExpansion('1');
    expect($c->isRowExpanded('1'))->toBeTrue();

    $c->toggleRowExpansion('1');
    expect($c->isRowExpanded('1'))->toBeFalse();

    // No sub-rows configured: expand/collapse-all are safe no-ops.
    $c->expandAllRows();
    $c->collapseAllRows();
    $c->toggleAllRowExpansion();

    expect($c->isRowExpanded('1'))->toBeFalse();
});

// ─── Inline cell editing ─────────────────────────────────────────

// ADR 0021: the table discovers the write-path transform through the
// DehydratesState contract. An unqualified `instanceof` against an unimported
// interface resolves to the *host's* namespace and silently returns false — so
// this asserts the pipeline actually ran, not merely that the save succeeded.
it('dehydrates an edited cell through the column contract', function () {
    $component = wtiDehydrateComponent();

    expect($component->updateTableCell('1', 'name', '  carol  ')['success'])->toBeTrue();

    // trim → uppercase → beforeSave('!'), applied to the stored value.
    expect(WtiUser::find(1)->name)->toBe('CAROL!');
});

// The record-less pre-validation pass and the record-aware pass inside the
// transaction must both dehydrate from the client's state. Composing the
// transform with its own output would append '!' twice.
it('dehydrates from the original state, never from its own output', function () {
    $component = wtiDehydrateComponent();

    expect($component->updateTableCell('1', 'name', '  carol  ')['success'])->toBeTrue();

    expect(WtiUser::find(1)->name)->toBe('CAROL!')
        ->and(WtiUser::find(1)->name)->not->toBe('CAROL!!');

    // Called twice by design (pre-validate, then with the locked record) — the
    // contract permits that; feeding it its own output is what it forbids.
    expect(WtiDehydrateComponent::$beforeSaveCalls)->toBe(2);
});

it('rejects updates to unknown or non-editable columns', function () {
    expect(wtiEditableComponent()->updateTableCell('1', 'nope', 'x')['success'])->toBeFalse()
        ->and(wtiComponent()->updateTableCell('1', 'name', 'x')['success'])->toBeFalse();
});

it('rejects a forged edit to a per-record disabled toggle or select cell', function () {
    $component = wtiToggleSelectComponent();

    // Record id 2 (Alice): active=false, status='closed' to start.
    // Client-side disabled is only cosmetic; the server must reject a forged
    // updateTableCell for a per-record disabled cell and NOT write.
    expect($component->updateTableCell('2', 'active', true)['success'])->toBeFalse()
        ->and($component->updateTableCell('2', 'status', 'open')['success'])->toBeFalse();

    $locked = WtiUser::find(2);
    expect((bool) $locked->active)->toBeFalse()      // unchanged
        ->and($locked->status)->toBe('closed');      // unchanged

    // An enabled record (id 1, Carol: active=false, status='open') still saves.
    expect($component->updateTableCell('1', 'active', true)['success'])->toBeTrue()
        ->and($component->updateTableCell('1', 'status', 'closed')['success'])->toBeTrue();

    $editable = WtiUser::find(1);
    expect((bool) $editable->active)->toBeTrue()
        ->and($editable->status)->toBe('closed');
});

it('rejects a stale edit as an optimistic-lock conflict and returns the current value', function () {
    Schema::create('wti_ts_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
    WtiTsUser::create(['name' => 'Amelia']); // updated_at = now

    // A stale, non-zero version ('1') never matches the row's real updated_at →
    // optimistic-lock conflict. The client uses `currentValue`/`currentVersion`
    // to reconcile and surfaces `message` inline on the cell (no NotificationManager
    // required — see toggle/select blades).
    $result = wtiTsComponent()->updateTableCell('1', 'name', 'Renamed', '1');

    expect($result['success'])->toBeFalse()
        ->and($result['conflict'] ?? false)->toBeTrue()
        ->and($result['currentValue'])->toBe('Amelia')
        ->and($result)->toHaveKeys(['message', 'currentVersion']);

    // The edit was rejected — the row is untouched.
    expect(WtiTsUser::find(1)->name)->toBe('Amelia');

    Schema::dropIfExists('wti_ts_users');
});

it('accepts a second cell of the same row carrying the version from before this request wrote', function () {
    // Two cells of one row, edited in the same tick. Livewire bundles calls made
    // in one tick into a SINGLE request and runs them in order, so both arrive
    // holding the stamp their shared render read. The first write moves
    // `updated_at`, and the second used to be refused as "modified by another
    // user" — by the very request that moved it, one call earlier.
    //
    // The client cannot avoid it: `wire-editable-committed`, which teaches
    // sibling cells the new version, is dispatched from the commit's RESPONSE
    // handler, long after a sibling in the same request was serialised.
    Schema::create('wti_ts_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->timestamps();
    });

    Carbon::setTestNow(now()->startOfMinute());
    $user = WtiTsUser::create(['name' => 'Amelia', 'email' => 'amelia@example.test']);
    $held = (string) $user->updated_at->getTimestamp();

    // The stamp is `updated_at` in WHOLE SECONDS, so without this the two writes
    // would share one and the lock could not fire either way — the bug needs the
    // first write to genuinely move the stamp, and so does the test.
    Carbon::setTestNow(now()->addSeconds(5));

    $component = wtiRaceComponent();

    $first = $component->updateTableCell('1', 'name', 'Renamed', $held);
    expect($first['success'])->toBeTrue();

    // The premise: the row really did move under the second cell.
    expect((string) WtiTsUser::find(1)->updated_at->getTimestamp())->not->toBe($held);

    $second = $component->updateTableCell('1', 'email', 'new@example.test', $held);

    expect($second['success'])->toBeTrue()
        ->and($second['conflict'] ?? false)->toBeFalse();

    // Both writes landed. Before the fix the second was rejected and lost.
    $fresh = WtiTsUser::find(1);
    expect($fresh->name)->toBe('Renamed')
        ->and($fresh->email)->toBe('new@example.test');

    // The forgiveness is for exactly one stamp — the one the row carried when the
    // request opened. A version that was never this row's is still a conflict, so
    // the cross-client guarantee is untouched.
    $forged = $component->updateTableCell('1', 'name', 'Nope', '1');

    expect($forged['success'])->toBeFalse()
        ->and($forged['conflict'] ?? false)->toBeTrue()
        ->and(WtiTsUser::find(1)->name)->toBe('Renamed');

    Carbon::setTestNow();
    Schema::dropIfExists('wti_ts_users');
});

it('optionally raises a notification on an edit conflict only when opted in', function () {
    Schema::create('wti_ts_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
    WtiTsUser::create(['name' => 'Amelia']);

    $captured = new class implements NotificationDriver
    {
        /** @var array<int, Notification> */
        public array $sent = [];

        public function send(Notification $notification, mixed $livewireComponent = null): void
        {
            $this->sent[] = $notification;
        }
    };
    NotificationManager::setDefaultDriver($captured);

    // Default (opt-out): the conflict is inline-only — no notification.
    wtiTsComponent()->updateTableCell('1', 'name', 'X', '1');
    expect($captured->sent)->toBeEmpty();

    // Opt-in via notifyEditConflicts(): the same conflict also raises a warning.
    wtiTsNotifyComponent()->updateTableCell('1', 'name', 'X', '1');
    expect($captured->sent)->toHaveCount(1)
        ->and($captured->sent[0]->type)->toBe('warning');

    NotificationManager::reset();
    Schema::dropIfExists('wti_ts_users');
});

it('updates an editable cell and persists the value', function () {
    $result = wtiEditableComponent()->updateTableCell('1', 'name', 'Renamed');

    expect($result['success'])->toBeTrue()
        ->and(WtiUser::find(1)->name)->toBe('Renamed');
});

it('fails to update when the value is invalid', function () {
    $result = wtiEditableComponent()->updateTableCell('1', 'name', '');

    expect($result['success'])->toBeFalse()
        ->and($result['errors'] ?? [])->not->toBeEmpty()
        ->and(WtiUser::find(1)->name)->toBe('Carol');
});

it('fails to update a missing record', function () {
    expect(wtiEditableComponent()->updateTableCell('999', 'name', 'X')['success'])->toBeFalse();
});

it('rejects a value failing the record-less rules before it opens a transaction', function () {
    $result = wtiHostBranchComponent()->updateTableCell('1', 'name', '');

    expect($result['success'])->toBeFalse()
        ->and($result['errors'] ?? [])->not->toBeEmpty()
        ->and(WtiUser::find(1)->name)->toBe('Carol');
});

// A failing write is answered, not raised: the client is an Alpine cell awaiting
// a result shape, and an escaped exception would leave it stuck in `saving`.
it('answers a save that throws instead of letting the exception escape', function () {
    $result = wtiHostBranchComponent()->updateTableCell('1', 'status', 'closed');

    expect($result['success'])->toBeFalse()
        // The exception's own words are for the log, never for the browser.
        ->and($result['message'])->toBe(__('wire-table::messages.save_failed'))
        ->and(WtiUser::find(1)->status)->toBe('open');
});

it('validates a cell value without saving', function () {
    $c = wtiEditableComponent();

    expect($c->validateTableCell('1', 'name', 'Valid')['valid'])->toBeTrue()
        ->and($c->validateTableCell('1', 'name', '')['valid'])->toBeFalse()
        ->and($c->validateTableCell('1', 'nope', 'x')['valid'])->toBeFalse()
        ->and($c->validateTableCell('999', 'name', 'x')['valid'])->toBeFalse();
});
