<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\Support\ActionCallbackInvoker;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireTable\Services\BulkActionRecords;
use NyonCode\WireTable\Support\SubRowKey;
use Symfony\Component\HttpFoundation\Response;

/**
 * The table's action-modal endpoints.
 *
 * What the modal's own controls call — submit, close, run a bulk action, resolve
 * the action a given frame belongs to. A host concern for the same reason
 * {@see InteractsWithTableActions} is: it works on the component's state container.
 *
 * The block at the bottom still reads "legacy confirmation modal", and the three
 * `*WithData()` methods in it are anything but: the halt modal executes through
 * them. The pre-frame-stack API that shared the heading — `confirmTableAction()`,
 * `executeConfirmedAction()`, `closeConfirmationModal()` — was removed in 2.0.
 */
trait InteractsWithTableModals
{
    /**
     * Execute bulk action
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
    public function executeBulkAction(string $actionName, bool $confirmed = false)
    {
        // With row partials, answered with the selected rows when nothing else moved.
        return $this->runScopedAction(
            fn () => $this->runNamedBulkAction($actionName),
            fn (array $page): array => $this->selectedKeysOn($page),
        );
    }

    /**
     * The bulk action of this name, run when it may be — what the button calls.
     *
     * @return Response|null
     */
    private function runNamedBulkAction(string $actionName)
    {
        $action = $this->findBulkAction($actionName);

        if (! $action || ! $action->canExecute()) {
            return null;
        }

        return $this->runBulkAction($action, []);
    }

    /**
     * Run a bulk action over the selection, in the shape its size allows.
     *
     * - **Queued**: the selection travels as keys, frozen now — one query for
     *   one column, no model loaded in this request — so the in-request cap
     *   ({@see Table::bulkMaxRecords()}) is not its: the worker reads it in
     *   chunks. The payload has its own cap, `wire-core.actions.queue.max_keys`.
     * - **Uncapped, and nothing asks for `$records`**: the callback walks the
     *   selection itself (`eachSelectedRecord()`), so the set is handed over
     *   lazily, over the same frozen keys, instead of loaded first for nobody.
     * - **Otherwise**: the selection as a collection, refused out loud past the
     *   cap rather than truncated or died on halfway.
     *
     * Every shape runs only on the records the action may run on
     * ({@see BulkActionRecords}): the frozen keys are filtered, a chunk at a
     * time, before they are handed on — and only when the table or the action
     * declares a per-record rule, so a plain selection still loads no model.
     *
     * @param  array<string, mixed>  $data
     */
    protected function runBulkAction(BulkAction $action, array $data, bool $confirmed = false): ?Response
    {
        if ($this->getSelectedRecordsCount() === 0) {
            return null;
        }

        if ($action->isQueued()) {
            if ($this->refuseOversizedQueuedSelection()) {
                return null;
            }

            $keys = $this->authorizedBulkKeys($action);

            if ($keys === null) {
                return null;
            }

            return $this->walkingSelectionAs($action, fn () => $this->executeActionPipeline($action, [
                'recordKeys' => $keys,
                'data' => $data,
            ], '__bulk__', 'bulk', $confirmed));
        }

        if ($this->getTable()->getBulkMaxRecords() === null && ! $this->bulkActionAsksForRecords($action)) {
            $keys = $this->authorizedBulkKeys($action);

            if ($keys === null) {
                return null;
            }

            return $this->walkingSelectionAs($action, fn () => $this->executeActionPipeline($action, [
                'records' => $this->lazySelectedRecords($keys),
                'recordKeys' => $keys,
                'data' => $data,
            ], '__bulk__', 'bulk', $confirmed));
        }

        // An "all matching" selection is a query: it may be far larger than one
        // request can turn into models. Refusing out loud beats dying halfway
        // through the set, or acting on a silently truncated one.
        if ($this->refuseOversizedBulkSelection()) {
            return null;
        }

        $records = $this->authorizedBulkRecords($action);

        if ($records === null) {
            return null;
        }

        return $this->walkingSelectionAs($action, fn () => $this->executeActionPipeline($action, [
            'records' => $records,
            'data' => $data,
        ], '__bulk__', 'bulk', $confirmed));
    }

    /**
     * Stop a queued bulk action whose selection has more keys than one job may
     * carry (`wire-core.actions.queue.max_keys`), counted before a single key
     * is listed — the list itself is what must not be built.
     */
    protected function refuseOversizedQueuedSelection(): bool
    {
        $max = max(1, (int) config('wire-core.actions.queue.max_keys', 10000));
        $count = $this->getSelectedRecordsCount();

        if ($count <= $max) {
            return false;
        }

        $this->sendNotification(Notification::error(__('wire-table::messages.bulk_queue_too_many', [
            'count' => (string) $count,
            'max' => (string) $max,
        ])));

        return true;
    }

    /** Whether the callback or a hook around it names `$records`. */
    protected function bulkActionAsksForRecords(BulkAction $action): bool
    {
        $invoker = app(ActionCallbackInvoker::class);
        $callbacks = [$action->getActionCallback(), ...$action->getBeforeCallbacks(), ...$action->getAfterCallbacks()];

        foreach ($callbacks as $callback) {
            if ($callback !== null && $invoker->declares($callback, 'records')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Submit action modal (execute action with form data). A file the action
     * returned comes back so Livewire sends it to the browser.
     *
     * @return Response|null
     */
    public function submitActionModal()
    {
        // With row partials, a row's or a selection's modal is answered with
        // those rows and the modal when nothing else moved. A header action
        // names no rows.
        return $this->runScopedAction(
            fn () => $this->runSubmitActionModal(),
            fn (array $page): ?array => match (true) {
                (bool) $this->getMountedActionState('isHeaderAction') => null,
                (bool) $this->getMountedActionState('isBulk') => $this->selectedKeysOn($page),
                default => [(string) $this->getMountedActionState('recordKey')],
            },
        );
    }

    /**
     * The keys of a page's records that are selected.
     *
     * @param  array<array-key, mixed>  $page
     * @return array<int, string>
     */
    private function selectedKeysOn(array $page): array
    {
        return array_values(array_filter(
            array_map('strval', array_keys($page)),
            fn (string $key): bool => $this->isRecordSelected($key),
        ));
    }

    /**
     * @return Response|null
     */
    private function runSubmitActionModal()
    {
        $isHeaderAction = (bool) $this->getMountedActionState('isHeaderAction');
        $isBulkAction = (bool) $this->getMountedActionState('isBulk');
        $actionName = $this->getMountedActionState('name');
        $recordKey = $this->getMountedActionState('recordKey');

        if (! $actionName) {
            $this->closeActionModal();

            return null;
        }

        // Resolve + validate the active (top) frame's form; the form-hosting
        // layer re-resolves it against the frame's depth-scoped state path and
        // walks wizard steps, so validation error keys line up with the modal.
        [$action] = $this->resolveCurrentModalAction();

        if (! $action) {
            $this->closeActionModal();

            return null;
        }

        $this->validateMountedActionForm();

        // After validation, never before: validation throws on invalid input, and
        // a transform with a side effect (a FileUpload storing its upload) must
        // not run for a submit that is about to be rejected.
        $formData = $this->dehydrateMountedActionFormData($this->getMountedActionFormData());

        $stackVersionBefore = $this->actionStackVersion;

        // Execute action
        $download = match (true) {
            $isHeaderAction => $this->executeHeaderActionWithData($actionName, $formData),
            $isBulkAction => $this->executeBulkActionWithData($actionName, $formData),
            default => $this->executeTableActionWithData($recordKey, $actionName, $formData),
        };

        // Auto-close only if the callback left the stack alone. If it opened a
        // nested modal, closed itself via $close(), or replaced this one, the
        // stack version changed and we leave whatever it settled on in place.
        if ($this->actionStackVersion === $stackVersionBefore) {
            $this->closeActionModal();
        }

        return $download;
    }

    /**
     * Mount an action by name at the top of the stack (backs
     * {@see replaceMountedAction()}). The table resolves the action's kind from
     * its own registries — header, then bulk, then a row action — and routes to
     * the matching open* entry point. A row action needs a record: it is taken
     * from `$arguments['record']` (a Model) or `$arguments['recordKey']`, and
     * {@see replaceMountedAction()} pre-fills the replaced frame's record so a
     * same-record swap needs no explicit key.
     *
     * @param  array<string, mixed>  $arguments
     */
    protected function mountActionByName(string $name, array $arguments): void
    {
        if ($this->findHeaderAction($name) !== null) {
            $this->openHeaderActionModal($name, $arguments);

            return;
        }

        if ($this->findBulkAction($name) !== null) {
            $this->openBulkActionModal($name, $arguments);

            return;
        }

        $record = $arguments['record'] ?? null;
        $recordKey = $record instanceof Model
            ? (string) $record->getKey()
            : ($arguments['recordKey'] ?? null);

        if ($recordKey !== null) {
            unset($arguments['record'], $arguments['recordKey']);
            $this->openActionModal((string) $recordKey, $name, $arguments);
        }
    }

    /**
     * Close the active modal. Pops the top frame; when a parent frame remains it
     * becomes the active modal (live, with its preserved/returned data), and only
     * when the stack empties is everything torn down. Public because the modal
     * host view binds it as the close-action.
     */
    public function closeActionModal(): void
    {
        $this->closeMountedAction();
    }

    // ==========================================
    // Modal stacking seams (StateContainer-backed)
    // ==========================================

    /**
     * Resolve the action + record/selection context for the frame at the given
     * stack depth (bottom-first). Backs the top-frame convenience accessors and
     * the per-frame render config.
     *
     * @return array{0: BaseAction|null, 1: mixed}
     */
    protected function resolveActionForFrame(int $depth): array
    {
        if ($depth < 0) {
            return [null, null];
        }

        if (array_key_exists($depth, $this->resolvedActionFrameCache)) {
            return $this->resolvedActionFrameCache[$depth];
        }

        $name = $this->tableState->get("modal.actions.{$depth}.name");

        if (! $name) {
            return [null, null];
        }

        $isBulk = (bool) $this->tableState->get("modal.actions.{$depth}.isBulk");
        $isHeader = (bool) $this->tableState->get("modal.actions.{$depth}.isHeaderAction");
        $recordKey = $this->tableState->get("modal.actions.{$depth}.recordKey");

        $action = match (true) {
            $isHeader => $this->findHeaderAction((string) $name),
            $isBulk => $this->findBulkAction((string) $name),
            default => $this->findRowAction((string) $name, $recordKey === null ? null : (string) $recordKey),
        };

        if ($action === null) {
            return [null, null];
        }

        // A bulk frame's context is the records its action may run on, never
        // the raw selection: everything the frame hands a callback — a footer
        // action's `$records`, the modal's form defaults and content — sees only
        // those ({@see BulkActionRecords}).
        $context = match (true) {
            $isBulk => $action instanceof BulkAction ? $this->allowedSelectedRecords($action)[0] : $this->getSelectedRecords(),
            $isHeader => null,
            default => $recordKey !== null ? $this->getRecord($recordKey) : null,
        };

        return $this->resolvedActionFrameCache[$depth] = [$action, $context];
    }

    /**
     * Per-request memo of resolved `[action, context]` per depth (see the
     * standalone host's equivalent). Cleared on push/pop and whenever the table
     * cache is invalidated, since a frame's record is re-hydrated from the query.
     *
     * @var array<int, array{0: BaseAction|null, 1: mixed}>
     */
    protected array $resolvedActionFrameCache = [];

    /**
     * Find a record-less action by name.
     *
     * Two surfaces declare actions that run without a record: the toolbar's
     * header actions and the empty state's. Both execute through the same host
     * methods, so both are searched here — without this, an empty-state action
     * would render a button whose click resolves to nothing.
     *
     * The return type spans BaseAction rather than HeaderAction because the
     * empty state also accepts a row Action (that is the declared API); every
     * caller only uses the shared modal/execute surface.
     */
    protected function findHeaderAction(string $actionName): ?BaseAction
    {
        $table = $this->getTable();

        $candidates = [...$table->getHeaderActions(), ...$table->getEmptyStateActions()];

        foreach ($candidates as $action) {
            // Recurse into inline registerActions() so a nested header action
            // declared on another opens by name (parity with findAction).
            $found = $this->matchRegisteredAction($action, $actionName);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Get a single record by its primary key
     */
    #[ServerOnly]
    public function getRecord(mixed $key): ?object
    {
        if ($key === null) {
            return null;
        }

        return $this->resolveRowActionRecord(is_int($key) ? $key : (string) $key);
    }

    // ==========================================
    // Legacy Confirmation Modal (Backwards Compatibility)
    // ==========================================

    /**
     * Execute header action with form data
     */
    #[ServerOnly]
    /** @return Response|null */
    public function executeHeaderActionWithData(string $actionName, array $data = [], bool $confirmed = false)
    {
        $action = $this->findHeaderAction($actionName);

        if (! $action || ! $action->canExecute()) {
            return null;
        }

        return $this->executeActionPipeline($action, [
            'data' => $data,
        ], '__header__', 'header', $confirmed);
    }

    /**
     * Execute bulk action with form data
     */
    #[ServerOnly]
    /** @return Response|null */
    public function executeBulkActionWithData(string $actionName, array $data = [], bool $confirmed = false)
    {
        $action = $this->findBulkAction($actionName);

        if (! $action || ! $action->canExecute()) {
            return null;
        }

        return $this->runBulkAction($action, $data, $confirmed);
    }

    /**
     * The selected records the action may run on, asked one by one
     * ({@see BulkActionRecords}). The ones left out are counted to the user;
     * a run with none left is refused, out loud, rather than run on nothing.
     *
     * @return Collection<int, mixed>|null
     */
    protected function authorizedBulkRecords(BulkAction $action): ?Collection
    {
        [$records, $skipped] = $this->allowedSelectedRecords($action);

        if ($skipped === 0) {
            return $records;
        }

        if ($records->isEmpty()) {
            $this->sendNotification(Notification::error(__('wire-table::messages.bulk_no_records_allowed')));

            return null;
        }

        $this->sendNotification(Notification::warning(
            trans_choice('wire-table::messages.bulk_records_skipped', $skipped, ['count' => $skipped]),
        ));

        return $records;
    }

    /**
     * The frozen selection's keys the action may run on, for the shapes that
     * never hold the whole set as models (queued, streamed). Without a
     * per-record rule they are the frozen keys as they are; with one, the
     * records are read a chunk at a time and asked one by one, and the ones
     * left out are counted and refused the way {@see authorizedBulkRecords()}
     * does it.
     *
     * @return list<int|string>|null
     */
    protected function authorizedBulkKeys(BulkAction $action): ?array
    {
        $keys = $this->freezeSelectedRecordKeys();
        $table = $this->getTable();
        $guard = app(BulkActionRecords::class);

        if (! $guard->asksPerRecord($table, $action)) {
            return $keys;
        }

        $primaryKey = $table->getPrimaryKey();
        $allowed = [];
        $skipped = 0;

        foreach ($this->lazySelectedRecords($keys) as $record) {
            if (! $guard->allows($table, $action, $record)) {
                $skipped++;

                continue;
            }

            $allowed[] = $record->getAttribute($primaryKey);
        }

        if ($skipped === 0) {
            return $keys;
        }

        if ($allowed === []) {
            $this->sendNotification(Notification::error(__('wire-table::messages.bulk_no_records_allowed')));

            return null;
        }

        $this->sendNotification(Notification::warning(
            trans_choice('wire-table::messages.bulk_records_skipped', $skipped, ['count' => $skipped]),
        ));

        return $allowed;
    }

    /**
     * The selected records the action may run on, and how many were left out —
     * the one place every bulk path takes the selection from.
     *
     * @return array{0: Collection<int, mixed>, 1: int}
     */
    protected function allowedSelectedRecords(BulkAction $action): array
    {
        return app(BulkActionRecords::class)->partition($this->getTable(), $action, $this->getSelectedRecords());
    }

    /**
     * Stop a bulk action whose selection is larger than one request may load,
     * telling the user the number and the cap rather than failing silently.
     */
    protected function refuseOversizedBulkSelection(): bool
    {
        if (! $this->hasTooManySelectedRecords()) {
            return false;
        }

        $this->sendNotification(Notification::error(__('wire-table::messages.bulk_too_many', [
            'count' => $this->getSelectedRecordsCount(),
            'max' => (string) $this->getTable()->getBulkMaxRecords(),
        ])));

        return true;
    }

    /**
     * Execute table action with form data
     */
    #[ServerOnly]
    public function executeTableActionWithData(
        string $recordKey,
        string $actionName,
        array $data = [],
        bool $confirmed = false,
    ): ?Response {
        $action = $this->findRowAction($actionName, $recordKey);

        if (! $action) {
            return null;
        }

        $record = $this->resolveRowActionRecord($recordKey);

        // The same lock executeTableAction() and openActionModal() apply: this
        // is a public entry point too, and a forged call with data must not
        // reach a row (or a sub-row of a row) whose actions are withheld.
        if (! $record || $this->isRowActionLocked($recordKey, $record) || ! $action->canExecute($record)) {
            return null;
        }

        if ($this->refuseStaleActionRecord($action, $record)) {
            return null;
        }

        return $this->executeActionPipeline($action, [
            'record' => $record,
            'data' => $data,
        ], $recordKey, 'row', $confirmed);
    }

    /**
     * Refuse a locked action whose record moved while its modal was open.
     *
     * The baseline is the version captured when the frame was pushed, so the
     * window this closes is exactly the one the modal opened: read, type, submit.
     * The frame is popped either way — leaving it up would put the user back in
     * front of a form built from values that are no longer there, with no way to
     * tell that is what they were looking at.
     *
     * Nothing to compare against (an action opened before this shipped, a model
     * without timestamps, or a submit that reached here with no frame mounted)
     * means no refusal: {@see RecordVersion::conflicts()} treats an absent
     * baseline as "the client never had one", the same as it does for a cell.
     * Erring towards letting the write through is the right way round — the
     * alternative is refusing an action nothing is actually wrong with, and a
     * lock that cries wolf gets turned off.
     *
     * Which is also why the baseline is only trusted when the mounted frame is
     * for THIS record. Reading the top of the stack unconditionally would compare
     * one record's version against another's the moment the two disagree, and
     * every such comparison fails — a conflict reported where none happened.
     */
    protected function refuseStaleActionRecord(Action $action, Model $record): bool
    {
        if (! $action->usesOptimisticLock()) {
            return false;
        }

        $baseline = $this->mountedActionBaselineFor($record);

        if (! app(RecordVersion::class)->conflicts($record, $baseline)) {
            return false;
        }

        $this->popActionFrame();

        $this->sendNotification(Notification::warning(
            __('wire-table::messages.record_conflict')
        ));

        return true;
    }

    /**
     * The version captured when the modal for $record opened, or null when the
     * mounted frame is not about that record (or there is no frame at all).
     *
     * A sub-row action's frame is keyed by its {@see SubRowKey} and its record
     * is the child, so the child's half of the key is what names the record.
     */
    private function mountedActionBaselineFor(Model $record): ?string
    {
        $mountedKey = $this->getMountedActionState('recordKey');
        $mountedKey = SubRowKey::decode($mountedKey)[1] ?? $mountedKey;

        if ($mountedKey === null || (string) $mountedKey !== (string) $record->getKey()) {
            return null;
        }

        $baseline = $this->getMountedActionState('recordVersion');

        return is_string($baseline) ? $baseline : null;
    }
}
