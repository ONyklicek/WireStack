<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireCore\Actions\Jobs\RunActionJob;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * Queued actions of every kind, at the scale they are queued for.
 *
 * A queued bulk or header action used to be dispatched and then refused on the
 * worker ("no longer declared") because the worker looked the name up among
 * the row actions only. Around that: the selection was loaded as models in the
 * request and capped there, reloaded in one query on the worker, never
 * re-checked against the action's own rules, and the host was rebuilt without
 * the properties its query depends on.
 */
class QbRow extends Model
{
    protected $table = 'qb_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class QbUser extends Authenticatable
{
    protected $table = 'qb_users';

    protected $guarded = [];

    public $timestamps = false;
}

class QbHost extends Component
{
    use WithTable;

    /** What the page is about — a mount parameter its query depends on. */
    public int $warehouse = 1;

    public static array $ran = [];

    public static bool $allowed = true;

    public function mount(int $warehouse = 1): void
    {
        $this->warehouse = $warehouse;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(QbRow::query()->where('warehouse', $this->warehouse))
            ->paginated(false)
            ->bulkMaxRecords(2)
            ->columns([TextColumn::make('name')])
            ->actions([
                Action::make('stamp')
                    ->queue()
                    ->visible(fn (QbRow $record) => $record->status !== 'void')
                    ->action(fn ($record) => QbHost::$ran[] = 'row:'.$record->name),
            ])
            ->bulkActions([
                BulkAction::make('recount')
                    ->queue()
                    ->visible(fn () => QbHost::$allowed)
                    ->action(function ($records) {
                        QbHost::$ran[] = get_class($records).':'.collect($records)->pluck('name')->implode(',');
                    }),
                BulkAction::make('recountTyped')
                    ->queue()
                    ->action(function (EloquentCollection $records) {
                        QbHost::$ran[] = 'typed:'.$records->pluck('name')->implode(',');
                    }),
            ])
            ->headerActions([
                HeaderAction::make('rebuild')
                    ->queue()
                    ->action(fn () => QbHost::$ran[] = 'header:'.$this->warehouse),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('qb_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->integer('warehouse')->default(1);
        $t->string('status')->default('open');
    });

    Schema::create('qb_users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    Schema::create('wire_notifications', function (Blueprint $t) {
        $t->ulid('id')->primary();
        $t->string('type');
        $t->string('notifiable_type');
        $t->string('notifiable_id');
        $t->json('data');
        $t->timestamp('read_at')->nullable();
        $t->timestamps();
    });

    QbRow::insert([
        ['id' => 1, 'name' => 'A', 'warehouse' => 1, 'status' => 'open'],
        ['id' => 2, 'name' => 'B', 'warehouse' => 1, 'status' => 'open'],
        ['id' => 3, 'name' => 'C', 'warehouse' => 1, 'status' => 'open'],
        ['id' => 4, 'name' => 'D', 'warehouse' => 2, 'status' => 'open'],
    ]);

    QbHost::$ran = [];
    QbHost::$allowed = true;
});

afterEach(function () {
    Schema::dropIfExists('qb_rows');
    Schema::dropIfExists('qb_users');
    Schema::dropIfExists('wire_notifications');
});

/** Run every RunActionJob the fake queue caught, the way a worker would. */
function qbRunPushed(): void
{
    foreach (Queue::pushed(RunActionJob::class) as $job) {
        $job->handle();
    }
}

it('finds a queued bulk action on the worker', function () {
    Queue::fake();

    Livewire::test(QbHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('toggleRecordSelection', '2')
        ->call('executeBulkAction', 'recount');

    qbRunPushed();

    expect(QbHost::$ran)->toHaveCount(1)
        ->and(QbHost::$ran[0])->toEndWith(':A,B');
});

it('finds a queued header action on the worker', function () {
    Queue::fake();

    Livewire::test(QbHost::class)->call('executeHeaderAction', 'rebuild');

    qbRunPushed();

    expect(QbHost::$ran)->toBe(['header:1']);
});

it('hands a bulk action of one record its records, not a record', function () {
    Queue::fake();

    Livewire::test(QbHost::class)
        ->call('toggleRecordSelection', '3')
        ->call('executeBulkAction', 'recount');

    qbRunPushed();

    expect(QbHost::$ran)->toHaveCount(1)
        ->and(QbHost::$ran[0])->toEndWith(':C');
});

it('queues a selection past the in-request cap, carrying keys, without loading a model', function () {
    // bulkMaxRecords(2) is what one request may turn into models; a queued
    // action turns none into models in the request, so the cap is not its.
    Queue::fake();

    $host = new QbHost;
    $host->mountWithTable();
    $host->selectAllMatchingRecords();

    $retrieved = 0;
    QbRow::retrieved(function () use (&$retrieved) {
        $retrieved++;
    });

    $host->executeBulkAction('recount');

    Queue::assertPushed(RunActionJob::class, fn (RunActionJob $job) => $job->recordKeys === [1, 2, 3]
        && $job->actionType === 'bulk');

    expect($retrieved)->toBe(0);
});

it('freezes an "all matching" selection when the job is dispatched', function () {
    // A row that joins the filter after the user confirmed is not acted on.
    Queue::fake();

    Livewire::test(QbHost::class)
        ->call('selectAllMatchingRecords')
        ->call('executeBulkAction', 'recount');

    QbRow::insert(['id' => 5, 'name' => 'E', 'warehouse' => 1, 'status' => 'open']);

    qbRunPushed();

    expect(QbHost::$ran[0])->toEndWith(':A,B,C');
});

it('reads the records on the worker in chunks, handing an untyped callback a lazy collection', function () {
    $queries = 0;
    DB::listen(function ($query) use (&$queries) {
        if (str_contains($query->sql, 'qb_rows')) {
            $queries++;
        }
    });

    $job = new RunActionJob(QbHost::class, 'recount', [1, 2, 3], actionType: 'bulk', chunkSize: 2);
    $job->handle();

    expect(QbHost::$ran)->toBe([LazyCollection::class.':A,B,C'])
        ->and($queries)->toBe(2);
});

it('materialises the records for a callback that asks for a collection', function () {
    (new RunActionJob(QbHost::class, 'recountTyped', [1, 2, 3], actionType: 'bulk', chunkSize: 2))->handle();

    expect(QbHost::$ran)->toBe(['typed:A,B,C']);
});

it('rebuilds the host with the properties it was mounted with', function () {
    Queue::fake();

    Livewire::test(QbHost::class, ['warehouse' => 2])->call('executeTableAction', '4', 'stamp');

    qbRunPushed();

    expect(QbHost::$ran)->toBe(['row:D']);
});

it('re-checks a row action against the record when the worker runs it', function () {
    Queue::fake();

    Livewire::test(QbHost::class)->call('executeTableAction', '1', 'stamp');

    // Voided between the click and the worker.
    QbRow::whereKey(1)->update(['status' => 'void']);

    qbRunPushed();

    expect(QbHost::$ran)->toBe([]);
});

it('re-checks a bulk action\'s own rules when the worker runs it', function () {
    Queue::fake();

    Livewire::test(QbHost::class)
        ->call('toggleRecordSelection', '1')
        ->call('executeBulkAction', 'recount');

    QbHost::$allowed = false;

    qbRunPushed();

    expect(QbHost::$ran)->toBe([]);
});

it('does not retry a half-done action, and bounds how long it may run', function () {
    $job = new RunActionJob(QbHost::class, 'recount', [1]);

    expect($job->tries)->toBe(1)
        ->and($job->timeout)->toBeGreaterThan(0)
        ->and(method_exists($job, 'failed'))->toBeTrue();
});

it('stores the failure for the user who started it, where they will read it', function () {
    // The default driver is `session`, which nobody reads on a worker.
    config()->set('wire-core.notifications.default', 'session');
    config()->set('auth.providers.users.model', QbUser::class);

    $user = QbUser::create(['id' => 7, 'name' => 'Ada']);

    $job = new RunActionJob(QbHost::class, 'recount', [1], actionType: 'bulk', initiator: new QueuedInitiator(7, 'web'));
    $job->failed(new RuntimeException('Ledger unavailable'));

    $row = DB::table('wire_notifications')->first();

    expect($row)->not->toBeNull()
        ->and($row->type)->toBe('error')
        ->and($row->notifiable_id)->toBe('7');
});

// ─── Uncapped bulk actions in the request ────────────────────────────────────

class QbStreamHost extends Component
{
    use WithTable;

    public static array $ran = [];

    public static int $loadedBeforeCallback = -1;

    public static int $retrieved = 0;

    public function table(Table $table): Table
    {
        return $table
            ->query(QbRow::query())
            ->paginated(false)
            ->bulkMaxRecords(null)
            ->columns([TextColumn::make('name')])
            ->bulkActions([
                // Walks the selection itself, as bulkMaxRecords(null) asks.
                BulkAction::make('walk')->action(function ($component) {
                    QbStreamHost::$loadedBeforeCallback = QbStreamHost::$retrieved;
                    $component->eachSelectedRecord(fn ($record) => QbStreamHost::$ran[] = $record->name);
                }),
                // Asks for $records, and gets them as before.
                BulkAction::make('collect')->action(function (EloquentCollection $records) {
                    QbStreamHost::$ran[] = $records->pluck('name')->implode(',');
                }),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

it('does not load an uncapped selection for a bulk action that walks it itself', function () {
    QbStreamHost::$ran = [];
    QbRow::retrieved(fn () => QbStreamHost::$retrieved++);

    $host = new QbStreamHost;
    $host->mountWithTable();
    $host->selectAllMatchingRecords();
    QbStreamHost::$retrieved = 0;

    $host->executeBulkAction('walk');

    expect(QbStreamHost::$loadedBeforeCallback)->toBe(0)
        ->and(QbStreamHost::$ran)->toBe(['A', 'B', 'C', 'D']);
});

it('still hands an uncapped selection to a bulk action that asks for its records', function () {
    QbStreamHost::$ran = [];

    $host = new QbStreamHost;
    $host->mountWithTable();
    $host->selectAllMatchingRecords();
    $host->executeBulkAction('collect');

    expect(QbStreamHost::$ran)->toBe(['A,B,C,D']);
});

// ─── How large a queued selection may be ─────────────────────────────────────

it('refuses a queued selection with more keys than a job may carry, before listing them', function () {
    Queue::fake();
    config()->set('wire-core.actions.queue.max_keys', 2);

    $keyQueries = 0;
    DB::listen(function ($query) use (&$keyQueries) {
        if (str_contains($query->sql, '__wire_chunk_key')) {
            $keyQueries++;
        }
    });

    Livewire::test(QbHost::class)
        ->call('selectAllMatchingRecords')
        ->call('executeBulkAction', 'recount')
        ->assertDispatched('table-notification', fn ($name, $params) => ($params['type'] ?? null) === 'error'
            && str_contains($params['message'] ?? '', '3'));

    Queue::assertNothingPushed();
    expect($keyQueries)->toBe(0);
});

it('keeps a job at the default key cap inside a queue\'s payload limit', function () {
    // SQS takes 256 kB; the default cap must fit it with room for the rest.
    $max = (int) config('wire-core.actions.queue.max_keys');
    $keys = range(10_000_000, 10_000_000 + $max - 1);

    $payload = serialize(new RunActionJob(QbHost::class, 'recount', $keys, actionType: 'bulk'));

    expect($max)->toBe(10000)
        ->and(strlen($payload))->toBeLessThan(200 * 1024);
});

it('freezes nothing when nothing is selected', function () {
    $host = new QbHost;
    $host->mountWithTable();

    expect($host->freezeSelectedRecordKeys())->toBe([]);
});
