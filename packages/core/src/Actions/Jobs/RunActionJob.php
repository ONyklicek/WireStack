<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Jobs;

use Illuminate\Bus\Queueable as BusQueueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use NyonCode\WireCore\Actions\Concerns\HasLifecycle;
use NyonCode\WireCore\Actions\Support\ActionCallbackInvoker;
use NyonCode\WireCore\Core\Actions\ActionContext;
use NyonCode\WireCore\Core\Actions\ActionPipeline;
use NyonCode\WireCore\Core\Actions\ActionResult;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Exceptions\QueuedActionException;
use NyonCode\WireCore\Foundation\Support\QueuedHostState;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;
use Throwable;

/**
 * Runs one action on a worker.
 *
 * **What it carries is names and keys, never objects.** The host class, the
 * action's name, the record keys, the submitted form data — all scalars. Not the
 * action (it holds closures), not the models (they would be stale by the time
 * the job runs, and a bulk action over ten thousand of them would be a
 * megabyte of payload). The job rebuilds the host, asks it for the action by
 * name, and resolves the records fresh. That is ADR 0019's key-not-model rule
 * applied to the write path.
 *
 * **A queued action has no browser**, and that is stated rather than worked
 * around. The synchronous path hands a callback `$set`, `$close`, `$replace` and
 * the rest — every one an operation on a live modal stack. Here they are bound
 * to throw {@see QueuedActionException}, because a no-op would look like it
 * worked and the developer would find out from a user reporting that the modal
 * never closed.
 *
 * What a queued action reports with is a notification. By the time it finishes
 * the request that started it is gone, which is exactly what the database
 * notification driver is for — and what it is sent to when the configured
 * drivers would hand it to a page the worker does not have.
 *
 * **Every kind of action, at the scale it is queued for.** The job carries the
 * action's kind (row, bulk, header), because one name may mean a row action and
 * a bulk action at once. A bulk set is read on the worker a chunk of keys at a
 * time and reaches the callback as a `LazyCollection`, unless the callback's
 * `$records` is typed for a collection it must then be given whole. Before
 * anything runs, the host is asked again whether the action may run — as the
 * user who started it, against the record as it is now. The host is rebuilt
 * with the public properties it was mounted with ({@see $hostState}), so a
 * table whose query depends on them reads the same rows.
 *
 * It is tried once: a bulk action that failed at record 400 is not safe to start
 * again from record 1. `failed()` tells the user who started it.
 *
 * **Encrypted in the queue.** It carries the modal's form data and the host's
 * allowlisted properties ({@see QueuedHostState}), which stay unreadable in
 * the queue backend and in `failed_jobs`. Encrypted with the application key:
 * a job queued before the key is rotated is read with `APP_PREVIOUS_KEYS`, and
 * without that it cannot be decrypted and fails.
 */
class RunActionJob implements ShouldBeEncrypted, ShouldQueue
{
    use BusQueueable;
    use Dispatchable;
    use InteractsWithQueue;
    use SerializesModels;

    /** Tried once: an action that died halfway is not safe to start again. */
    public int $tries = 1;

    /** Seconds the worker lets it run — `wire-core.actions.queue.timeout`. */
    public int $timeout = 900;

    /**
     * @param  class-string  $host  The component that declares the action.
     * @param  string  $actionName  Looked up on the rebuilt host.
     * @param  array<int, mixed>  $recordKeys  Keys, not models — resolved fresh in the job.
     * @param  array<string, mixed>  $formData  Whatever the modal submitted.
     * @param  string|null  $completionMessage  Sent when the action finishes, if set.
     * @param  QueuedInitiator  $initiator  Who started it — signed in for the job's duration.
     * @param  string  $actionType  'row', 'bulk' or 'header' — which of the host's actions the name is.
     * @param  array<string, mixed>  $hostState  The host's own public properties, serialized for the queue.
     * @param  int|null  $chunkSize  Keys read per query on the worker; `wire-core.actions.queue.chunk` when null.
     * @param  string|null  $failureMessage  Sent to the initiator when the job fails.
     */
    public function __construct(
        public readonly string $host,
        public readonly string $actionName,
        public readonly array $recordKeys = [],
        public readonly array $formData = [],
        public readonly ?string $completionMessage = null,
        public readonly QueuedInitiator $initiator = new QueuedInitiator,
        public readonly string $actionType = 'row',
        public readonly array $hostState = [],
        public readonly ?int $chunkSize = null,
        public readonly ?string $failureMessage = null,
    ) {
        $this->timeout = max(1, (int) config('wire-core.actions.queue.timeout', 900));
    }

    /**
     * Run the action as the user who started it.
     *
     * A worker has nobody signed in, so without this an action that authorizes
     * against the user refused, and the completion notice — which the database
     * driver addresses to the signed-in user — went to nobody. They are signed
     * out again however the job ends: the worker's next job is somebody else's.
     */
    public function handle(): void
    {
        QueuedInitiator::carriedBy($this)->runAs(
            fn () => $this->run(),
            fn () => throw QueuedActionException::initiatorUnavailable($this->actionName, $this->host),
        );
    }

    /**
     * Tell the user who started it that it failed.
     *
     * Called by the worker once the job has failed for good, outside
     * {@see handle()} — so the initiator is looked up rather than signed in.
     * The exception itself is the queue's: it is in `failed_jobs` and the log.
     */
    public function failed(?Throwable $exception = null): void
    {
        $this->notify('error', $this->carried('failureMessage', null) ?? Trans::get('wire-core::messages.action_failed_queued', [
            'action' => $this->actionName,
        ]), QueuedInitiator::carriedBy($this)->user());
    }

    private function run(): void
    {
        $host = $this->resolveHost();
        $action = $this->resolveAction($host);
        $kind = $this->kind();
        $isRow = $kind === 'row';
        $record = $isRow ? ($this->resolveRecords($host, $action, false)->first()) : null;

        // Asked again, now: a permission revoked or a record voided between the
        // click and the worker is noticed here rather than acted through.
        if (! $this->mayRun($host, $action, $kind, $record)) {
            $this->notify('warning', Trans::get('wire-core::messages.action_queued_refused', [
                'action' => $this->actionName,
                'count' => (string) max(1, count($this->recordKeys)),
            ]));

            return;
        }

        $context = new ActionContext(actionName: $this->actionName, formData: $this->formData);

        // A row action is handed its record, the way a synchronous callback
        // receives it; a bulk action always its records, even when there is one.
        if ($isRow) {
            $context->record = $record;
        } else {
            $context->records = $this->resolveRecords($host, $action, true);
        }

        $context->set('queued', true);
        $context->set('component', $host);

        $transaction = null;

        if (method_exists($action, 'resolveTransactionConnection')) {
            $transaction = $action->resolveTransactionConnection($record);
        }

        if ($transaction !== null) {
            $context->set('transaction', $transaction);
        }

        $result = app(ActionPipeline::class)->execute(
            $context,
            fn (ActionContext $ctx): mixed => $this->runCallback($action, $ctx),
        );

        $this->reportCompletion($result);
    }

    /**
     * The kind of action. A job that says `row` — every job queued before kinds
     * travelled says so — is read by what it carries, the way those were: one
     * key is a row, several a set, none a header action.
     */
    private function kind(): string
    {
        $type = $this->carried('actionType', 'row');

        if (in_array($type, ['bulk', 'header'], true)) {
            return $type;
        }

        return match (count($this->recordKeys)) {
            0 => 'header',
            1 => 'row',
            default => 'bulk',
        };
    }

    /**
     * A property a job queued by an older release may not have: it is
     * unserialized without its constructor, so a property added since was
     * never set and reading it throws.
     */
    private function carried(string $property, mixed $default): mixed
    {
        $reflection = new \ReflectionProperty($this, $property);

        return $reflection->isInitialized($this) ? $reflection->getValue($this) : $default;
    }

    private function resolveHost(): object
    {
        if (! class_exists($this->host)) {
            throw QueuedActionException::unresolvableHost($this->host);
        }

        try {
            $host = app($this->host);
        } catch (Throwable) {
            throw QueuedActionException::unresolvableHost($this->host);
        }

        // Put back what the host was mounted with: a table whose query reads
        // `$this->order` would otherwise act on another order's rows.
        $state = $this->carried('hostState', []);

        if ($state !== []) {
            app(QueuedHostState::class)->restore($host, $state);
        }

        return $host;
    }

    private function resolveAction(object $host): object
    {
        // The host's own lookup, deliberately: a second copy here would drift
        // from whatever the host counts as a declared action — grouped actions
        // and behaviour-only record actions included.
        if (! method_exists($host, 'resolveActionByName')) {
            throw QueuedActionException::unresolvableHost($this->host);
        }

        // The name is looked up among the actions of the kind that was queued;
        // a job from before kinds travelled was always a row action's.
        $action = $host->resolveActionByName($this->actionName, $this->carried('actionType', 'row'));

        if ($action === null) {
            throw QueuedActionException::actionGone($this->actionName, $this->host);
        }

        return $action;
    }

    private function mayRun(object $host, object $action, string $kind, ?Model $record): bool
    {
        if (method_exists($host, 'authorizeQueuedAction')) {
            return $host->authorizeQueuedAction($action, $kind, $record);
        }

        return true;
    }

    /**
     * The records, read fresh — lazily, a chunk of keys at a time, when the
     * host can and the callback takes them that way.
     *
     * @return Collection<int, Model>|LazyCollection<int, Model>
     */
    private function resolveRecords(object $host, object $action, bool $lazy): Collection|LazyCollection
    {
        if ($this->recordKeys === []) {
            return collect();
        }

        if ($lazy && method_exists($host, 'lazyRecordsByKey')) {
            $records = $host->lazyRecordsByKey($this->recordKeys, $this->carried('chunkSize', null) ?? (int) config('wire-core.actions.queue.chunk', 500));
            $callback = method_exists($action, 'getActionCallback') ? $action->getActionCallback() : null;

            return $callback === null || app(ActionCallbackInvoker::class)->acceptsLazy($callback, 'records')
                ? $records
                : new EloquentCollection($records->all());
        }

        if (! method_exists($host, 'resolveRecordsByKey')) {
            return collect();
        }

        return new EloquentCollection($host->resolveRecordsByKey($this->recordKeys));
    }

    private function runCallback(object $action, ActionContext $context): mixed
    {
        $callback = method_exists($action, 'getActionCallback') ? $action->getActionCallback() : null;

        if ($callback === null) {
            return ActionResult::success();
        }

        return app()->call($callback, array_merge(
            $this->browserlessBindings(),
            array_filter([
                'record' => $context->record,
                'records' => $context->records,
                'data' => $context->formData,
                'action' => $action,
            ], fn (mixed $v): bool => $v !== null),
        ));
    }

    /**
     * The bindings a queued action does not get, bound to say so.
     *
     * @return array<string, callable>
     */
    private function browserlessBindings(): array
    {
        $refuse = fn (string $binding): callable => function () use ($binding): never {
            throw QueuedActionException::noBrowser($this->actionName, $binding);
        };

        return [
            'set' => $refuse('set'),
            'setParent' => $refuse('setParent'),
            'setFrame' => $refuse('setFrame'),
            'close' => $refuse('close'),
            'replace' => $refuse('replace'),
            'halt' => $refuse('halt'),
        ];
    }

    /**
     * Say it finished.
     */
    private function reportCompletion(ActionResult $result): void
    {
        if ($this->completionMessage === null) {
            return;
        }

        $this->notify($result->isSuccess() ? 'success' : 'error', $this->completionMessage);
    }

    /**
     * Reaches the Notifications module by class name rather than by import: both
     * live at L2, which may not see each other (ADR 0025), and this is the same
     * soft seam {@see HasLifecycle::resolveNotificationManagerClass()}
     * already uses. It also degrades the way that one does — a build without the
     * module simply reports nothing.
     */
    private function notify(string $type, string $message, ?Model $recipient = null): void
    {
        $manager = 'NyonCode\\WireCore\\Notifications\\NotificationManager';
        $notification = 'NyonCode\\WireCore\\Notifications\\Notification';

        // Unreachable here — Notifications ships with wire-core — and present
        // for the same reason HasLifecycle's resolver is: the seam has to
        // degrade for a build that strips the module.
        // @codeCoverageIgnoreStart
        if (! class_exists($manager)) {
            return;
        }
        // @codeCoverageIgnoreEnd

        $manager::sendFromQueue($notification::make($type, $message), $recipient);
    }
}
