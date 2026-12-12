<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionHalt;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\Contracts\ModalForm;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireCore\Actions\Jobs\RunActionJob;
use NyonCode\WireCore\Actions\ModalFooterAction;
use NyonCode\WireCore\Actions\Support\ActionCallbackInvoker;
use NyonCode\WireCore\Actions\Support\HaltRender;
use NyonCode\WireCore\Core\Actions\ActionContext;
use NyonCode\WireCore\Core\Actions\ActionPipeline;
use NyonCode\WireCore\Core\Actions\ActionResult;
use NyonCode\WireCore\Core\Events\ActionExecuted;
use NyonCode\WireCore\Core\Events\ActionExecuting;
use NyonCode\WireCore\Core\Events\ActionFailed;
use NyonCode\WireCore\Core\Plugin\HookDispatch;
use NyonCode\WireCore\Core\Plugin\Hooks\ActionExecutedPayload;
use NyonCode\WireCore\Core\Plugin\Hooks\ActionExecutingPayload;
use NyonCode\WireCore\Core\Plugin\HookTarget;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Exceptions\QueuedActionException;
use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireCore\Foundation\Contracts\ClassifiesComponentActions;
use NyonCode\WireCore\Foundation\Contracts\HasFieldActions;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireCore\Foundation\Support\QueuedHostState;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;
use NyonCode\WireCore\Infolists\Components\Entry;
use NyonCode\WireCore\Infolists\Components\RepeatableEntry;
use NyonCode\WireCore\Infolists\Infolist;
use NyonCode\WireCore\Modals\ModalStack;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireCore\Notifications\NotificationManager;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Canonical, form-agnostic action runtime shared by every action host
 * (wire-table's WithTable and the standalone WithActions host).
 *
 * This concern owns the lifecycle engine that used to live inside WithTable:
 * the reflection-based payload resolver, the Core ActionPipeline bridge
 * (before → action → after → halt → notification → redirect), plugin hooks,
 * lifecycle events, the halt-modal meta bag, and the read-only infolist
 * instance (Infolist ships in core).
 *
 * Everything form-related (validating and rendering a wire-forms Form, wizard
 * steps, footer form submits) lives one layer up in
 * NyonCode\WireForms\Concerns\InteractsWithActionForms, because wire-core must
 * not depend on wire-forms. Hosts compose both.
 *
 * State is stored behind small seams so a wire-table (StateContainer bag under
 * `modal.action.*`) and a plain Livewire component (public array props) can
 * both back the same engine without colliding on one page.
 */
trait InteractsWithActions
{
    /** @var Infolist|null Resolved Infolist instance for the current action modal */
    protected ?Infolist $actionModalInfolistInstance = null;

    /** @var array<string, mixed> Modal config cache — not a public Livewire property */
    protected array $actionModalConfigCache = [];

    /**
     * Arguments for a modal-less action currently executing, so `$arguments` is
     * available in its callback even though it has no frame on the stack. Modal
     * actions read their arguments from the top frame instead.
     *
     * @var array<string, mixed>
     */
    protected array $currentActionArguments = [];

    /**
     * Per-request counter bumped on every frame push and pop. A submit/footer
     * path captures it before running a callback and compares afterwards: any
     * change means the callback itself mutated the stack (opened a nested modal,
     * closed via `$close()`, or replaced the active one via `replaceMountedAction`),
     * so the auto-close step must stand down. Counting mutations — not comparing
     * frame counts — is what makes a pop+push replacement (net-zero count) still
     * read as "the callback handled the modal". Not a Livewire property, so it
     * resets to 0 each request and only ever reflects mutations within it.
     */
    protected int $actionStackVersion = 0;

    // ==========================================
    // Frame state seams (host-provided, depth-addressed)
    // ==========================================

    /**
     * Read a meta value (name, recordKey, isBulk, isHeaderAction, currentStep,
     * show, arguments, …) for the frame at the given stack depth.
     */
    abstract protected function getActionFrameState(int $depth, string $key, mixed $default = null): mixed;

    /**
     * Write a meta value for the frame at the given stack depth.
     */
    abstract protected function setActionFrameState(int $depth, string $key, mixed $value): void;

    /**
     * Replace the whole form-data bag of the frame at the given stack depth.
     *
     * @param  array<string, mixed>  $data
     */
    abstract protected function setActionFrameData(int $depth, array $data): void;

    /**
     * Resolve the action + record/selection context backing the frame at the
     * given stack depth. Returns `[null, null]` when the depth is out of range.
     *
     * @return array{0: Action|BulkAction|HeaderAction|null, 1: mixed}
     */
    abstract protected function resolveActionForFrame(int $depth): array;

    /**
     * Write a value into the halt-modal meta bag.
     */
    abstract protected function setHaltModalState(string $key, mixed $value): void;

    /**
     * Whether the confirmed pass still runs the action's `before()` hooks.
     *
     * Per request, not per component: the host sets it from the halt's own
     * `skipBeforeOnConfirm()` immediately before re-executing a confirmed
     * action, and the value dies with the request that read it.
     */
    protected bool $runBeforeCallbacksOnConfirm = false;

    /**
     * Re-run a confirmed action, honouring what the halt asked for its before
     * hooks. Hosts call this instead of reaching for the flag themselves.
     *
     * @param  array<string, mixed>  $haltContext  The halt's stored `context` bag.
     * @return mixed
     */
    protected function withHaltConfirmContext(array $haltContext, Closure $execute)
    {
        $this->runBeforeCallbacksOnConfirm = ($haltContext['skipBeforeOnConfirm'] ?? true) === false;

        try {
            return $execute();
        } finally {
            $this->runBeforeCallbacksOnConfirm = false;
        }
    }

    // ==========================================
    // Top-frame convenience (the active modal)
    // ==========================================

    /**
     * Read a meta value for the currently mounted (top) action.
     */
    protected function getMountedActionState(string $key, mixed $default = null): mixed
    {
        return $this->getActionFrameState($this->topActionFrameIndex(), $key, $default);
    }

    /**
     * Write a meta value for the currently mounted (top) action.
     */
    protected function setMountedActionState(string $key, mixed $value): void
    {
        $this->setActionFrameState($this->topActionFrameIndex(), $key, $value);
    }

    /**
     * The live form-data bag backing the active modal.
     *
     * @return array<string, mixed>
     */
    protected function getMountedActionFormData(): array
    {
        return $this->readActionFrameData($this->topActionFrameIndex());
    }

    /**
     * Replace the active modal's whole form-data bag.
     *
     * @param  array<string, mixed>  $data
     */
    protected function setMountedActionFormData(array $data): void
    {
        $this->setActionFrameData($this->topActionFrameIndex(), $data);
    }

    /**
     * Write a single dotted value into the active modal's form-data bag.
     */
    protected function setMountedActionFormDataValue(string $path, mixed $value): void
    {
        $this->writeActionFrameData($this->topActionFrameIndex(), $path, $value);
    }

    /**
     * Resolve the action backing the currently open (top) modal with its context.
     *
     * @return array{0: Action|BulkAction|HeaderAction|null, 1: mixed}
     */
    protected function resolveCurrentModalAction(): array
    {
        return $this->resolveActionForFrame($this->topActionFrameIndex());
    }

    // ==========================================
    // Modal stacking seams (host-provided storage)
    // ==========================================

    /**
     * How many action modals are currently open (0 = none). Each open modal is a
     * live frame; the top-most (highest depth) is the interactive one.
     */
    abstract protected function actionFrameCount(): int;

    /**
     * Append a new frame on top of the stack (becomes the active modal). The
     * frame carries its meta (name/currentStep/isBulk/…), its own form-data bag,
     * its record/context descriptor, and any caller `arguments`.
     *
     * @param  array<string, mixed>  $frame
     */
    abstract protected function pushActionFrame(array $frame): void;

    /**
     * Remove the top frame and clear that depth's non-serialized resolved
     * instances (form/infolist/config). When frames remain, the new top becomes
     * the active modal (its parent naturally resumes, live). When the stack
     * empties, the host performs a full teardown.
     */
    abstract protected function popActionFrame(): void;

    /**
     * The Livewire binding base for the frame at the given stack depth
     * (0 = bottom-most). Fields, wire:model, and validation all namespace under
     * this path, so each level is an independently bound, reactive form.
     *
     * Standalone host → `mountedActions.{depth}.data`;
     * table host → `tableState.modal.actions.{depth}.data`.
     */
    abstract protected function actionFrameStatePath(int $depth): string;

    /**
     * Write a dotted value into a frame's form-data bag by depth. No-op when the
     * depth is out of range (e.g. `$setParent` at the root). Backs the
     * `$set`/`$setParent`/`$setFrame` callback bindings that let a nested action
     * return data into an ancestor form.
     */
    abstract protected function writeActionFrameData(int $depth, string $path, mixed $value): void;

    /**
     * Read a frame's form-data bag by depth. Returns an empty array when the
     * depth is out of range.
     *
     * @return array<string, mixed>
     */
    abstract protected function readActionFrameData(int $depth): array;

    /**
     * Resolved modal render config for every open frame, ordered bottom-first, so
     * the view can layer each live modal at its stack depth. The top-most entry
     * is the active modal; the rest render live but click-inert behind it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMountedActionModals(): array
    {
        $modals = [];

        // One entry per open frame, index === stack depth. A frame whose action
        // no longer resolves (e.g. removed from the registry between requests)
        // yields an empty config rather than being skipped, so the view keeps its
        // depth/z-index alignment with getActionModalFormInstanceForDepth().
        for ($depth = 0; $depth < $this->actionFrameCount(); $depth++) {
            [$action, $context] = $this->resolveActionForFrame($depth);

            $modals[] = $action === null ? [] : $action->getModalConfig($context);
        }

        return $modals;
    }

    /**
     * The stack depth of the active (top-most) modal, or -1 when none is open.
     */
    protected function topActionFrameIndex(): int
    {
        return $this->actionFrameCount() - 1;
    }

    /**
     * Guard the modal stack depth before mounting another action. Returns false
     * when opening one more would exceed {@see ModalStack::MAX_DEPTH} (a
     * runaway-re-entrancy guard, not a UX limit); true when the caller may mount.
     */
    protected function canMountAnotherActionFrame(): bool
    {
        return $this->actionFrameCount() < ModalStack::MAX_DEPTH;
    }

    /**
     * Depth-first match of an action (and its inline nested actions declared via
     * `HasModal::registerActions()`) by name. Lets a modal opened from within
     * another resolve a nested action without it being registered at the top
     * level. Works across every action kind (row {@see Action}, {@see HeaderAction},
     * {@see BulkAction}) since `registerActions()` lives on the shared
     * {@see BaseAction}; callers filter the result to
     * the kind they expect. Shared by the standalone host's `resolveAction()` and
     * wire-table's `findAction()`/`findHeaderAction()`/`findBulkAction()`.
     *
     * `$context` is the record the lookup is for, when the caller has one: a
     * nested action is only reachable through a parent the user may run on it.
     */
    protected function matchRegisteredAction(BaseAction $action, string $name, mixed $context = null): ?BaseAction
    {
        if ($action->getName() === $name) {
            return $action;
        }

        // A nested action is reached through its parent, so it is reachable
        // only where the parent is: mounting it by name must not skip the
        // parent's own authorization, visibility or disabled state.
        if (! $action->canExecute($context) || $action->isDisabled($context)) {
            return null;
        }

        foreach ($action->getRegisteredActions() as $nested) {
            if ($nested instanceof BaseAction) {
                $found = $this->matchRegisteredAction($nested, $name, $context);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * Common callback bindings injected into every action/footer callback so a
     * nested modal can compose freely: write its own frame, an ancestor frame, or
     * an arbitrary depth; read the parent; open more actions; or close itself.
     *
     * Because all frames are state of one Livewire component, any write
     * re-renders every open modal — so a `$setParent(...)` from a child is
     * immediately reflected in the (live, but click-inert) parent form.
     *
     * @return array<string, mixed>
     */
    /**
     * Hand the action to a worker and tell the user it is on its way.
     *
     * Carries names and keys only — see {@see RunActionJob} for why. The
     * "started" notification is immediate and transient; the one that matters
     * arrives when the job finishes, which is what the database driver is for.
     *
     * The kind travels with the name, because a row action and a bulk action
     * may share one; and the host's own public properties travel with it, so a
     * table whose query depends on what `mount()` was given reads the same rows
     * on the worker ({@see QueuedHostState}).
     *
     * @param  array<int, mixed>  $recordIds
     * @param  array<string, mixed>  $data
     * @param  string  $actionType  'row', 'bulk' or 'header'
     */
    protected function dispatchQueuedAction(object $action, array $recordIds, array $data, string $actionType = 'row'): void
    {
        // Refused here, in the request, rather than on the worker after the
        // user has been told the action is on its way.
        if (! method_exists($this, 'resolveActionByName')) {
            throw QueuedActionException::hostCannotQueue($action->getName(), static::class);
        }

        // Who started it travels as a key: the worker signs them in for the
        // job, so the action's own checks see them and the completion notice
        // is theirs rather than nobody's.
        $job = new RunActionJob(
            host: static::class,
            actionName: $action->getName(),
            recordKeys: $recordIds,
            formData: $data,
            completionMessage: $this->queuedActionCompletionMessage($action),
            initiator: QueuedInitiator::current(),
            actionType: $actionType,
            hostState: app(QueuedHostState::class)->capture($this),
            failureMessage: $this->queuedActionFailureMessage($action),
        );

        $connection = method_exists($action, 'getQueueConnection') ? $action->getQueueConnection() : null;
        $queue = method_exists($action, 'getQueueName') ? $action->getQueueName() : null;

        dispatch($job->onConnection($connection)->onQueue($queue));

        $this->sendActionNotification(Notification::info(
            Trans::get('wire-core::messages.action_queued', ['action' => $action->getLabel() ?? $action->getName()])
        ));
    }

    /** What the completion notification says. Override to say something better. */
    protected function queuedActionCompletionMessage(object $action): string
    {
        return Trans::get('wire-core::messages.action_queued_done', [
            'action' => $action->getLabel() ?? $action->getName(),
        ]);
    }

    /** What the user who queued it is told when the job fails for good. */
    protected function queuedActionFailureMessage(object $action): string
    {
        $configured = $action->getFailureNotificationMessage();

        return $configured !== null && $configured !== ''
            ? $configured
            : Trans::get('wire-core::messages.action_failed_queued', ['action' => $action->getLabel() ?? $action->getName()]);
    }

    protected function actionCallbackBindings(): array
    {
        return [
            'set' => function (string $path, mixed $value): void {
                $this->writeActionFrameData($this->topActionFrameIndex(), $path, $value);
            },
            // `$setParent` on the bottom-most (root) modal is a safe no-op: there
            // is no parent frame, so writeActionFrameData(-1, …) writes nowhere.
            'setParent' => function (string $path, mixed $value): void {
                $this->writeActionFrameData($this->topActionFrameIndex() - 1, $path, $value);
            },
            'setFrame' => function (int $depth, string $path, mixed $value): void {
                $this->writeActionFrameData($depth, $path, $value);
            },
            'parentData' => $this->readActionFrameData($this->topActionFrameIndex() - 1),
            'arguments' => $this->getMountedActionState('arguments', $this->currentActionArguments),
            'close' => function (): void {
                $this->closeMountedAction();
            },
            // Swap the active modal for another in place (parents untouched).
            'replace' => function (string $name, array $arguments = []): void {
                $this->replaceMountedAction($name, $arguments);
            },
            // Close this modal and its parents — the whole stack, or up to (and
            // including) the nearest ancestor with the given action name.
            'cancelParents' => function (?string $upTo = null): void {
                $this->cancelParentActions($upTo);
            },
            'component' => $this,
        ];
    }

    // ==========================================
    // Lifecycle hooks (overridable)
    // ==========================================

    /**
     * Collect the primary keys involved in an action execution, for events and
     * plugin hooks. Defaults to the model's own key; wire-table overrides this
     * to honour a custom table primary key.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, mixed>
     */
    protected function resolveActionRecordIds(array $payload): array
    {
        // A set frozen into its keys (a queued or streamed bulk action) says
        // them itself; reading them off the records would load every one.
        if (isset($payload['recordKeys']) && is_array($payload['recordKeys'])) {
            return array_values($payload['recordKeys']);
        }

        if (isset($payload['record']) && is_object($payload['record']) && method_exists($payload['record'], 'getKey')) {
            return [$payload['record']->getKey()];
        }

        if (isset($payload['records']) && is_iterable($payload['records'])) {
            $ids = [];
            foreach ($payload['records'] as $record) {
                if (is_object($record) && method_exists($record, 'getKey')) {
                    $ids[] = $record->getKey();
                }
            }

            return $ids;
        }

        return [];
    }

    /**
     * Called after a successful (non-halting) action. Hosts override to refresh
     * their own caches (wire-table invalidates the cached table instance).
     */
    protected function afterActionExecuted(): void
    {
        // No-op by default.
    }

    /**
     * Deliver an action notification. Defaults to the configured notification
     * driver; wire-table overrides to route through its own driver.
     */
    protected function sendActionNotification(Notification $notification): void
    {
        NotificationManager::send($notification);
    }

    /**
     * Offer to take an action's result back (BaseAction::undoable()), and say
     * whether a notice carrying the offer was sent. The engine has nothing it
     * can restore; a host that can — the table, for soft-deleted records —
     * overrides this.
     */
    protected function offerActionUndo(mixed $action, mixed $context): bool
    {
        return false;
    }

    /**
     * Give the form-hosting layer a chance to attach a Form instance to a halt
     * modal. No-op in core (form-free); overridden by InteractsWithActionForms.
     */
    protected function resolveHaltModalForm(ActionHalt $halt): void
    {
        // No-op — the wire-forms layer wires up the halt-modal Form instance.
    }

    /**
     * The stable identifier reported in lifecycle events. Defaults to the
     * component class; hosts may override.
     */
    protected function actionEventSourceId(): string
    {
        return static::class;
    }

    // ==========================================
    // Payload resolver
    // ==========================================

    /**
     * Invoke an action callback resolving its parameters by name from the
     * payload (`$record`, `$records`, `$data`, `$set`, `$get`, `$halt`,
     * `$component`, …), falling back to declared defaults.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function invokeActionCallback(callable $callback, array $payload): mixed
    {
        // Delegated rather than kept: `ComponentActionRunner` runs action
        // callbacks for surfaces that cannot reach this trait (a widget's header
        // button), and a second copy of one calling convention diverges — with
        // the copy being the one nobody has exercised.
        return app(ActionCallbackInvoker::class)->invoke($callback, $payload);
    }

    /**
     * Convert an action payload to a Core ActionContext.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function payloadToContext(array $payload, string $actionName): ActionContext
    {
        return new ActionContext(
            record: $payload['record'] ?? null,
            records: $payload['records'] ?? null,
            formData: $payload['data'] ?? [],
            actionName: $actionName,
        );
    }

    /**
     * Convert an ActionContext back to a named-parameter payload for
     * reflection-based callbacks.
     *
     * @return array<string, mixed>
     */
    protected function contextToPayload(ActionContext $ctx): array
    {
        $payload = [];

        if ($ctx->record !== null) {
            $payload['record'] = $ctx->record;
        }
        if ($ctx->records !== null) {
            $payload['records'] = $ctx->records;
        }
        $payload['data'] = $ctx->formData;

        return $payload;
    }

    // ==========================================
    // Pipeline
    // ==========================================

    /**
     * Generalized action execution pipeline.
     *
     * Delegates to the Core ActionPipeline with adapter closures that bridge
     * ActionContext to the named-parameter reflection-based callbacks.
     *
     * @param  Action|BulkAction|HeaderAction  $action  The action to execute
     * @param  array<string, mixed>  $payload  Named arguments for callbacks (record/records/data/…)
     * @param  string  $haltKey  Key for the halt modal ('__bulk__', '__header__', or a record key)
     * @param  string  $actionType  'row', 'bulk', or 'header'
     * @param  bool  $confirmed  Whether this is a confirmed re-execution
     * @return Response|null The file the callback returned for the browser to
     *                       download. Livewire delivers a download only from the
     *                       return value of the method the browser called, so
     *                       every public entry point that reaches this returns it.
     */
    protected function executeActionPipeline(
        mixed $action,
        array $payload,
        string $haltKey,
        string $actionType,
        bool $confirmed = false,
    ): ?Response {
        // A disabled action is shown but must not run: the button only looks
        // inert, and a crafted `wire:click` (or a stale one, rendered before the
        // action turned disabled) reaches this pipeline all the same.
        if (method_exists($action, 'isDisabled') && $action->isDisabled($payload['record'] ?? null)) {
            return null;
        }

        $data = $payload['data'] ?? [];
        $sourceId = $this->actionEventSourceId();

        $recordIds = $this->resolveActionRecordIds($payload);

        // Plugin hook: action.executing (hooks modify before event reports)
        //
        // One of the seven legacy names, so both dispatchers run. The guard is
        // HookDispatch's, and with it the `hasHook()` short-circuit this site
        // never had: it used to build two payloads and a context on every action
        // in an application that registered no callback at all.
        $manager = HookDispatch::manager(Hook::ActionExecuting);

        if ($manager !== null) {
            // The host is this component, which is what a scoped callback is
            // addressed by — its class, or the registry key it declares.
            $hookTarget = HookTarget::for('action', $this);

            $manager->runHook('action.executing', [
                'action' => $action,
                'actionName' => $action->getName(),
                'actionType' => $actionType,
                'recordIds' => $recordIds,
                'data' => $data,
                'component' => $this,
            ], $hookTarget);

            $preContext = $this->payloadToContext($payload, $action->getName());
            $manager->runTypedHook(
                'action.executing',
                new ActionExecutingPayload(
                    actionName: $action->getName(),
                    context: $preContext,
                    actionType: $actionType,
                    component: $this,
                    target: $hookTarget,
                ),
            );
        }

        // Dispatch ActionExecuting event (after hooks — reports final state)
        event(new ActionExecuting($sourceId, $action->getName(), $recordIds));

        // A queued action leaves here and finishes on a worker. Checked before
        // the context is built, because everything below it — the modal frames,
        // the wrapped before/after callbacks, the halt plumbing — is browser
        // work a job has no use for.
        if (method_exists($action, 'isQueued') && $action->isQueued()) {
            $this->dispatchQueuedAction($action, $recordIds, $data, $actionType);

            return null;
        }

        // Build ActionContext
        $context = $this->payloadToContext($payload, $action->getName());
        $context->set('confirmed', $confirmed);
        $context->set('actionType', $actionType);
        $context->set('haltKey', $haltKey);
        $context->set('component', $this);

        // Only asked when the action wants one: the first record of a lazily
        // read set is a query of its own.
        if ($action->runsInTransaction()) {
            $context->set('transaction', $action->resolveTransactionConnection($this->firstActionRecord($payload)));
        }

        // Wrap before callbacks as adapter closures.
        //
        // The confirmed pass skips them by default because a halt is normally
        // raised *in* a before hook: re-running it would raise the same halt
        // again and the confirmation would never get past itself. A hook that
        // guards its own halt with `$confirmed` can ask for the other behaviour
        // with `ActionHalt::skipBeforeOnConfirm(false)`, which is what the host
        // reads off the halt context into the flag below before re-executing.
        if ((! $confirmed || $this->runBeforeCallbacksOnConfirm) && $action->hasBeforeCallbacks()) {
            $wrappedBefore = [];
            foreach ($action->getBeforeCallbacks() as $i => $beforeCallback) {
                $wrappedBefore[] = function (ActionContext $ctx) use ($action, $beforeCallback, $i): mixed {
                    $this->invokeActionCallback($beforeCallback, array_merge(
                        $this->actionCallbackBindings(),
                        $this->contextToPayload($ctx),
                        // Read from the context, not hardcoded: a before hook only
                        // ever ran on the first pass, so `false` was true by
                        // construction — and stayed wrong the moment a halt asked
                        // for these hooks on the confirmed pass, where a hook that
                        // guards its halt with `$confirmed` would halt again.
                        ['action' => $action, 'confirmed' => $ctx->get('confirmed', false)],
                    ));

                    $pendingHalt = $action->consumePendingHalt();
                    if ($pendingHalt) {
                        $pendingHalt->source('before', $i);
                        $ctx->set('pendingHalt', $pendingHalt);

                        return false; // Signals BeforeCallbacksStage to halt
                    }

                    return true;
                };
            }
            $context->set('beforeCallbacks', $wrappedBefore);
        }

        // Wrap after callbacks
        if ($action->hasAfterCallbacks()) {
            $wrappedAfter = [];
            foreach ($action->getAfterCallbacks() as $i => $afterCallback) {
                $wrappedAfter[] = function (ActionContext $ctx, ActionResult $result) use ($action, $afterCallback, $i): void {
                    $this->invokeActionCallback($afterCallback, array_merge(
                        $this->actionCallbackBindings(),
                        $this->contextToPayload($ctx),
                        ['action' => $action, 'result' => $result, 'confirmed' => $ctx->get('confirmed', false)],
                    ));

                    $pendingHalt = $action->consumePendingHalt();
                    if ($pendingHalt) {
                        $pendingHalt->source('after', $i);
                        $ctx->set('pendingHalt', $pendingHalt);
                    }
                };
            }
            $context->set('afterCallbacks', $wrappedAfter);
        }

        // Main action closure for the pipeline
        $mainAction = function (ActionContext $ctx) use ($action): mixed {
            $callback = $action->getActionCallback();
            if (! $callback) {
                return ActionResult::success();
            }

            $halt = fn () => ActionHalt::make();
            $result = $this->invokeActionCallback($callback, array_merge(
                $this->actionCallbackBindings(),
                $this->contextToPayload($ctx),
                ['halt' => $halt, 'confirmed' => $ctx->get('confirmed', false)],
            ));

            if ($result instanceof ActionHalt) {
                $result->source('action');
                $ctx->set('pendingHalt', $result);

                return ActionResult::halt();
            }

            return ActionResult::from($result);
        };

        // Execute through Core ActionPipeline
        //
        // A throw anywhere inside — a before hook, the callback, an after hook —
        // is the action failing, not the request: it is reported, announced and
        // told to the user instead of reaching them as an error page. What the
        // user can act on (a validation error, an abort, a denied gate) is
        // theirs to see and goes through untouched.
        $pipeline = app(ActionPipeline::class);

        try {
            $pipelineResult = $pipeline->execute($context, $mainAction);
        } catch (Throwable $exception) {
            if ($this->shouldRethrowActionException($exception)) {
                throw $exception;
            }

            $this->failAction($action, $payload, $recordIds, $sourceId, $exception);

            return null;
        }

        // Check for pending halt
        $pendingHalt = $context->get('pendingHalt');
        if ($pendingHalt instanceof ActionHalt) {
            $this->showHaltModal($haltKey, $action->getName(), $pendingHalt, $data, $actionType);

            return null;
        }

        // Resulting notification: an explicit ActionResult notification wins;
        // otherwise fall back to the action's declarative success/failure
        // notification config (fires only when a message is configured, so
        // actions without one stay silent).
        $notification = $context->get('notification');

        // A host that can take the result back sends its own notice, with the
        // Undo on it, in place of the configured one.
        if (! $notification && $pipelineResult->isSuccess() && $this->offerActionUndo($action, $payload['record'] ?? $payload['records'] ?? null)) {
            // Sent.
        } elseif ($notification) {
            $this->sendActionNotification(
                Notification::make(
                    $notification['type'] ?? 'success',
                    $notification['message'],
                ),
            );
        } else {
            $notificationContext = $payload['record'] ?? $payload['records'] ?? null;
            $isSuccess = $pipelineResult->isSuccess();

            $configuredMessage = $isSuccess
                ? (method_exists($action, 'getSuccessNotificationMessage') ? $action->getSuccessNotificationMessage($notificationContext) : null)
                : (method_exists($action, 'getFailureNotificationMessage') ? $action->getFailureNotificationMessage($notificationContext) : null);

            if ($configuredMessage !== null && $configuredMessage !== '') {
                $this->sendActionNotification(
                    Notification::make($isSuccess ? 'success' : 'error', $configuredMessage),
                );
            }
        }

        // Handle redirect from pipeline
        $redirect = $context->get('redirect');
        if ($redirect) {
            $this->redirect($redirect);
        }

        // Post-action: bulk deselection
        if ($actionType === 'bulk'
            && method_exists($action, 'shouldDeselectRecordsAfterCompletion')
            && $action->shouldDeselectRecordsAfterCompletion()
            && method_exists($this, 'deselectAllRecords')) {
            $this->deselectAllRecords();
        }

        $this->handleActionSuccess($action, $payload['record'] ?? $payload['records'] ?? null);

        // Plugin hook: action.executed
        $manager = HookDispatch::manager(Hook::ActionExecuted);

        if ($manager !== null) {
            $hookTarget = HookTarget::for('action', $this);

            $manager->runHook('action.executed', [
                'action' => $action,
                'actionName' => $action->getName(),
                'actionType' => $actionType,
                'recordIds' => $recordIds,
                'result' => $pipelineResult,
                'component' => $this,
            ], $hookTarget);

            $manager->runTypedHook(
                'action.executed',
                new ActionExecutedPayload(
                    actionName: $action->getName(),
                    context: $context,
                    result: $pipelineResult,
                    actionType: $actionType,
                    component: $this,
                    target: $hookTarget,
                ),
            );
        }

        // Dispatch ActionExecuted event
        event(new ActionExecuted($sourceId, $action->getName(), $recordIds, $pipelineResult->isSuccess()));

        return $pipelineResult->download;
    }

    /**
     * Report a failed action, tell the user, and announce it.
     *
     * The exception goes to the application's handler first, so it is logged
     * (and faked in a test) exactly like any other. The user sees the action's
     * configured failure notification, or a generic one naming the action —
     * never nothing: the callback may have written part of what it meant to.
     * `ActionFailed` carries the exception; `ActionExecuted` follows with
     * `success: false` so a listener pairing it with `ActionExecuting` closes.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, mixed>  $recordIds
     */
    protected function failAction(mixed $action, array $payload, array $recordIds, string $sourceId, Throwable $exception): void
    {
        report($exception);

        $message = $action->getFailureNotificationMessage($payload['record'] ?? $payload['records'] ?? null);

        $this->sendActionNotification(Notification::error(
            $message !== null && $message !== ''
                ? $message
                : Trans::get('wire-core::messages.action_failed', ['action' => $action->getLabel() ?? $action->getName()]),
        ));

        // Whatever the callback wrote before it threw is on the page's next
        // render, not the cached one.
        $this->afterActionExecuted();

        event(new ActionFailed($sourceId, $action->getName(), $recordIds, $exception));
        event(new ActionExecuted($sourceId, $action->getName(), $recordIds, false));
    }

    /**
     * Whether an exception thrown by an action is the user's to see rather than
     * the action's failure: field errors, an `abort()`, a denied gate, a
     * response the callback threw on purpose. A host that wants every exception
     * to reach the handler untouched overrides this to return true.
     */
    protected function shouldRethrowActionException(Throwable $exception): bool
    {
        return $exception instanceof ValidationException
            || $exception instanceof AuthorizationException
            || $exception instanceof HttpExceptionInterface
            || $exception instanceof HttpResponseException;
    }

    /**
     * The record an action acts on, or the first of its set — what decides the
     * connection a transactional action opens its transaction on.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function firstActionRecord(array $payload): mixed
    {
        if (isset($payload['record'])) {
            return $payload['record'];
        }

        $records = $payload['records'] ?? null;

        if (is_iterable($records)) {
            foreach ($records as $record) {
                return $record;
            }
        }

        return null;
    }

    /**
     * Show the halt modal with dynamic configuration. Meta lives in core; the
     * optional halt Form instance is wired up by the form-hosting layer.
     *
     * @param  array<string, mixed>  $formData
     */
    protected function showHaltModal(
        string $recordKey,
        string $actionName,
        ActionHalt $halt,
        array $formData = [],
        string $actionType = 'row',
    ): void {
        $this->setHaltModalState('recordKey', $recordKey);
        $this->setHaltModalState('actionName', $actionName);
        $this->setHaltModalState('config', $halt->toArray()['modal']);
        $this->setHaltModalState('formData', $halt->getModalFormData() ?? $formData);
        $this->setHaltModalState('actionType', $actionType);
        $this->setHaltModalState('context', $halt->toArray()['context'] ?? []);

        $this->resolveHaltModalForm($halt);

        $this->setHaltModalState('show', true);

        // Drawn by the host's view, never by the island a call targeted.
        HaltRender::force($this);
    }

    /**
     * Handle post-action success: host cache refresh and success redirects.
     */
    protected function handleActionSuccess(mixed $action, mixed $record = null): void
    {
        $this->afterActionExecuted();

        if (method_exists($action, 'getSuccessRedirectUrl')) {
            $redirectUrl = $action->getSuccessRedirectUrl($record);
            if ($redirectUrl) {
                $this->redirect($redirectUrl);
            }
        }
    }

    // ==========================================
    // Footer actions (form-free part)
    // ==========================================

    /**
     * Run a custom modal footer action declared via Action::modalFooterActions().
     *
     * The callback receives the live form-data bag as `$data` plus a `$set`
     * writer, `$component`, and the modal's `$context`/`$record`/`$records`.
     * When the footer action opts into `submitsForm()`, the form is validated
     * first (delegated to the form-hosting layer) so validation errors surface
     * before the callback runs.
     */
    public function callModalFooterAction(string $name): void
    {
        [$action, $context] = $this->resolveCurrentModalAction();

        if ($action === null) {
            return;
        }

        $footer = null;
        foreach ($action->getModalFooterActions() as $candidate) {
            if ($candidate instanceof ModalFooterAction && $candidate->getName() === $name) {
                $footer = $candidate;
                break;
            }
        }

        $isBulk = (bool) $this->getMountedActionState('isBulk');
        $isHeader = (bool) $this->getMountedActionState('isHeaderAction');
        // A footer button acts on the frame's record; a bulk or header frame
        // has none to judge a record-scoped rule by.
        $record = (! $isBulk && ! $isHeader) ? $context : null;

        // The call names a button; it runs only one the user could have
        // clicked — on an action they may still run, and not hidden, refused
        // or disabled itself.
        if ($footer === null
            || ! $action->canExecute($record) || $action->isDisabled($record)
            || ! $footer->canExecute($record) || $footer->isDisabled($record)) {
            return;
        }

        // A bulk frame's context is the records the host lets its action run on
        // (a table leaves the refused ones out when it resolves the frame). With
        // none left there is nothing the button may act on.
        if ($isBulk && (! is_countable($context) || count($context) === 0)) {
            return;
        }

        if ($footer->shouldSubmitForm()) {
            // Surfaces validation errors (throws ValidationException) before the callback.
            $this->validateMountedActionForm();
        }

        $callback = $footer->getActionCallback();

        // Snapshot the stack version before the callback runs: a footer callback
        // may open a nested modal, close itself via $close(), or replace the
        // active one — in any of those cases the callback already settled the
        // modal state and we must NOT auto-close on top of it.
        $stackVersionBefore = $this->actionStackVersion;

        if ($callback !== null) {
            // Dehydrated for a footer action that submits the form — the same
            // condition that decides whether it is validated, because both mark
            // the click as a hand-over rather than a helper. A footer action that
            // does not submit works on live state ($get/$set see the raw bag),
            // and must not trigger a transform with a side effect on the way.
            $formData = $footer->shouldSubmitForm()
                ? $this->dehydrateMountedActionFormData($this->getMountedActionFormData())
                : $this->getMountedActionFormData();

            $this->invokeActionCallback($callback, array_merge($this->actionCallbackBindings(), [
                'data' => $formData,
                'context' => $context,
                'record' => (! $isBulk && ! $isHeader) ? $context : null,
                'records' => $isBulk ? $context : null,
            ]));
        }

        if ($footer->shouldCloseModal() && $this->actionStackVersion === $stackVersionBefore) {
            $this->closeMountedAction();
        }
    }

    /**
     * Validate the current action modal's Form, if any. No-op in core; the
     * wire-forms layer overrides this to run wire-forms validation.
     */
    protected function validateMountedActionForm(): void
    {
        // No-op — the form-hosting layer validates the wire-forms Form.
    }

    /**
     * The active modal's form data on its way to an action callback.
     *
     * The write-path counterpart of {@see validateMountedActionForm()}, and the
     * same seam: no-op in core, because only the form-hosting layer knows what a
     * field is. It exists so a modal form and a saved form agree — a cleared
     * select reaches the callback as null rather than '', a date in its storage
     * format, an upload as a stored path.
     *
     * Applied once, where the data is handed over — never written back into the
     * frame's state bag, which still holds what the browser is bound to. A footer
     * action that does not submit the form is not a hand-over and does not get
     * it: it works on live state, like `$get`/`$set` do.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function dehydrateMountedActionFormData(array $data): array
    {
        // No-op — the form-hosting layer applies each field's dehydration.
        return $data;
    }

    /**
     * Close the currently mounted action. When a parent modal is suspended behind
     * it, the parent is resumed into the active slot instead of clearing (modal
     * stacking). Hosts override with their concrete teardown (clearing meta bag,
     * form/infolist instances, caches).
     */
    protected function closeMountedAction(): void
    {
        // Pop the top frame. When frames remain, the new top becomes active and
        // its parent resumes live; when the stack empties the host tears down.
        $this->popActionFrame();

        // The active-slot resolved instances are re-resolved for the new top.
        $this->actionModalInfolistInstance = null;
        $this->actionModalConfigCache = [];
    }

    /**
     * Replace the active (top) modal in place with another action: pop the
     * current top, then mount `$name` at the same depth. Parent frames are
     * untouched, so the new modal takes the place of the one it replaced instead
     * of stacking on top of it — the modal equivalent of a same-slot navigation
     * (e.g. a "back to step one" footer button, or swapping an edit modal for a
     * confirm modal). Callable directly (wire:click) or from a callback as
     * `$replace(name, arguments)` / `$component->replaceMountedAction(...)`.
     *
     * When the replaced modal was a single-record (row) action, its record is
     * inherited unless the caller passes an explicit `record`/`recordKey`, so
     * "replace within the same record" needs no extra wiring.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function replaceMountedAction(string $name, array $arguments = []): void
    {
        if ($this->actionFrameCount() > 0) {
            [, $context] = $this->resolveCurrentModalAction();

            // Inherit a single record (Model) but not a bulk selection (iterable).
            if (! array_key_exists('record', $arguments)
                && is_object($context)
                && ! is_iterable($context)) {
                $arguments['record'] = $context;
            }

            $this->closeMountedAction();
        }

        $this->mountActionByName($name, $arguments);
    }

    /**
     * Close the active modal together with its parents. With no argument the
     * whole stack is torn down; with a name, closing walks up from the top and
     * stops after the nearest ancestor whose action carries that name (that
     * ancestor is closed too). Callable directly (wire:click) or from a callback
     * as `$cancelParents(?upTo)` / `$component->cancelParentActions(...)`.
     *
     * Mirrors Filament's `cancelParentActions()`: a deep nested flow can abandon
     * the whole thing (a "Cancel" that dismisses every level) or unwind back out
     * of a named sub-flow in one call.
     */
    public function cancelParentActions(?string $upTo = null): void
    {
        while ($this->actionFrameCount() > 0) {
            $name = $this->getMountedActionState('name');
            $this->closeMountedAction();

            if ($upTo !== null && $name === $upTo) {
                break;
            }
        }
    }

    /**
     * Mount an action by name at the top of the stack using the host's own
     * resolution rules (row / header / bulk) and mount path. Backs
     * {@see replaceMountedAction()}; each host implements it over its concrete
     * open* entry points.
     *
     * @param  array<string, mixed>  $arguments
     */
    abstract protected function mountActionByName(string $name, array $arguments): void;

    // ==========================================
    // Modal config + infolist (both core-owned)
    // ==========================================

    /**
     * Get the resolved modal config for the currently mounted action.
     *
     * @return array<string, mixed>
     */
    public function getActionModalData(): array
    {
        if (empty($this->actionModalConfigCache)
            && $this->isActionModalVisible()
            && $this->getMountedActionState('name')) {
            $this->regenerateModalConfig();
        }

        return $this->actionModalConfigCache;
    }

    /**
     * Regenerate the modal config from the currently mounted action.
     */
    protected function regenerateModalConfig(): void
    {
        [$action, $context] = $this->resolveCurrentModalAction();

        if ($action === null) {
            return;
        }

        $this->actionModalConfigCache = $action->getModalConfig($context);
    }

    /**
     * Whether an action modal is currently mounted/visible. The canonical truth
     * is the frame count: any open frame means the modal host renders. (The
     * separate `actionModalOpen`/`modal.open` flag is only the client-side
     * `wire:model` mirror the modal element entangles for its transition.)
     */
    public function isActionModalVisible(): bool
    {
        return $this->actionFrameCount() > 0;
    }

    /**
     * How many action modal frames are open (0 = none). A cheap public read of
     * the frame count — unlike {@see getMountedActionModals()} it does not rebuild
     * any form/config, so it is safe to call mid-render (e.g. a field's own Blade,
     * which already runs inside a frame's form). Used to layer a Select's
     * create/edit-option overlay one step above the action modal it opened from.
     */
    public function actionStackDepth(): int
    {
        return $this->actionFrameCount();
    }

    /**
     * The current wizard step index for the mounted action.
     */
    public function getMountedActionStepIndex(): int
    {
        return (int) $this->getMountedActionState('currentStep', 0);
    }

    /**
     * Get the resolved Infolist instance for the current action modal, if any.
     * Re-resolves on demand since it is not serialized between Livewire requests.
     */
    public function getActionModalInfolistInstance(): ?Infolist
    {
        if ($this->actionModalInfolistInstance === null
            && $this->isActionModalVisible()
            && $this->getMountedActionState('name')) {
            [$action, $context] = $this->resolveCurrentModalAction();

            if ($action !== null) {
                $this->actionModalInfolistInstance = $action->getInfolistInstance($context);
            }
        }

        return $this->actionModalInfolistInstance;
    }

    /**
     * The current action modal's own markup ({@see HasModal::modalContent()}),
     * resolved against the frame's record, or null. Rendered fresh on every
     * request: an Htmlable is not state a Livewire round trip carries.
     */
    public function getActionModalContent(): ?Htmlable
    {
        if (! $this->isActionModalVisible() || ! $this->getMountedActionState('name')) {
            return null;
        }

        [$action, $context] = $this->resolveCurrentModalAction();

        // The content is handed the frame's record: a bulk frame's context is
        // the selection and a header frame has none, so both get null, as
        // modalContent() promises.
        $isRecordless = $this->getMountedActionState('isBulk') || $this->getMountedActionState('isHeaderAction');

        return $action?->getModalContent($isRecordless ? null : $context);
    }

    /**
     * The resolved form instance for the current action modal, or null.
     *
     * Form-agnostic default: wire-core hosts have no form runtime, so the modal
     * renders without a form body. The wire-forms bridge
     * (`NyonCode\WireForms\Concerns\InteractsWithActionForms`) overrides
     * this (resolved via `insteadof` in the composing host) to build the real
     * {@see ModalForm}. Declared here so the core action modal-host view can call
     * it on any host — including a standalone wire-core one — without a fatal.
     */
    public function getActionModalFormInstance(): ?ModalForm
    {
        return null;
    }

    /** Form-agnostic default for a stacked modal frame; see {@see getActionModalFormInstance()}. */
    public function getActionModalFormInstanceForDepth(int $depth): ?ModalForm
    {
        return null;
    }

    // ==========================================
    // Infolist actions (entry + section header)
    // ==========================================

    /**
     * Run an interactive action declared on an infolist entry
     * ({@see Entry::actions()}), a section header
     * ({@see Section::headerActions()}), or a repeatable row
     * ({@see RepeatableEntry::actions()}).
     *
     * Infolists are read-only and re-resolved per request, so the button only
     * carries the action name (and, for a repeatable row, its zero-based index).
     * We re-resolve every infolist the host exposes, locate the action-bearing
     * component whose action matches, and invoke its callback with the bound
     * record — mirroring {@see callModalFooterAction()}. For a repeatable row the
     * record is the row item at `$rowKey`. Action names are expected to be unique
     * within an infolist.
     */
    public function callInfolistAction(string $actionName, ?int $rowKey = null): void
    {
        foreach ($this->infolistsForActions() as $infolist) {
            $match = $this->findInfolistAction($infolist->getSchema(), $actionName);

            if ($match === null) {
                continue;
            }

            [$component, $action] = $match;

            $record = $infolist->getRecord();
            $state = null;

            if ($component instanceof RepeatableEntry && $rowKey !== null) {
                $component->record($infolist->getRecord());
                $record = $component->getRowItems()[$rowKey] ?? null;
                $state = $record;
            } elseif ($component instanceof Entry) {
                $component->record($infolist->getRecord());
                $state = $component->getState();
            }

            // The call names an action; it runs only one the user could have
            // clicked on this record — the rule the button was drawn by.
            if (! app(ClassifiesComponentActions::class)->isRunnable($action, $record)) {
                return;
            }

            $callback = $action->getActionCallback();

            if ($callback === null) {
                return;
            }

            $this->invokeActionCallback($callback, [
                'record' => $record,
                'state' => $state,
                'component' => $component,
                'livewire' => $this,
            ]);

            return;
        }
    }

    /**
     * Every infolist whose entries/sections can dispatch actions on this host.
     * Defaults to the current action-modal infolist; standalone infolist hosts
     * override to expose their own.
     *
     * @return array<int, Infolist>
     */
    protected function infolistsForActions(): array
    {
        $infolist = $this->getActionModalInfolistInstance();

        return $infolist instanceof Infolist ? [$infolist] : [];
    }

    /**
     * Depth-first search for the action-bearing component (entry or section)
     * whose {@see HasFieldActions::getFieldAction()} resolves the given name.
     *
     * @param  array<int, mixed>  $components
     * @return array{0: HasFieldActions, 1: Action}|null
     */
    protected function findInfolistAction(array $components, string $actionName): ?array
    {
        foreach ($components as $component) {
            if ($component instanceof HasFieldActions) {
                $action = $component->getFieldAction($actionName);

                if ($action !== null) {
                    return [$component, $action];
                }
            }

            if ($component instanceof LayoutComponent) {
                $nested = $this->findInfolistAction($component->getSchema(), $actionName);

                if ($nested !== null) {
                    return $nested;
                }
            }
        }

        return null;
    }
}
