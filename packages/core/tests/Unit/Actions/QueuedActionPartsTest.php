<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\Jobs\RunActionJob;
use NyonCode\WireCore\Actions\Support\ActionCallbackInvoker;
use NyonCode\WireCore\Core\Actions\ActionContext;
use NyonCode\WireCore\Foundation\Attributes\QueuedState;
use NyonCode\WireCore\Foundation\Support\QueuedHostState;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;
use NyonCode\WireCore\Notifications\Contracts\NotificationDriver;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireCore\Notifications\NotificationManager;

/*
 * The parts a queued action is carried by: the host's own state, the records
 * read lazily, the notice sent from a worker, and the user it is for.
 */

enum QapWarehouse: string
{
    case North = 'north';
}

class QapRecord extends Model
{
    protected $table = 'qap_records';

    protected $guarded = [];

    public $timestamps = false;
}

class QapUser extends Authenticatable
{
    protected $table = 'qap_users';

    protected $guarded = [];

    public $timestamps = false;
}

trait QapTraitState
{
    public array $frameworkState = ['big' => true];
}

class QapHost
{
    use QapTraitState;

    public int $warehouse = 1;

    #[QueuedState]
    public ?QapWarehouse $region = null;

    public ?QapRecord $order = null;

    #[QueuedState]
    public ?EloquentCollection $lines = null;

    #[QueuedState]
    public array $tags = [];

    #[QueuedState]
    public ?object $service = null;

    /** Public, and must never reach a queue. */
    public string $apiToken = 'secret-token';

    public array $draft = ['iban' => 'CZ00 0000'];

    public function mount(int $warehouse = 1, ?QapRecord $order = null): void
    {
        $this->warehouse = $warehouse;
        $this->order = $order;
    }

    public static int $counter = 0;

    public static array $seen = [];

    public function resolveActionByName(string $name): ?Action
    {
        return Action::make('note')->action(fn () => QapHost::$seen[] = $this->warehouse);
    }
}

beforeEach(function () {
    Schema::create('qap_records', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });
    Schema::create('qap_users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    QapRecord::insert([['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']]);
    QapHost::$seen = [];
});

afterEach(function () {
    Schema::dropIfExists('qap_records');
    Schema::dropIfExists('qap_users');
    Schema::dropIfExists('wire_notifications');
    NotificationManager::reset();
});

// ─── The host's own state ───────────────────────────────────────────────────

it('carries the host\'s own public properties, models as identifiers, and leaves the rest', function () {
    $host = new QapHost;
    $host->warehouse = 7;
    $host->region = QapWarehouse::North;
    $host->order = QapRecord::find(2);
    $host->lines = QapRecord::all();
    $host->tags = ['a', ['b' => 1]];
    $host->service = new stdClass;

    $state = app(QueuedHostState::class)->capture($host);

    expect($state)->toHaveKeys(['warehouse', 'region', 'order', 'lines', 'tags'])
        ->not->toHaveKeys(['service', 'frameworkState', 'counter', 'seen', 'apiToken', 'draft']);

    // Through a queue: the payload is serialized.
    $state = unserialize(serialize($state));
    QapRecord::whereKey(2)->update(['name' => 'B, renamed']);

    $rebuilt = new QapHost;
    app(QueuedHostState::class)->restore($rebuilt, [...$state, 'nonsense' => 1, 'frameworkState' => []]);

    expect($rebuilt->warehouse)->toBe(7)
        ->and($rebuilt->region)->toBe(QapWarehouse::North)
        ->and($rebuilt->order->name)->toBe('B, renamed')
        ->and($rebuilt->lines->pluck('name')->all())->toBe(['A', 'B, renamed'])
        ->and($rebuilt->tags)->toBe(['a', ['b' => 1]])
        ->and($rebuilt->frameworkState)->toBe(['big' => true]);
});

it('leaves an array behind when something in it cannot travel', function () {
    $host = new QapHost;
    $host->tags = [new stdClass];

    expect(app(QueuedHostState::class)->capture($host))->not->toHaveKey('tags');
});

it('carries what mount() was given and what is marked, and nothing else', function () {
    $host = new QapHost;
    $host->mount(5, QapRecord::find(1));
    $host->apiToken = 'tok_live_123';

    $job = new RunActionJob(QapHost::class, 'note', [], actionType: 'header', hostState: app(QueuedHostState::class)->capture($host));
    $payload = serialize($job);

    expect($payload)->not->toContain('tok_live_123')
        ->not->toContain('CZ00 0000')
        ->and($job->hostState)->toHaveKeys(['warehouse', 'order']);

    // And the rebuilt host still finds its action and the rows it scoped.
    unserialize($payload)->handle();

    expect(QapHost::$seen)->toBe([5]);
});

it('is encrypted in the queue', function () {
    expect(new RunActionJob(QapHost::class, 'note'))->toBeInstanceOf(ShouldBeEncrypted::class);
});

it('rebuilds a queued action\'s host with that state', function () {
    $job = new RunActionJob(QapHost::class, 'note', [], actionType: 'header', hostState: ['warehouse' => 9]);
    $job->handle();

    expect(QapHost::$seen)->toBe([9]);
});

it('runs a job queued before kinds, state and chunks travelled', function () {
    $payload = serialize(new RunActionJob(QapHost::class, 'note', [], actionType: 'header', hostState: ['warehouse' => 9], chunkSize: 5, failureMessage: 'x'));

    // Strip the four properties, as an older release's payload lacks them.
    $count = 0;
    foreach (['actionType', 'hostState', 'chunkSize', 'failureMessage'] as $property) {
        $payload = preg_replace('/s:'.strlen($property).':"'.$property.'";(s:\d+:"[^"]*";|i:\d+;|N;|a:\d+:\{[^}]*\})/', '', $payload, 1, $stripped);
        $count += $stripped;
    }
    $payload = preg_replace_callback('/^O:(\d+):"([^"]+)":(\d+):/', fn ($m) => 'O:'.$m[1].':"'.$m[2].'":'.((int) $m[3] - $count).':', $payload);

    $legacy = unserialize($payload);
    $legacy->handle();

    expect($count)->toBe(4)
        ->and(QapHost::$seen)->toBe([1]);
});

// ─── Records read lazily ─────────────────────────────────────────────────────

it('knows which callbacks take a lazy set and which must be given a collection', function () {
    $invoker = app(ActionCallbackInvoker::class);

    expect($invoker->declares(fn ($records) => null, 'records'))->toBeTrue()
        ->and($invoker->declares(fn () => null, 'records'))->toBeFalse()
        ->and($invoker->acceptsLazy(fn () => null, 'records'))->toBeTrue()
        ->and($invoker->acceptsLazy(fn ($records) => null, 'records'))->toBeTrue()
        ->and($invoker->acceptsLazy(fn (iterable $records) => null, 'records'))->toBeTrue()
        ->and($invoker->acceptsLazy(fn (Enumerable $records) => null, 'records'))->toBeTrue()
        ->and($invoker->acceptsLazy(fn (Collection|LazyCollection $records) => null, 'records'))->toBeTrue()
        ->and($invoker->acceptsLazy(fn (Collection $records) => null, 'records'))->toBeFalse()
        ->and($invoker->acceptsLazy(fn (array $records) => null, 'records'))->toBeFalse()
        ->and($invoker->acceptsLazy(fn (Countable&Traversable $records) => null, 'records'))->toBeFalse();
});

it('gathers a lazy set when a context is asked for its records as a collection', function () {
    $context = new ActionContext(records: LazyCollection::make(fn () => yield from QapRecord::all()));

    expect($context->getRecords())->toBeInstanceOf(Collection::class)
        ->and($context->getRecords()->pluck('name')->all())->toBe(['A', 'B']);
});

// ─── Notices from a worker ───────────────────────────────────────────────────

function qapNotificationsTable(): void
{
    Schema::create('wire_notifications', function (Blueprint $t) {
        $t->ulid('id')->primary();
        $t->string('type');
        $t->string('notifiable_type');
        $t->string('notifiable_id');
        $t->json('data');
        $t->timestamp('read_at')->nullable();
        $t->timestamps();
    });
}

it('stores a worker\'s notice for the bell when the configured driver would hand it to no page', function () {
    config()->set('wire-core.notifications.default', 'session');
    qapNotificationsTable();
    $user = QapUser::create(['id' => 3, 'name' => 'Ada']);

    NotificationManager::sendFromQueue(Notification::success('Done.'), $user);

    expect(DB::table('wire_notifications')->where('notifiable_id', '3')->count())->toBe(1);
});

it('sends a worker\'s notice as configured when there is nowhere to store it, or storing is configured', function () {
    config()->set('wire-core.notifications.default', 'session');

    // No table: the configured driver, as before.
    NotificationManager::sendFromQueue(Notification::success('Done.'));

    qapNotificationsTable();
    config()->set('wire-core.notifications.default', 'database');
    app()->forgetInstance(NotificationDriver::class);
    $user = QapUser::create(['id' => 4, 'name' => 'Grace']);

    NotificationManager::sendFromQueue(Notification::success('Done.'), $user);

    expect(DB::table('wire_notifications')->count())->toBe(1);
});

// ─── The user it is for ──────────────────────────────────────────────────────

it('looks the initiator up without signing them in', function () {
    config()->set('auth.providers.users.model', QapUser::class);
    QapUser::create(['id' => 5, 'name' => 'Ada']);

    expect((new QueuedInitiator(5, 'web'))->user()?->name)->toBe('Ada')
        ->and((new QueuedInitiator)->user())->toBeNull()
        ->and((new QueuedInitiator(99, 'web'))->user())->toBeNull()
        ->and(auth()->check())->toBeFalse();
});

it('runs a bulk job on a host that cannot look records up, with no records', function () {
    (new RunActionJob(QapHost::class, 'note', [1, 2], actionType: 'bulk'))->handle();

    expect(QapHost::$seen)->toBe([1]);
});
