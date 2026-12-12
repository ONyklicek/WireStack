<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\Concerns\InteractsWithActions;
use NyonCode\WireCore\Actions\Support\ModalIslandHook;
use NyonCode\WireCore\Core\Events\TableRefreshed;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireCore\Notifications\NotificationAction;
use NyonCode\WireCore\Notifications\NotificationManager;
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Data\OrderedChunks;
use NyonCode\WireTable\Support\PageShape;
use NyonCode\WireTable\Support\SubRowKey;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backing the shared action engine with the table's state container.
 *
 * These are the *seams* {@see InteractsWithActions}
 * declares abstract: the engine owns the pipeline, this says where a table keeps
 * its action frames — a stack under `modal.actions`, with the halt modal under
 * `modal.halt.*`. Host-bound by nature: they read and write the Livewire
 * component's StateContainer, so they cannot become a service.
 *
 * The one thing not to "simplify": `modal.open` is a stable visibility flag kept
 * alongside the stack rather than derived from it. Alpine morphs the modal host,
 * and a flag that appears and disappears resets the component's x-data.
 */
trait InteractsWithTableActions
{
    /**
     * A lean table answers a row call from the browser only for a row it drew.
     *
     * Livewire's `call` hook, so it sees what the browser asked for and nothing
     * an action's own code calls on the server. A lean row's button carries its
     * call as data, sealed per mount; this is the second fence behind the seal:
     * even a forged call that got past it reaches only the records on the page
     * the visitor is looking at, and each of those is still authorised per
     * record as before. Classic tables are untouched.
     *
     * @param  array<int|string, mixed>  $params
     */
    #[ServerOnly]
    public function callInteractsWithTableActions(string $methodName, array $params, Closure $returnEarly): void
    {
        if ($methodName !== 'openActionModal' && $methodName !== 'executeTableAction') {
            return;
        }

        if (! $this->getTable()->usesLeanRows()) {
            return;
        }

        $key = $params[0] ?? $params['recordKey'] ?? null;
        $key = is_scalar($key) ? (string) $key : '';
        // A sub-row belongs to the page its parent is on; the child itself is
        // looked up under that parent, as it always was.
        $key = SubRowKey::decode($key)[0] ?? $key;

        if (! in_array($key, $this->getPageRecordKeys(), true)) {
            $returnEarly();
        }
    }

    protected function actionFrameCount(): int
    {
        $frames = $this->tableState->get('modal.actions', []);

        return is_array($frames) ? count($frames) : 0;
    }

    /**
     * @param  array<string, mixed>  $frame
     */
    protected function pushActionFrame(array $frame): void
    {
        $frames = $this->tableState->get('modal.actions', []);
        $frames = is_array($frames) ? $frames : [];
        $frames[] = $frame;
        $this->tableState->set('modal.actions', array_values($frames));
        // Stable visibility flag the modal-host binds to (see WithActions).
        $this->tableState->set('modal.open', true);
        $this->actionStackVersion++;
        $this->resolvedActionFrameCache = [];

        $this->actionModalFormInstance = null;
        $this->actionModalInfolistInstance = null;
        $this->actionModalConfigCache = [];

        ModalIslandHook::frameMounted($this);
    }

    protected function popActionFrame(): void
    {
        $frames = $this->tableState->get('modal.actions', []);
        $frames = is_array($frames) ? $frames : [];
        array_pop($frames);
        $this->tableState->set('modal.actions', array_values($frames));
        // Stays true while a parent frame remains; false only when the stack empties.
        $this->tableState->set('modal.open', $frames !== []);
        $this->actionStackVersion++;
        $this->resolvedActionFrameCache = [];

        $this->actionModalFormInstance = null;
        $this->actionModalInfolistInstance = null;
        $this->actionModalConfigCache = [];

        if ($frames === []) {
            $this->haltModalFormInstance = null;
        }

        // Fetch fresh data for the resumed parent (or the underlying table).
        $this->invalidateTable();
    }

    protected function actionFrameStatePath(int $depth): string
    {
        return "tableState.modal.actions.{$depth}.data";
    }

    protected function getActionFrameState(int $depth, string $key, mixed $default = null): mixed
    {
        if ($depth < 0) {
            return $default;
        }

        return $this->tableState->get("modal.actions.{$depth}.{$key}", $default);
    }

    protected function setActionFrameState(int $depth, string $key, mixed $value): void
    {
        if ($depth < 0 || $depth >= $this->actionFrameCount()) {
            return;
        }

        $this->tableState->set("modal.actions.{$depth}.{$key}", $value);
    }

    /**
     * @return array<string, mixed>
     */
    protected function readActionFrameData(int $depth): array
    {
        if ($depth < 0) {
            return [];
        }

        $data = $this->tableState->get("modal.actions.{$depth}.data", []);

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function setActionFrameData(int $depth, array $data): void
    {
        if ($depth < 0 || $depth >= $this->actionFrameCount()) {
            return;
        }

        $this->tableState->set("modal.actions.{$depth}.data", $data);
    }

    protected function writeActionFrameData(int $depth, string $path, mixed $value): void
    {
        if ($depth < 0 || $depth >= $this->actionFrameCount()) {
            return;
        }

        $this->tableState->set("modal.actions.{$depth}.data.{$path}", $value);
    }

    protected function setHaltModalState(string $key, mixed $value): void
    {
        $this->tableState->set('modal.halt.'.$key, $value);
    }

    protected function haltModalFormStatePath(): string
    {
        return 'tableState.modal.halt.formData';
    }

    /**
     * The table honours a custom primary key when collecting affected record IDs.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, mixed>
     */
    protected function resolveActionRecordIds(array $payload): array
    {
        $pk = $this->getTable()->getPrimaryKey();

        // A set frozen into its keys says them itself; plucking them off a lazy
        // set would read every record to learn what is already known.
        if (isset($payload['recordKeys']) && is_array($payload['recordKeys'])) {
            return array_values($payload['recordKeys']);
        }

        if (isset($payload['record'])) {
            return [$payload['record']->{$pk}];
        }

        if (isset($payload['records'])) {
            return $payload['records']->pluck($pk)->all();
        }

        return [];
    }

    /**
     * The action a queued job named, looked up the way the host does.
     *
     * A public seam over the protected finders rather than widening them: the
     * job needs exactly this question answered and nothing else, and delegating
     * means grouped actions, behaviour-only record actions, bulk actions and
     * the empty state's actions stay findable without a second copy of the
     * search drifting from the first. The kind is the job's, because a row
     * action and a bulk action may share a name.
     *
     * @param  string  $kind  'row', 'bulk' or 'header'
     */
    #[ServerOnly]
    public function resolveActionByName(string $name, string $kind = 'row'): ?BaseAction
    {
        return match ($kind) {
            'bulk' => $this->findBulkAction($name),
            'header' => $this->findHeaderAction($name),
            default => $this->findAction($name),
        };
    }

    /**
     * Whether a queued action may still run, asked on the worker as the user
     * who queued it.
     *
     * The same questions the request asked, again, because time has passed: a
     * row action against the record as it is now — its row lock, `disabled()`,
     * `visible()` and `authorize()` — and a bulk or header action against its
     * own record-less rules. A record that is gone, or that the table's query
     * no longer reaches, refuses a row action.
     *
     * @param  string  $kind  'row', 'bulk' or 'header'
     */
    #[ServerOnly]
    public function authorizeQueuedAction(BaseAction $action, string $kind, ?Model $record = null): bool
    {
        if ($kind !== 'row') {
            return ! $action->isDisabled() && $action->canExecute();
        }

        return $record !== null
            && ! $this->isRowActionLocked((string) $record->getAttribute($this->getTable()->getPrimaryKey()), $record)
            && ! $action->isDisabled($record)
            && $action->canExecute($record);
    }

    /**
     * Records for a set of keys, read a chunk of keys at a time — what a queued
     * bulk action walks on the worker. Through the table's own query, so a key
     * the user may no longer see is skipped rather than acted on.
     *
     * @param  array<int, mixed>  $keys
     * @return LazyCollection<int, Model>
     */
    #[ServerOnly]
    public function lazyRecordsByKey(array $keys, int $chunk = 500): LazyCollection
    {
        $table = $this->getTable();

        return app(OrderedChunks::class)->lazyByKeys($table->getQuery(), $keys, $chunk, $table->getPrimaryKey());
    }

    /**
     * Records for a set of keys — what a queued action resolves them with.
     *
     * Fresh from the table's own query rather than carried in the job payload:
     * a model serialized at dispatch is stale by the time a worker picks it up,
     * and a bulk action over ten thousand of them would be a megabyte of
     * payload. The keys travel; the rows are read here.
     *
     * Qualified because `getQuery()` may carry a belongs-to join whose table has
     * its own `id`, exactly as the selection scope has to qualify it.
     *
     * @param  array<int, mixed>  $keys
     * @return array<int, Model>
     */
    #[ServerOnly]
    public function resolveRecordsByKey(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        return $this->lazyRecordsByKey($keys, max(1, count($keys)))->all();
    }

    /**
     * Route action notifications through the table's configured driver.
     */
    protected function sendActionNotification(Notification $notification): void
    {
        $this->sendNotification($notification);
    }

    /**
     * After an `undoable()` action, offer to restore what it soft-deleted.
     *
     * What can be taken back is decided here, after the action, from the
     * records themselves: those it left trashed. A model without soft deletes,
     * or one the action deleted for good, has nothing to restore, and the
     * ordinary notice goes out instead.
     *
     * The keys are not trusted to the browser. They sit in the cache under a
     * random token for the undo window, bound to this component instance and
     * this user, and the toast's button carries only the token.
     */
    protected function offerActionUndo(mixed $action, mixed $context): bool
    {
        $seconds = method_exists($action, 'getUndoSeconds') ? $action->getUndoSeconds() : null;

        if ($seconds === null) {
            return false;
        }

        $records = $context instanceof Model ? [$context] : (is_iterable($context) ? $context : []);
        $trashed = [];
        $model = null;

        foreach ($records as $record) {
            if ($record instanceof Model && method_exists($record, 'trashed') && $record->trashed()) {
                $model ??= $record::class;

                if ($record::class === $model) {
                    $trashed[] = $record->getKey();
                }
            }
        }

        if ($trashed === []) {
            return false;
        }

        $token = Str::random(40);

        Cache::put('wire-table-undo:'.$token, [
            'owner' => static::class.':'.$this->getId(),
            'user' => Auth::id(),
            'model' => $model,
            'keys' => $trashed,
        ], $seconds);

        $message = method_exists($action, 'getSuccessNotificationMessage') ? $action->getSuccessNotificationMessage($context) : null;

        $this->sendNotification(
            Notification::make('success', $message ?: trans_choice('wire-table::messages.undo_deleted', count($trashed), ['count' => count($trashed)]))
                ->duration($seconds * 1000)
                ->action(NotificationAction::make(Trans::get('wire-table::messages.undo'), 'wire-table-undo')->payload(['token' => $token])),
        );

        return true;
    }

    /**
     * Take an `undoable()` action back: restore the records it soft-deleted.
     *
     * Every table on the page hears the event; only the one that offered it,
     * for the same user, within the window, acts. Each record is asked the
     * policy's `restore` where the model has one.
     */
    #[On('wire-table-undo')]
    public function undoTableAction(string $token): void
    {
        $offer = Cache::pull('wire-table-undo:'.$token);

        if (! is_array($offer)
            || ($offer['owner'] ?? null) !== static::class.':'.$this->getId()
            || ($offer['user'] ?? null) !== Auth::id()
            || ! is_string($offer['model'] ?? null)
            || ! class_exists($offer['model'])) {
            return;
        }

        /** @var class-string<Model> $model */
        $model = $offer['model'];
        $restored = 0;

        foreach ($model::query()->withTrashed()->whereKey((array) ($offer['keys'] ?? []))->get() as $record) {
            $policy = Gate::getPolicyFor($record);

            if (! method_exists($record, 'trashed') || ! $record->trashed()
                || ($policy !== null && method_exists($policy, 'restore') && ! Gate::allows('restore', $record))) {
                continue;
            }

            $record->restore();
            $restored++;
        }

        $this->afterActionExecuted();

        $this->sendNotification(Notification::make('success', trans_choice('wire-table::messages.undo_restored', $restored, ['count' => $restored])));
    }

    /**
     * Refresh the cached table instance after a successful action.
     */
    protected function afterActionExecuted(): void
    {
        $this->markScopedActionSucceeded();

        $this->invalidateTable();

        // A delete may have emptied the current page; step back to the last
        // populated page so the user is not stranded on an empty page.
        $this->clampPageToBounds();
    }

    /**
     * Open action modal (confirmation or form)
     */
    /**
     * @param  array<string, mixed>  $arguments  Exposed to callbacks as `$arguments`.
     */
    public function openActionModal(string $recordKey, string $actionName, array $arguments = []): void
    {
        $action = $this->findRowAction($actionName, $recordKey);

        if (! $action || ! $action->hasModal()) {
            // No modal, execute directly
            $this->executeTableAction($recordKey, $actionName);

            return;
        }

        // Through the source, like executeTableAction(): one lookup rule for a
        // row whether its action runs at once or asks first — which is also
        // what finds a trashed row a TrashedFilter brought into the list.
        $record = $this->resolveRowActionRecord($recordKey);

        // An inactive record whose state withholds its actions refuses the modal
        // too: the inert action cell is a client fact, and a modal opened from a
        // forged mount would run the action at the end of it.
        // A hidden or unauthorized action — on its own or through a group it sits
        // in — opens nothing either: the submit would only be refused, and its
        // form defaults are not the caller's to read.
        if (! $record || $this->isRowActionLocked($recordKey, $record) || $action->isDisabled($record) || ! $action->canExecute($record)) {
            return;
        }

        // Stack a new live frame on top instead of replacing the current modal
        // (refused only at the runaway safety depth cap).
        if (! $this->canMountAnotherActionFrame()) {
            return;
        }

        $this->pushActionFrame([
            'name' => $actionName,
            'recordKey' => $recordKey,
            'isBulk' => false,
            'isHeaderAction' => false,
            'currentStep' => 0,
            'arguments' => $arguments,
            'data' => $action->getFormDefaults($record),
            // The version as of the moment the user started reading. Captured for
            // every frame, not only a locked action's, because it costs an
            // attribute already in memory and the alternative is a frame whose
            // shape depends on a flag. Only optimisticLock() consults it.
            'recordVersion' => $action->usesOptimisticLock()
                ? app(RecordVersion::class)->stamp($record)
                : null,
        ]);

        $this->actionModalConfigCache = $action->getModalConfig($record);
        $this->actionModalFormInstance = $this->buildModalActionFormInstance($action, $record);
    }

    /**
     * The action a row-scoped call names, by the kind of key it carries: a
     * {@see SubRowKey} is answered from `subRowActions()` only and any other key
     * from the row actions only, so one name used on both surfaces runs the
     * action of the surface that was clicked.
     */
    protected function findRowAction(string $name, ?string $recordKey): ?Action
    {
        if (SubRowKey::decode($recordKey) === null) {
            return $this->findAction($name);
        }

        foreach ($this->getTable()->getSubRowActions() as $action) {
            $candidates = $action instanceof ActionGroup ? $action->getActions() : [$action];

            foreach ($candidates as $candidate) {
                if (! $candidate instanceof Action) {
                    continue;
                }

                $found = $this->matchRegisteredAction($candidate, $name);

                if ($found instanceof Action) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * The record a row-scoped call is about: a row by the table's own lookup,
     * a sub-row through its parent ({@see Table::findSubRowRecord()}).
     */
    protected function resolveRowActionRecord(int|string|null $recordKey): ?Model
    {
        if ($recordKey === null || $recordKey === '') {
            return null;
        }

        $table = $this->getTable();
        $subRow = SubRowKey::decode($recordKey);

        return $subRow === null
            ? $table->findRecord($recordKey)
            : $table->findSubRowRecord(...$subRow);
    }

    /**
     * Whether the row a call is about withholds its actions
     * ({@see Support\InactiveRow::actions()}). A sub-row belongs to its parent's
     * row, so the parent is asked — the rowInactive() closure is written for the
     * table's model and is never handed a child.
     */
    protected function isRowActionLocked(string $recordKey, Model $record): bool
    {
        $table = $this->getTable();
        $subRow = SubRowKey::decode($recordKey);

        if ($subRow === null) {
            return $table->isRecordActionLocked($record);
        }

        $parent = $table->findRecord($subRow[0]);

        return $parent === null || $table->isRecordActionLocked($parent);
    }

    /**
     * Find an action by name (including actions inside ActionGroups)
     */
    protected function findAction(string $name): ?Action
    {
        $table = $this->getTable();

        foreach ($table->getActions() as $action) {
            // Check if it's an ActionGroup
            if ($action instanceof ActionGroup) {
                foreach ($action->getActions() as $groupedAction) {
                    if ($groupedAction instanceof Action) {
                        $found = $this->matchRegisteredAction($groupedAction, $name);

                        if ($found instanceof Action) {
                            return $found;
                        }
                    }
                }
            } elseif ($action instanceof Action) {
                $found = $this->matchRegisteredAction($action, $name);

                if ($found instanceof Action) {
                    return $found;
                }
            }
        }

        // A SelectColumn's "create option" row opens a modal action of its own.
        if (str_starts_with($name, 'select-column-create-option:')) {
            return $this->findSelectColumnCreateAction($name);
        }

        // Fall back to actions a record action carries in its own right — a
        // behaviour-only record action (its own callback, no toolbar button) is
        // not in getActions(), yet its whole-row trigger must still execute it.
        foreach ($table->getRecordActionInstances() as $recordAction) {
            $found = $this->matchRegisteredAction($recordAction, $name);

            if ($found instanceof Action) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The create-option action of the SelectColumn it is named after. The new
     * key is written into the row's cell through updateTableCell() — the same
     * guard, validation and hooks as a pick from the list — and announced, so
     * every trigger of the column can show it at once.
     */
    private function findSelectColumnCreateAction(string $name): ?Action
    {
        foreach ($this->getTable()->getColumns() as $column) {
            if (! $column instanceof SelectColumn || $column->getCreateOptionActionName() !== $name || ! $column->canView()) {
                continue;
            }

            return $column->getCreateOptionAction(function (Model $record, mixed $value) use ($column): void {
                $result = $this->updateTableCell($record->getKey(), $column->getName(), $value);

                if (! $result['success']) {
                    $this->sendNotification(Notification::make('error', $result['message'] ?? __('wire-table::messages.save_failed')));

                    return;
                }

                $options = $column->getOptions();

                foreach ((array) $value as $key) {
                    $this->dispatch('select-option-created', statePath: $column->getCellPanelKey(), value: $key, label: $options[(string) $key] ?? (string) $key);
                }
            });
        }

        return null;
    }

    /**
     * Execute table action
     *
     * `$confirmed` is not honoured here: this is what a button calls, and the
     * confirmed pass skips the action's before() hooks — where a halt, and
     * often a guard, lives. Only {@see submitHaltModal()} starts that pass,
     * after the halt's own form validated; code that must run it directly
     * calls the `*WithData()` method with `confirmed: true`. The parameter
     * stays for the signature.
     *
     * @return Response|null
     */
    public function executeTableAction(string $recordKey, string $actionName, bool $confirmed = false)
    {
        // A row button sits in the data region and is answered with that island
        // alone; when the action moved the page, the markup around it has to move
        // too. See answerMovedPageInFull(). With row partials, answered with this
        // row when nothing else moved.
        $shape = $this->pageShapeBeforeIslandAnswer();

        $result = $this->runScopedAction(
            fn () => $this->runTableAction($recordKey, $actionName),
            fn (): array => [$recordKey],
        );

        $this->answerMovedPageInFull($shape);

        return $result;
    }

    /**
     * @return Response|null
     */
    private function runTableAction(string $recordKey, string $actionName)
    {
        $action = $this->findRowAction($actionName, $recordKey);

        if (! $action) {
            return null;
        }

        // Through the source, and unwrapped straight away: the framework
        // resolves by contract so a custom source is asked too, and hands
        // user code a Model, which is what every action closure expects
        // (ADR 0019 invariant 3, as amended).
        $record = $this->resolveRowActionRecord($recordKey);

        // The server's half of Support\InactiveRow::actions(false) — see
        // openActionModal(). A bulk action is deliberately not covered: it acts
        // on a selection, which is governed by selectable() instead.
        if (! $record || $this->isRowActionLocked($recordKey, $record) || ! $action->canExecute($record)) {
            return null;
        }

        return $this->executeActionPipeline($action, [
            'record' => $record,
            'data' => [],
        ], $recordKey, 'row');
    }

    /**
     * The page's shape before a row action, when its answer may be the data
     * region alone and something outside the region is drawn from the page.
     *
     * Only a selectable table draws the page outside the region — the wrapper's
     * `data-page-keys` / `data-matching` and the "select all N matching" strip —
     * and only a page that has rendered the island can be answered with it.
     * Anything else renders in full anyway, and is spared the read.
     */
    private function pageShapeBeforeIslandAnswer(): ?string
    {
        if (! $this->getTable()->isSelectable() || ! method_exists($this, 'getIslands')) {
            return null;
        }

        foreach ($this->getIslands() as $island) {
            if (($island['name'] ?? null) === 'data-region' && ! empty($island['token'])) {
                return $this->currentPageShape();
            }
        }

        return null;
    }

    /**
     * Take the full render when the action moved the page.
     *
     * A delete, or a write that takes a row out of the filter or the sort,
     * changes the page's keys and the matching count. The island answer would
     * redraw the rows and leave the wrapper's copies and the selection strip as
     * they were, so select-all would act on keys that are gone. `forceRender()`
     * outranks the `skipRender()` Livewire's island targeting takes; an action
     * that only changed a row's contents keeps the island answer.
     */
    private function answerMovedPageInFull(?string $before): void
    {
        if ($before === null || $before === $this->currentPageShape()) {
            return;
        }

        $this->forceRender();
    }

    private function currentPageShape(): string
    {
        return PageShape::of($this->getSelectablePageRecordKeys(), $this->getTableRecords());
    }

    /**
     * Invalidate cached table instance so that the next render fetches fresh data.
     */
    public function invalidateTable(): void
    {
        // Before the memos are dropped: the cached slices belong to the shared
        // cache store, not to this request, and nothing else would ever retire
        // them — an action that wrote would keep serving pre-write rows to every
        // user until the cacheQuery() TTL ran out.
        $this->announceTableWrite();

        $this->tableInstance = null;
        $this->cachedRecords = null;
        $this->forgetResultSetStats();
        $this->cachedQuery = null;
        $this->queryService = null;
        $this->cachedSelectedRecords = null;
        $this->resolvedActionFrameCache = [];

        event(new TableRefreshed(static::class));
    }

    /**
     * Send a notification through the resolved notification driver.
     */
    #[ServerOnly]
    public function sendNotification(Notification $notification): void
    {
        $driver = $this->getTable()->getNotificationDriver();

        NotificationManager::send($notification, $driver);
    }

    /**
     * Open bulk action modal
     */
    /**
     * @param  array<string, mixed>  $arguments  Exposed to callbacks as `$arguments`.
     */
    public function openBulkActionModal(string $actionName, array $arguments = []): void
    {
        $action = $this->findBulkAction($actionName);

        if (! $action || ! $action->hasModal()) {
            // No modal, execute directly
            $this->executeBulkAction($actionName);

            return;
        }

        // A disabled action opens nothing: its form would only end in a refusal.
        if ($action->isDisabled()) {
            return;
        }

        // The records the action may run on, for dynamic form fields/defaults —
        // never the raw selection. A modal that could only end in a refusal
        // because every record is refused is not opened.
        [$selectedRecords, $skipped] = $this->allowedSelectedRecords($action);

        if ($skipped > 0 && $selectedRecords->isEmpty()) {
            $this->sendNotification(Notification::error(__('wire-table::messages.bulk_no_records_allowed')));

            return;
        }

        // Stack a new live frame on top instead of replacing the current modal
        // (refused only at the runaway safety depth cap).
        if (! $this->canMountAnotherActionFrame()) {
            return;
        }

        $this->pushActionFrame([
            'name' => $actionName,
            'recordKey' => null,
            'isBulk' => true,
            'isHeaderAction' => false,
            'currentStep' => 0,
            'arguments' => $arguments,
            'data' => $action->getFormDefaults($selectedRecords),
        ]);

        $this->actionModalConfigCache = $action->getModalConfig($selectedRecords);
        $this->actionModalFormInstance = $this->buildModalActionFormInstance($action, $selectedRecords);
    }

    /**
     * Find a bulk action by name
     */
    protected function findBulkAction(string $name): ?BulkAction
    {
        $table = $this->getTable();

        foreach ($table->getBulkActions() as $action) {
            // Recurse into inline registerActions() (parity with findAction).
            $found = $this->matchRegisteredAction($action, $name);

            if ($found instanceof BulkAction) {
                return $found;
            }
        }

        return null;
    }
}
