<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\Concerns\InteractsWithActions;
use NyonCode\WireCore\Actions\Concerns\InteractsWithHalt;
use NyonCode\WireCore\Actions\Support\ModalIslandHook;
use NyonCode\WireCore\Foundation\Support\StateSeal;
use NyonCode\WireCore\Notifications\Concerns\InteractsWithNotifications;
use NyonCode\WireForms\Forms\Form;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public host trait that lets any Livewire component declare and fully run
 * Actions — including modals, slide-overs, wizards, confirmation, forms, and the
 * whole lifecycle — without wire-table.
 *
 *   class EditPanel extends Component
 *   {
 *       use WithActions;
 *
 *       protected function actions(): array
 *       {
 *           return [$this->editOfferAction()];
 *       }
 *
 *       protected function editOfferAction(): Action
 *       {
 *           return Action::make('editOffer')
 *               ->label('Upravit')->icon('pencil')
 *               ->slideOver()->form([...])
 *               ->action(fn (array $data) => $this->save($data));
 *       }
 *   }
 *
 * In the view, render the actions with `<x-wire-actions::button :action="..." />`
 * (a click auto-mounts the action) and drop `<x-wire-actions::modal-host />` once
 * to render the mounted action's modal/slide-over/wizard/confirmation + form.
 *
 * It lives in wire-forms (not wire-core) because a form-capable host has to
 * compose the wire-forms field concerns; wire-core cannot depend on wire-forms.
 * The form-agnostic engine still lives in wire-core (InteractsWithActions).
 */
trait WithActions
{
    use DispatchesStateUpdates;

    // The form-hosting bridge overrides the core engine's form extension points
    // (no-op in core so a form-free host still works standalone).
    use InteractsWithActionForms, InteractsWithActions {
        InteractsWithActionForms::validateMountedActionForm insteadof InteractsWithActions;
        InteractsWithActionForms::dehydrateMountedActionFormData insteadof InteractsWithActions;
        InteractsWithActionForms::resolveHaltModalForm insteadof InteractsWithActions, InteractsWithHalt;
        InteractsWithActionForms::getActionModalFormInstance insteadof InteractsWithActions;
        InteractsWithActionForms::getActionModalFormInstanceForDepth insteadof InteractsWithActions;
    }
    use InteractsWithFieldActions;
    use InteractsWithFileUploads;

    // A halt is not an action feature — `InteractsWithHalt` is the whole of
    // "stop, ask, continue" and works on a component with no actions at all.
    // This host keeps only what is genuinely its own: a confirmed halt resumes
    // into the action that raised it rather than into a named method.
    use InteractsWithHalt {
        resumeHalt as protected resumeHaltByName;
    }
    use InteractsWithNotifications;
    use InteractsWithRepeaters;
    use InteractsWithSelectCreation;
    use InteractsWithWizards;

    /**
     * The live modal stack. Each open action modal is one frame; the last entry
     * is the active (top) modal and the rest render live but click-inert behind
     * it. Every frame carries its own meta and its own form-data bag, bound via
     * `wire:model="mountedActions.{depth}.data.*"`, so each level is an
     * independently reactive form and a nested modal can write back into an
     * ancestor's data (see the `$setParent`/`$setFrame` callback bindings).
     *
     * Frame shape:
     *   ['name'=>string, 'currentStep'=>int, 'isBulk'=>bool,
     *    'isHeaderAction'=>bool, 'record'=>['class'=>..,'key'=>..]|null,
     *    'arguments'=>array<string,mixed>, 'data'=>array<string,mixed>]
     *
     * Records are stored as serializable `{class,key}` descriptors (not Model
     * instances, which Livewire does not reliably serialize inside arrays) and
     * re-resolved by key on demand.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $mountedActions = [];

    /**
     * Whether the active (top) modal is shown. The modal-host binds its
     * `wire:model`/entangle to this stable flag rather than a per-frame,
     * depth-indexed path: the active modal element is reused across pushes/pops,
     * so a stable binding avoids an Alpine re-init (which would reset the enter
     * transition and briefly hide a resuming parent). Managed by push/pop.
     */
    public bool $actionModalOpen = false;

    /**
     * Live form-data bag for a halt modal's form.
     *
     * @var array<string, mixed>
     */
    public array $actionModalHaltData = [];

    // ==========================================
    // Reactive modal fields
    // ==========================================

    /**
     * Livewire trait hook (fires for every property, full path first): remember
     * a modal field's value before it changes.
     */
    public function updatingWithActions(string $name, mixed $value): void
    {
        $this->rememberActionFormStateBeforeUpdate($name);
    }

    /**
     * Livewire trait hook: a field in an action or halt modal changed — run its
     * `afterStateUpdated()` and live validation against the live modal bag, the
     * way a table host does for its own modals.
     */
    public function updatedWithActions(string $name, mixed $value): void
    {
        $this->dispatchActionFormStateUpdate($name);
    }

    // ==========================================
    // Action registry
    // ==========================================

    /**
     * The named actions this component exposes. Override to declare actions.
     *
     * @return array<int, Action>
     */
    protected function actions(): array
    {
        return [];
    }

    /**
     * Resolve a declared action by name. Override for lazy/large registries.
     */
    protected function resolveAction(string $name, ?Model $record = null): ?Action
    {
        foreach ($this->actions() as $action) {
            if ($action instanceof Action) {
                $found = $this->matchRegisteredAction($action, $name, $record);

                if ($found instanceof Action) {
                    return $found;
                }
            }
        }

        return null;
    }

    // ==========================================
    // Public Livewire entry points
    // ==========================================

    /**
     * Mount an action by name. For a modal/slide-over/wizard/confirmation action
     * this opens the modal and seeds the form; for a plain action it runs the
     * callback immediately. Pass `['record' => $model]` to scope it to a record.
     *
     * @param  array<string, mixed>  $arguments
     */
    /**
     * Open an action the command palette picked but cannot host.
     *
     * The palette resolves a row to an action *name* and stops there: it sits in
     * a sibling module that may not import this one, and it owns no modal to
     * open. A host that composes this trait owns both, so the name arrives as an
     * event and lands in the same `mountAction()` a button would have called.
     *
     * Nothing is trusted from the event beyond the name and the arguments. The
     * gate is `mountAction()`'s own `canExecute()`, which is why this is one line
     * rather than a second entry point with a second set of rules.
     *
     * @param  array<string, mixed>  $arguments
     */
    #[On('wire-palette-action')]
    /** @return Response|null */
    public function mountPaletteAction(string $name, array $arguments = [])
    {
        return $this->mountAction($name, $this->hydratePaletteArguments($arguments));
    }

    /**
     * Turn the palette's scalar record key back into a record.
     *
     * The event crosses a Livewire round trip, so what arrives is whatever
     * survived JSON — a key, never a model. `mountAction()` wants the model and
     * quietly drops anything that is not one, so a bare key would mean an action
     * mounted with no record and `canExecute(null)` deciding it.
     *
     * Only the host's *own* record is offered back, and only when the keys match.
     * Loading whatever the key names would let an event name a record this page
     * was never showing, which is an authorization decision made by whoever sent
     * the event rather than by the action.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    protected function hydratePaletteArguments(array $arguments): array
    {
        if (! isset($arguments['record']) || $arguments['record'] instanceof Model) {
            return $arguments;
        }

        $record = $this->paletteHostRecord();

        if ($record instanceof Model && (string) $record->getKey() === (string) $arguments['record']) {
            $arguments['record'] = $record;

            return $arguments;
        }

        unset($arguments['record']);

        return $arguments;
    }

    /**
     * Whatever record this host is already showing, under either of its names.
     *
     * Two accessors rather than one because the framework has two: a table host
     * exposes `getRecord()`, and a resource page composing `ResolvesOneRecord`
     * exposes the protected `resolveRecord()` and no public accessor at all.
     * Guessing only the first left every resource page unable to match the key it
     * was sent, which looked exactly like the action having no record.
     */
    protected function paletteHostRecord(): ?Model
    {
        foreach (['getRecord', 'resolveRecord'] as $accessor) {
            if (! method_exists($this, $accessor)) {
                continue;
            }

            $record = $this->{$accessor}();

            if ($record instanceof Model) {
                return $record;
            }

            if (is_object($record) && method_exists($record, 'unwrap') && ($native = $record->unwrap()) instanceof Model) {
                return $native;
            }
        }

        return null;
    }

    /**
     * Mount an action: open its modal, or run it at once when it has none — in
     * which case a file its callback returned comes back for Livewire to send.
     *
     * @param  array<string, mixed>  $arguments
     * @return Response|null
     */
    public function mountAction(string $name, array $arguments = [])
    {
        $record = $arguments['record'] ?? null;
        $record = $record instanceof Model ? $record : null;

        $action = $this->resolveAction($name, $record);

        if ($action === null || ! $action->canExecute($record) || $action->isDisabled($record)) {
            return null;
        }

        if (! $action->hasModal()) {
            return $this->runStandaloneAction($action, $record, [], $arguments);
        }

        // Stack a new live frame on top instead of replacing the current modal
        // (refused only at the runaway safety depth cap).
        if (! $this->canMountAnotherActionFrame()) {
            return null;
        }

        // The record is stored as a serializable {class,key} descriptor below and
        // re-exposed to callbacks as $record; drop it from the persisted
        // $arguments bag so a raw Model never re-enters a serialized frame.
        $storedArguments = $arguments;
        unset($storedArguments['record']);

        $this->pushActionFrame([
            'name' => $name,
            'currentStep' => 0,
            'isBulk' => false,
            'isHeaderAction' => $record === null,
            'record' => $this->describeFrameRecord($record),
            'arguments' => $storedArguments,
            'data' => $action->getFormDefaults($record),
        ]);

        $this->actionModalConfigCache = $action->getModalConfig($record);
        $this->actionModalFormInstance = $this->buildModalActionFormInstance($action, $record);

        return null;
    }

    /**
     * Validate the active modal's form and run its callback with the form data,
     * returning a file the callback produced so Livewire sends it.
     *
     * @return Response|null
     */
    public function callMountedAction()
    {
        [$action, $record] = $this->resolveCurrentModalAction();

        if ($action === null) {
            $this->unmountAction();

            return null;
        }

        $this->validateMountedActionForm();

        $stackVersionBefore = $this->actionStackVersion;

        $download = $this->runStandaloneAction(
            $action,
            $record instanceof Model ? $record : null,
            $this->dehydrateMountedActionFormData($this->getMountedActionFormData()),
            (array) $this->getMountedActionState('arguments', []),
        );

        // Auto-close only if the callback left the stack alone. If it opened a
        // nested modal, closed itself via $close(), or replaced this one, the
        // stack version changed and we leave whatever it settled on in place.
        if ($this->actionStackVersion === $stackVersionBefore) {
            $this->unmountAction();
        }

        return $download;
    }

    /**
     * Close the active modal. Pops the top frame; when a parent frame remains it
     * becomes the active modal (live, with its preserved/returned data), and only
     * when the stack empties is everything torn down.
     */
    public function unmountAction(): void
    {
        $this->closeMountedAction();
    }

    /**
     * Run a resolved action through the shared lifecycle pipeline.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $arguments
     * @return Response|null
     */
    protected function runStandaloneAction(Action $action, ?Model $record, array $data, array $arguments = [], bool $confirmed = false)
    {
        if (! $action->canExecute($record)) {
            return null;
        }

        $payload = ['data' => $data];
        if ($record instanceof Model) {
            $payload['record'] = $record;
        }

        $haltKey = $record instanceof Model ? (string) $record->getKey() : '__action__';

        // Exposed to the callback as `$arguments` when the action has no frame.
        $this->currentActionArguments = $arguments;

        try {
            return $this->executeActionPipeline(
                $action,
                $payload,
                $haltKey,
                $record instanceof Model ? 'row' : 'header',
                $confirmed,
            );
        } finally {
            $this->currentActionArguments = [];

            // A halt only carries a record *key*, which is not enough to run the
            // action again: the standalone host has no query to look a bare key up
            // in. So what raised the halt is remembered beside it, in the same
            // {class, key} shape a mounted frame stores.
            if (($this->mountedHalt['show'] ?? false) && ! array_key_exists('record', $this->mountedHalt)) {
                $this->mountedHalt['record'] = $this->describeFrameRecord($record);
                $this->mountedHalt['arguments'] = $arguments;

                // The resume now reads these too, so they are sealed with the rest.
                $this->sealHalt();
            }
        }
    }

    // ==========================================
    // Halt modal
    // ==========================================

    /**
     * What a confirmed halt resumes into on this host.
     *
     * A halt raised inside the pipeline resumes into the *action* that raised
     * it, not into a named method: it is re-executed with `$confirmed` true and
     * the halt's data merged in. A halt raised by
     * {@see InteractsWithHalt::halt()} on the same component carries a method
     * name instead, and falls through to the shared behaviour.
     *
     * A halt only carries a record *key*, which is not enough here — the
     * standalone host has no query to look a bare key up in — so the record and
     * the arguments the action was called with travel beside it.
     *
     * @param  array<string, mixed>  $resume
     * @param  array<string, mixed>  $data
     * @return Response|null
     */
    protected function resumeHalt(array $resume, array $data)
    {
        $name = $resume['actionName'] ?? null;
        $action = is_string($name) ? $this->resolveAction($name) : null;

        if ($action === null) {
            return $this->resumeHaltByName($resume, $data);
        }

        $record = $this->resolveFrameRecord($resume['record'] ?? null);
        $arguments = (array) ($resume['arguments'] ?? []);

        // The halt's own skipBeforeOnConfirm() decides whether the action's
        // before() hooks run on this pass.
        return $this->withHaltConfirmContext((array) ($resume['context'] ?? []), fn (): ?Response => $this->runStandaloneAction($action, $record, $data, $arguments, confirmed: true));
    }

    /**
     * @return array<string, mixed>
     */
    protected function haltResumeState(): array
    {
        return [
            'then' => $this->getHaltModalState('then'),
            'arguments' => (array) $this->getHaltModalState('arguments', []),
            'actionName' => $this->getHaltModalState('actionName'),
            'record' => $this->getHaltModalState('record'),
            'context' => (array) $this->getHaltModalState('context', []),
        ];
    }

    /**
     * The halt form's fields bind to this bag, so it — not the seed the halt was
     * raised with — is their live state.
     *
     * @return array<string, mixed>
     */
    protected function getHaltFormData(): array
    {
        return $this->actionModalHaltData;
    }

    protected function resolveHaltRecord(): ?Model
    {
        $record = $this->resolveFrameRecord($this->getHaltModalState('record'));

        return $record instanceof Model ? $record : null;
    }

    protected function afterHaltClosed(): void
    {
        $this->actionModalHaltData = [];
    }

    // ==========================================
    // Frame state seams (backed by $mountedActions)
    // ==========================================

    protected function actionFrameCount(): int
    {
        return count($this->mountedActions);
    }

    /**
     * @param  array<string, mixed>  $frame
     */
    protected function pushActionFrame(array $frame): void
    {
        // What the frame is — its action, record and arguments — is the
        // server's; only its form data and step are the browser's to change.
        $frame['seal'] = StateSeal::sign($this->frameSealPayload($frame), $this->frameSealScope());

        $this->mountedActions[] = $frame;
        $this->actionModalOpen = true;
        $this->actionStackVersion++;
        $this->resolvedActionFrameCache = [];

        // The incoming frame re-resolves its own form/infolist/config instances.
        $this->actionModalFormInstance = null;
        $this->actionModalInfolistInstance = null;
        $this->actionModalConfigCache = [];

        ModalIslandHook::frameMounted($this);
    }

    protected function popActionFrame(): void
    {
        array_pop($this->mountedActions);

        // Stays true while a parent frame remains (it becomes the active modal),
        // flips false only when the stack empties so the modal transitions out.
        $this->actionModalOpen = $this->mountedActions !== [];
        $this->actionStackVersion++;
        $this->resolvedActionFrameCache = [];

        $this->actionModalFormInstance = null;
        $this->actionModalInfolistInstance = null;
        $this->actionModalConfigCache = [];

        if ($this->mountedActions === []) {
            $this->haltModalFormInstance = null;
        }
    }

    /**
     * Mount an action by name at the top of the stack (backs
     * {@see replaceMountedAction()}). The standalone host has a single mount
     * path, so this delegates to {@see mountAction()} — the record travels in
     * `$arguments['record']` exactly as a direct mount.
     *
     * @param  array<string, mixed>  $arguments
     */
    protected function mountActionByName(string $name, array $arguments): void
    {
        $this->mountAction($name, $arguments);
    }

    protected function actionFrameStatePath(int $depth): string
    {
        return "mountedActions.{$depth}.data";
    }

    protected function getActionFrameState(int $depth, string $key, mixed $default = null): mixed
    {
        return $this->mountedActions[$depth][$key] ?? $default;
    }

    protected function setActionFrameState(int $depth, string $key, mixed $value): void
    {
        if ($depth < 0 || $depth >= $this->actionFrameCount()) {
            return;
        }

        $this->mountedActions[$depth][$key] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    protected function readActionFrameData(int $depth): array
    {
        $data = $this->mountedActions[$depth]['data'] ?? [];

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

        $this->mountedActions[$depth]['data'] = $data;
    }

    protected function writeActionFrameData(int $depth, string $path, mixed $value): void
    {
        if ($depth < 0 || $depth >= $this->actionFrameCount()) {
            return;
        }

        $data = $this->readActionFrameData($depth);
        data_set($data, $path, $value);
        $this->mountedActions[$depth]['data'] = $data;
    }

    protected function setHaltModalState(string $key, mixed $value): void
    {
        $this->mountedHalt[$key] = $value;

        // Whatever the halt pre-filled is the starting state of the bag its
        // fields bind to; seedHaltModalFormState() then adds a slot for every
        // field that declared no default.
        if ($key === 'formData') {
            $this->actionModalHaltData = is_array($value) ? $value : [];
        }
    }

    /**
     * A slot per declared field, under what the halt already filled in.
     *
     * `Form::getInitialState()` is the same seed an action modal opens with, so
     * a halt form starts where an action form would — and, more to the point,
     * every field has a path to entangle against.
     */
    protected function seedHaltModalFormState(Form $form): void
    {
        $this->actionModalHaltData = array_merge($form->getInitialState(), $this->actionModalHaltData);
    }

    /**
     * Per-request memo of resolved `[action, context]` per depth, so one render
     * (config + form + validation reading the same frame) re-resolves the action
     * and re-hydrates its record only once. Not a Livewire property — rebuilt each
     * request; cleared on push/pop since a frame's record never changes in place.
     *
     * @var array<int, array{0: Action|null, 1: mixed}>
     */
    protected array $resolvedActionFrameCache = [];

    /**
     * Resolve the action + record context for the frame at the given depth.
     *
     * @return array{0: Action|null, 1: mixed}
     */
    protected function resolveActionForFrame(int $depth): array
    {
        if (array_key_exists($depth, $this->resolvedActionFrameCache)) {
            return $this->resolvedActionFrameCache[$depth];
        }

        $frame = $this->mountedActions[$depth] ?? [];
        $name = $frame['name'] ?? null;

        // A frame whose action, record or arguments were rewritten since the
        // server pushed it resolves to nothing — as if it named no action.
        if (! $name || ! StateSeal::verify($frame['seal'] ?? null, $this->frameSealPayload($frame), $this->frameSealScope())) {
            return [null, null];
        }

        $record = $this->resolveFrameRecord($frame['record'] ?? null);
        $action = $this->resolveAction((string) $name, $record);

        if ($action === null) {
            return [null, null];
        }

        return $this->resolvedActionFrameCache[$depth] = [$action, $record];
    }

    /**
     * The part of a frame the server decided.
     *
     * @param  array<string, mixed>  $frame
     * @return array<string, mixed>
     */
    private function frameSealPayload(array $frame): array
    {
        return [
            'name' => $frame['name'] ?? null,
            'record' => $frame['record'] ?? null,
            'arguments' => $frame['arguments'] ?? [],
            'isBulk' => $frame['isBulk'] ?? false,
            'isHeaderAction' => $frame['isHeaderAction'] ?? false,
        ];
    }

    private function frameSealScope(): string
    {
        return 'frame|'.$this->getId();
    }

    /**
     * Reduce a record to a serializable `{class, key}` descriptor for a frame.
     * Returns null for a transient/keyless model.
     *
     * @return array{class: class-string<Model>, key: mixed}|null
     */
    protected function describeFrameRecord(?Model $record): ?array
    {
        if ($record === null || $record->getKey() === null) {
            return null;
        }

        return ['class' => $record::class, 'key' => $record->getKey()];
    }

    /**
     * Re-resolve a frame's record descriptor back to a Model instance.
     *
     * @param  array{class: class-string<Model>, key: mixed}|null  $descriptor
     */
    protected function resolveFrameRecord(?array $descriptor): ?Model
    {
        if ($descriptor === null || ! isset($descriptor['class'], $descriptor['key'])) {
            return null;
        }

        $class = $descriptor['class'];

        return $class::query()->find($descriptor['key']);
    }
}
