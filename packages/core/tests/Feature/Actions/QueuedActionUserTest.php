<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\Concerns\InteractsWithActions;
use NyonCode\WireCore\Actions\Jobs\RunActionJob;
use NyonCode\WireCore\Exceptions\QueuedActionException;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;
use NyonCode\WireCore\Notifications\Contracts\NotificationDriver;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireCore\Notifications\NotificationManager;
use NyonCode\WireCore\Tests\Support\LegacyJobPayload;

/*
 * A queued action runs on a worker, where nobody is signed in. The user who
 * started it is carried as a key, signed in for the job, and signed out again —
 * so the action's own authorization sees them and the completion notice reaches
 * them instead of nobody.
 */

class QauUser extends Authenticatable
{
    protected $table = 'qau_users';

    protected $guarded = [];

    public $timestamps = false;
}

/** A host the job can rebuild and look the action up on. */
class QauHost
{
    public static array $seen = [];

    public function resolveActionByName(string $name): ?Action
    {
        return Action::make('report')->action(function () {
            QauHost::$seen[] = Auth::id();
        });
    }
}

/** The Livewire side: dispatches a queued action from a signed-in request. */
class QauLivewireHost extends Component
{
    use InteractsWithActions;

    public function resolveActionByName(string $name): ?Action
    {
        return Action::make('report')->queue()->action(fn () => null);
    }

    public function fire(): void
    {
        $this->executeActionPipeline($this->resolveActionByName('report'), ['data' => []], 'header', 'header');
    }

    protected function actionFrameCount(): int
    {
        return 0;
    }

    protected function pushActionFrame(array $frame): void {}

    protected function popActionFrame(): void {}

    protected function mountActionByName(string $name, array $arguments): void {}

    protected function actionFrameStatePath(int $depth): string
    {
        return '';
    }

    protected function getActionFrameState(int $depth, string $key, mixed $default = null): mixed
    {
        return $default;
    }

    protected function setActionFrameState(int $depth, string $key, mixed $value): void {}

    protected function readActionFrameData(int $depth): array
    {
        return [];
    }

    protected function setActionFrameData(int $depth, array $data): void {}

    protected function writeActionFrameData(int $depth, string $path, mixed $value): void {}

    protected function setHaltModalState(string $key, mixed $value): void {}

    protected function resolveActionForFrame(int $depth): array
    {
        return [null, null];
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    config()->set('auth.providers.users.model', QauUser::class);

    Schema::create('qau_users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    $this->ada = QauUser::create(['name' => 'Ada']);
    QauHost::$seen = [];
});

afterEach(function () {
    Schema::dropIfExists('qau_users');
    NotificationManager::reset();
});

it('carries the user who started a queued action into the job', function () {
    Queue::fake();

    $this->actingAs($this->ada);
    Livewire::test(QauLivewireHost::class)->call('fire');

    Queue::assertPushed(RunActionJob::class, fn (RunActionJob $job): bool => $job->initiator->id === $this->ada->getKey()
        && $job->initiator->guard === Auth::getDefaultDriver());
});

it('runs the job as that user and signs them out again afterwards', function () {
    $sentTo = [];

    NotificationManager::setDefaultDriver(new class($sentTo) implements NotificationDriver
    {
        public function __construct(public array &$sentTo) {}

        public function send(Notification $notification, mixed $livewireComponent = null): void
        {
            // Who the database driver would deliver to: the signed-in user.
            $this->sentTo[] = Auth::id();
        }
    });

    expect(Auth::check())->toBeFalse();

    (new RunActionJob(QauHost::class, 'report', [], [], 'Done.', new QueuedInitiator($this->ada->getKey(), 'web')))->handle();

    expect(QauHost::$seen)->toBe([$this->ada->getKey()])
        ->and($sentTo)->toBe([$this->ada->getKey()])
        // A worker runs the next job for somebody else.
        ->and(Auth::guard('web')->check())->toBeFalse();
});

it('refuses a job whose user no longer exists instead of running it as nobody', function () {
    expect(fn () => (new RunActionJob(QauHost::class, 'report', [], [], null, new QueuedInitiator(999, 'web')))->handle())
        ->toThrow(QueuedActionException::class, 'can no longer be signed in');

    expect(QauHost::$seen)->toBe([])
        ->and(Auth::guard('web')->check())->toBeFalse();
});

it('still runs a job queued before it carried an initiator, as nobody, the way it was queued', function () {
    // A job a release without the property left in a persistent queue: the
    // worker unserializes it without the constructor, and the property is unset.
    $job = LegacyJobPayload::without(new RunActionJob(QauHost::class, 'report', [], [], null, new QueuedInitiator($this->ada->getKey(), 'web')));

    $job->handle();

    expect(QauHost::$seen)->toBe([null])
        ->and(Auth::guard('web')->check())->toBeFalse();
});

it('signs the user out even when the action throws', function () {
    $host = new class
    {
        public function resolveActionByName(string $name): ?Action
        {
            return Action::make('boom')->action(fn () => throw new RuntimeException('boom'));
        }
    };
    app()->instance($host::class, $host);

    expect(fn () => (new RunActionJob($host::class, 'boom', [], [], null, new QueuedInitiator($this->ada->getKey(), 'web')))->handle())
        ->toThrow(RuntimeException::class, 'boom');

    expect(Auth::guard('web')->check())->toBeFalse();
});
