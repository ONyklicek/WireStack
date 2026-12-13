<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Forms;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Traits\Macroable;
use Livewire\Component;
use Livewire\Drawer\Utils;
use NyonCode\WireCore\Actions\Contracts\ModalForm;
use NyonCode\WireCore\Core\Plugin\HookDispatch;
use NyonCode\WireCore\Core\Plugin\Hooks\FormConfiguringPayload;
use NyonCode\WireCore\Core\Plugin\Hooks\FormFillingPayload;
use NyonCode\WireCore\Core\Plugin\HookTarget;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireCore\Foundation\Schema\Wizard;
use NyonCode\WireCore\Foundation\Support\ReadPass;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Contracts\SavesAfterRecord;
use NyonCode\WireForms\Forms\Config\ConfigBuilder;
use NyonCode\WireForms\Forms\Config\FormConfig;
use NyonCode\WireForms\Forms\Runtime\FormRuntime;
use NyonCode\WireForms\Forms\Runtime\StaleModelException;
use NyonCode\WireForms\Forms\Runtime\StateDehydrator;
use NyonCode\WireForms\Forms\Runtime\StateManager;
use NyonCode\WireForms\Rendering\FormRenderer;
use NyonCode\WireForms\Support\NativeSubmit;
use NyonCode\WireForms\Validation\FormValidationResolver;

/**
 * Public form API. Users interact only with this class.
 *
 * Internally delegates to ConfigBuilder (fluent accumulation),
 * FormRuntime (validate, save, state), and FormRenderer (Blade output).
 */
class Form implements Htmlable, ModalForm
{
    /**
     * Macroable, for the reason `Table` and `BaseAction` already are: an
     * application or a package adds vocabulary to a class it does not own,
     * applied where the component is built. ADR 0030 named this as the missing
     * half of the extension story — the second-best path was absent everywhere
     * the first one was.
     */
    use Macroable;

    private ConfigBuilder $configBuilder;

    private ?FormConfig $config = null;

    private ?FormRuntime $runtime = null;

    private StateManager $stateManager;

    private ?FormRenderer $renderer = null;

    private bool $usePolicy = false;

    private bool $fieldPartials = false;

    /** Whether the fields render for a browser submit rather than for Livewire. */
    private bool $nativeSubmit = false;

    private ?Closure $authorizeUsingCallback = null;

    public function __construct()
    {
        $this->configBuilder = new ConfigBuilder;
        $this->stateManager = new StateManager;
    }

    public static function make(): static
    {
        return app(static::class);
    }

    /**
     * Answer a field update with the fields that changed, not the whole view.
     *
     * A `wire:model` commit re-renders the host component: on a 12-field form
     * that is 19 860 B of HTML to carry one field's 1 562 B — 12.7× raw, 2.3×
     * gzipped — plus the browser morphing all of it.
     *
     * With this on, the host renders the form's fields, compares each one's
     * markup against what it last sent, and answers with the ones that moved. It
     * is a comparison rather than a dependency analysis on purpose: a sibling
     * whose `options()`, `label()` or `helperText()` closure reads the updated
     * field's state produces different markup, and different markup is all this
     * has to notice.
     *
     * **What you trade.** The host's own view does not re-render on a field
     * update, so anything it draws *outside* the form — a live preview of the
     * data, a heading counting filled fields — keeps its previous value until the
     * next full render. A field appearing or disappearing is a shape change no
     * region can express and falls back to a full render on its own, so
     * `visibleWhen()` siblings stay correct without any help.
     */
    public function fieldPartials(bool $condition = true): static
    {
        $this->fieldPartials = $condition;

        return $this;
    }

    public function usesFieldPartials(): bool
    {
        return $this->fieldPartials;
    }

    /**
     * Render the fields for the browser's own form submit instead of Livewire.
     *
     * The `<form>` element stays with whoever is rendering — a sign-in screen
     * owns its action, its `@csrf` and its submit button — so this switches the
     * fields and nothing around them. A field that cannot submit natively raises
     * rather than rendering an input that posts nothing. See ADR 0036.
     *
     * Invalidates the memoized config, because the mode is decided on the
     * schema: a form switched after something already read its config would
     * otherwise render fields the switch never reached.
     */
    public function nativeSubmit(bool $native = true): static
    {
        $this->nativeSubmit = $native;

        $this->invalidateConfig();

        return $this;
    }

    /** Whether the fields render for a browser submit rather than for Livewire. */
    public function submitsNatively(): bool
    {
        return $this->nativeSubmit;
    }

    // ─── Livewire binding ──────────────────────────────────────────

    public function livewire(Component $component): static
    {
        $this->stateManager->setLivewire($component);

        return $this;
    }

    // ─── Schema & state ────────────────────────────────────────────

    /**
     * @param  array<int, mixed>  $components
     */
    public function schema(array $components): static
    {
        $this->configBuilder->schema($components);
        $this->invalidateConfig();

        return $this;
    }

    public function statePath(string $path): static
    {
        $this->configBuilder->statePath($path);
        $this->stateManager->setStatePath($path);
        $this->invalidateConfig();

        return $this;
    }

    /** The Livewire property the form's state is bound under, if any. */
    public function getStatePath(): ?string
    {
        return $this->getConfig()->statePath;
    }

    /**
     * Bind values to the fields, after anything installed has had its say.
     *
     * The way *in*, which forms had no seam for: `form.saving` shapes what
     * reaches the record, and nothing shaped what reaches the fields — so an
     * application could add a field to a module's form and could not change what
     * an existing one arrives holding.
     *
     * Here and not in `getInitialState()`: that answers the different question of
     * what a control needs before anything is bound, and an edit page calls both,
     * so a hook on each would fire twice per page — which is how a callback that
     * appends ends up appending twice.
     *
     * @param  array<string, mixed>  $data
     */
    public function fill(array $data): static
    {
        $payload = HookDispatch::typed(Hook::FormFilling, fn () => new FormFillingPayload(
            form: $this,
            data: $data,
            target: HookTarget::for(
                'form',
                $this->stateManager->getLivewire(),
                $this->configBuilder->getModel(),
            ),
        ));

        $this->getRuntime()->fill($payload !== null ? $payload->data : $data);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function state(array $data): static
    {
        return $this->fill($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function getState(): array
    {
        return $this->getRuntime()->getState();
    }

    /**
     * The schema-derived initial state: every field seeded with its ->default()
     * or type-correct blank. Hosts (e.g. action modals) use this to seed the
     * Livewire state bag so array fields never start missing/null, then layer
     * their own record/fillFormUsing data on top.
     *
     * @return array<string, mixed>
     */
    public function getInitialState(): array
    {
        return $this->getRuntime()->getInitialState();
    }

    // ─── Model & save ──────────────────────────────────────────────

    /** @param  class-string<Model>|Model|null  $model */
    public function model(string|Model|null $model): static
    {
        $this->configBuilder->model($model);
        $this->invalidateConfig();

        return $this;
    }

    /**
     * @throws AuthorizationException
     */
    public function save(): mixed
    {
        if (! $this->canSave()) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        return $this->getRuntime()->save();
    }

    public function using(Closure $fn): static
    {
        $this->configBuilder->using($fn);
        $this->invalidateConfig();

        return $this;
    }

    /**
     * Enable optimistic locking on updates.
     *
     * The lock column's value is captured when the form is filled from the
     * record. On save the current database value is re-read and, if it no longer
     * matches the captured baseline, the save is aborted with a
     * {@see StaleModelException} so a stale
     * write never silently overwrites a concurrent change.
     *
     * Set `->model($record)` before `->fill()` so the baseline can be captured.
     */
    public function optimisticLock(?string $column = 'updated_at'): static
    {
        $this->configBuilder->optimisticLock($column);
        $this->invalidateConfig();

        return $this;
    }

    public function mutateDataBeforeSave(Closure $fn): static
    {
        $this->configBuilder->mutateDataBeforeSave($fn);
        $this->invalidateConfig();

        return $this;
    }

    public function beforeSave(Closure $fn): static
    {
        $this->configBuilder->beforeSave($fn);
        $this->invalidateConfig();

        return $this;
    }

    public function afterSave(Closure $fn): static
    {
        $this->configBuilder->afterSave($fn);
        $this->invalidateConfig();

        return $this;
    }

    public function successMessage(string|Closure|null $message): static
    {
        $this->configBuilder->successMessage($message);
        $this->invalidateConfig();

        return $this;
    }

    public function disableSuccessNotification(): static
    {
        return $this->successMessage(null);
    }

    // ─── Validation ────────────────────────────────────────────────

    /**
     * @param  array<string, string>  $messages
     */
    public function validationMessages(array $messages): static
    {
        $this->configBuilder->validationMessages($messages);
        $this->invalidateConfig();

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValidationRules(): array
    {
        $resolver = new FormValidationResolver(
            $this->getFlatComponents(),
            $this->getConfig()->statePath,
            $this->getConfig()->validationMessages,
            $this->getRuntime()->getRepeaters(),
        );

        return $resolver->getRules();
    }

    /**
     * @return array<string, mixed>
     */
    public function validate(): array
    {
        return $this->getRuntime()->validate();
    }

    // ─── Wizard steps ──────────────────────────────────────────────

    /**
     * Validate only the fields inside one wizard step (see
     * {@see Wizard}), so step navigation
     * can gate on the current step without flagging later ones.
     *
     * @return array<string, mixed>
     */
    public function validateWizardStep(int $stepIndex, ?string $wizard = null): array
    {
        return $this->getRuntime()->validateWizardStep($stepIndex, $wizard);
    }

    /**
     * Whether the schema contains a wizard — optionally one with the given name.
     */
    public function hasWizard(?string $wizard = null): bool
    {
        return $this->getRuntime()->hasWizard($wizard);
    }

    /**
     * The wizard in the schema — optionally the one with the given name, else the
     * first. For a surface that renders the wizard's navigation itself and needs
     * its name (to scope the client-side events) and step count.
     */
    public function getWizard(?string $wizard = null): ?Wizard
    {
        return $this->getRuntime()->getWizard($wizard);
    }

    /**
     * Absolute state paths owned by one wizard step's fields (wildcards for
     * repeaters). Used by hosts to clear a step's stale error-bag entries.
     *
     * @return array<int, string>
     */
    public function getWizardStepFieldPaths(int $stepIndex, ?string $wizard = null): array
    {
        return $this->getRuntime()->getWizardStepFieldPaths($stepIndex, $wizard);
    }

    // ─── State ─────────────────────────────────────────────────────

    public function disabled(bool $disabled = true): static
    {
        $this->configBuilder->disabled($disabled);
        $this->invalidateConfig();

        return $this;
    }

    /**
     * Force wire:model.live on all fields.
     *
     * Required when the form is embedded in a component with polling — deferred
     * wire:model values are not included in poll requests, so Livewire re-renders
     * with empty server state and morphdom resets the inputs.
     */
    public function live(bool $condition = true): static
    {
        $this->configBuilder->live($condition);
        $this->invalidateConfig();

        return $this;
    }

    // ─── Authorization ────────────────────────────────────────────

    /**
     * Enable model policy auto-resolution.
     *
     * When enabled, the form auto-detects if the user has 'create' or 'update'
     * permission on the model. If denied, the form becomes read-only and
     * the save button is hidden.
     */
    public function authorize(bool $usePolicy = true): static
    {
        $this->usePolicy = $usePolicy;

        return $this;
    }

    /**
     * Override authorization with a custom callback.
     *
     * Example: ->authorizeUsing(fn (User $user) => $user->hasRole('editor'))
     */
    public function authorizeUsing(?Closure $callback): static
    {
        $this->authorizeUsingCallback = $callback;

        return $this;
    }

    /**
     * Check if the current user can save the form (create or update).
     */
    public function canSave(): bool
    {
        // Custom callback takes highest priority
        if ($this->authorizeUsingCallback) {
            $user = auth()->guard()->user();

            return $user ? (bool) ($this->authorizeUsingCallback)($user) : false;
        }

        if (! $this->usePolicy) {
            return true;
        }

        $model = $this->getModel();
        if (! $model) {
            return true;
        }

        if ($model instanceof Model && $model->exists) {
            return Gate::allows('update', $model);
        }

        $modelClass = $model instanceof Model ? $model::class : $model;

        return Gate::allows('create', $modelClass);
    }

    /**
     * Check if the form is read-only due to authorization.
     */
    public function isReadOnly(): bool
    {
        if ($this->authorizeUsingCallback) {
            return ! $this->canSave();
        }

        return $this->usePolicy && ! $this->canSave();
    }

    // ─── Introspection ─────────────────────────────────────────────

    public function isCreating(): bool
    {
        return $this->getConfig()->isCreating();
    }

    public function isEditing(): bool
    {
        return $this->getConfig()->isEditing();
    }

    /** @return class-string<Model>|Model|null */
    public function getModel(): string|Model|null
    {
        return $this->getConfig()->model;
    }

    /**
     * @return array<int, \NyonCode\WireCore\Foundation\Components\Component>
     */
    public function getFlatComponents(): array
    {
        return $this->getRuntime()->getFlatComponents();
    }

    /**
     * Locate the component bound to the given absolute state path — flat fields
     * directly, fields inside repeater items through the per-item schema (see
     * FormRuntime::findComponentByStatePath()). The canonical lookup used by
     * every reactive dispatch (afterStateUpdated, live validation, field
     * actions, remote search).
     */
    public function findComponentByStatePath(string $absolutePath): ?\NyonCode\WireCore\Foundation\Components\Component
    {
        return $this->getRuntime()->findComponentByStatePath($absolutePath);
    }

    /**
     * {@see findComponentByStatePath()}, limited to a component the user can
     * see — itself shown, and not inside a hidden layout or repeater. What a
     * browser-called endpoint resolves its field through.
     */
    public function findShownComponentByStatePath(string $absolutePath): ?\NyonCode\WireCore\Foundation\Components\Component
    {
        return $this->getRuntime()->findShownComponentByStatePath($absolutePath);
    }

    /**
     * The repeater (or builder) bound to `$repeaterStatePath`, if the user can
     * see it — what the add / remove / move endpoints act on.
     */
    public function findShownRepeaterByStatePath(string $repeaterStatePath): ?Repeater
    {
        return $this->getRuntime()->findShownRepeaterByStatePath($repeaterStatePath);
    }

    /**
     * What a new row of the repeater at `$repeaterStatePath` starts with — its
     * fields' declared defaults ({@see FormRuntime::getDefaultStateFor()}) —
     * or null when no repeater of this form sits at that path.
     *
     * For a Builder, `$block` names the block the row is added as, and the
     * defaults are that block's; a Builder row without one starts empty.
     *
     * @return array<string, mixed>|null
     */
    public function newRepeaterItemState(string $repeaterStatePath, ?string $block = null): ?array
    {
        $repeater = $this->getRuntime()->findRepeaterByStatePath($repeaterStatePath);

        if ($repeater === null) {
            return null;
        }

        return $this->getRuntime()->getDefaultStateFor($repeater->getItemSchemaFor(0, ['type' => $block]));
    }

    /**
     * The declared `->default()`s of these components, keyed by name
     * ({@see FormRuntime::getDefaultStateFor()}) — what a reset field of a
     * duplicated repeater row starts over on.
     *
     * @param  array<int, mixed>  $components
     * @return array<string, mixed>
     */
    public function defaultStateFor(array $components): array
    {
        return $this->getRuntime()->getDefaultStateFor($components);
    }

    /**
     * The part of `$data` this form writes to a record.
     *
     * For a host that persists a form's state itself rather than through
     * {@see save()} — an action modal does, since its state lives in the
     * action's frame. That state comes back from the browser, so it can carry
     * keys no field declared; written straight into `create()`/`update()` they
     * reach any attribute the model leaves fillable. What is kept is the set
     * the save lifecycle writes: the keys of the form's fields and repeaters,
     * minus a field that says it is no column (`dehydrated(false)`), one
     * that writes itself against the saved record ({@see SavesAfterRecord}),
     * and one the user could not edit — hidden, disabled or read-only.
     *
     * With `$creating`, a disabled or read-only field the browser's value was
     * dropped for gets its own `->default()` instead — what a new record would
     * have been shown. Off for an update, where the record keeps its value.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function writableData(array $data, bool $creating = false): array
    {
        $dehydrator = new StateDehydrator;
        $writable = $this->userEditableData($data, static fn (Field|Repeater $component): bool => ! $dehydrator->savesAfterRecord($component) && $component->isDehydrated());

        if ($creating) {
            $unwritable = $dehydrator->unwritableComponents($this->getSchema());

            $writable = $this->getRuntime()->getDefaultStateFor(array_values(array_filter(
                $unwritable['locked'],
                fn (object $component): bool => ! $dehydrator->savesAfterRecord($component) && $component->isDehydrated(),
            ))) + $writable;
        }

        return $writable;
    }

    /**
     * The part of `$data` the user could edit: every field and repeater this
     * form declares, minus the hidden, disabled and read-only ones — including
     * the ones {@see writableData()} leaves out because they write themselves
     * (a relationship repeater) or are no column. What a callback that does
     * its own writing is handed, such as a select's edit-option update.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function editableData(array $data): array
    {
        return $this->userEditableData($data, static fn (): bool => true);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Closure(Field|Repeater): bool  $keeps
     * @return array<string, mixed>
     */
    private function userEditableData(array $data, Closure $keeps): array
    {
        $editable = [];
        $dehydrator = new StateDehydrator;

        // Prepared first, so a disabled layout has cascaded into its fields.
        $this->getRuntime()->prepare();

        $unwritable = $dehydrator->unwritableComponents($this->getSchema());
        $skip = array_flip(array_map('spl_object_id', [...$unwritable['hidden'], ...$unwritable['locked']]));

        foreach ($dehydrator->payloadComponents($this->getSchema()) as $component) {
            if (! $keeps($component) || isset($skip[spl_object_id($component)])) {
                continue;
            }

            $name = $component->getName();

            if (Arr::has($data, $name)) {
                Arr::set($editable, $name, Arr::get($data, $name));
            }
        }

        return $editable;
    }

    /**
     * @return array<int, mixed>
     */
    public function getSchema(): array
    {
        return $this->configBuilder->getSchema();
    }

    // ─── Rendering ─────────────────────────────────────────────────

    public function toHtml(): string
    {
        return $this->renderingFields(fn (): string => $this->getRenderer()->toHtml());
    }

    /**
     * Run a render with the field-partial flag in view scope.
     *
     * The flag has to reach `partials.field-wrapper-start`, which is `@include`d
     * from 23 field views — and a field builds its view from PHP with an explicit
     * data array, so it inherits nothing from the form's own view. Shared scope is
     * the only channel that reaches it, the same one Livewire uses for `$errors`.
     *
     * Public because the host renders single fields through it too: a partial
     * whose markup lacked the anchor would not match the element it replaces, and
     * the next update would find nothing to morph into.
     *
     * The render is one {@see ReadPass}: nothing writes state while a form
     * draws itself, so a field may keep what it worked out (its label, its
     * options) for the rest of the render instead of asking its closures again.
     *
     * @param  Closure(): string  $render
     */
    public function renderingFields(Closure $render): string
    {
        $revert = Utils::shareWithViews('fieldPartials', $this->fieldPartials);

        try {
            return ReadPass::run($render);
        } finally {
            $revert();
        }
    }

    public function __toString(): string
    {
        return $this->toHtml();
    }

    // ─── Internal ──────────────────────────────────────────────────

    private function getConfig(): FormConfig
    {
        if ($this->config === null) {
            $this->configBuilder->schema($this->configuredSchema());
            $this->config = $this->configBuilder->build();
        }

        return $this->config;
    }

    /**
     * The schema, after anything installed has had its say.
     *
     * The counterpart of `table.configuring`, and the reason it exists: a plugin
     * — or a domain module's installer — could add a column to a list it does not
     * own and could not add a field to the form beside it. Dispatched here
     * because this is the one place a schema becomes a config, and the config is
     * memoized, so it runs once per form rather than once per render.
     *
     * @return array<int, mixed>
     */
    private function configuredSchema(): array
    {
        $schema = $this->configBuilder->getSchema();

        $payload = HookDispatch::typed(Hook::FormConfiguring, fn () => new FormConfiguringPayload(
            form: $this,
            schema: $schema,
            target: HookTarget::for(
                'form',
                $this->stateManager->getLivewire(),
                $this->configBuilder->getModel(),
            ),
        ));

        // Against null, not `?? $schema`: a callback that filters every field out
        // leaves an empty array, and the null-coalescing form would quietly put
        // the fields back.
        $schema = $payload !== null ? $payload->schema : $schema;

        // After the hook, never before it. A field a plugin adds here is a field
        // the browser has to post, and one switched on the declared schema would
        // have left it bound with `wire:model` — an input that looks right and
        // submits nothing, which is the exact failure ADR 0036 §2 refuses. The
        // guard runs on what will actually render, so an unsupported field
        // *added* by a callback is refused the same way a declared one is.
        if ($this->nativeSubmit) {
            NativeSubmit::prepare($schema);
        }

        return $schema;
    }

    private function getRuntime(): FormRuntime
    {
        if ($this->runtime === null) {
            $this->runtime = new FormRuntime(
                $this->getConfig(),
                $this->stateManager,
            );
        }

        return $this->runtime;
    }

    private function getRenderer(): FormRenderer
    {
        if ($this->renderer === null) {
            $this->renderer = new FormRenderer(
                $this->getConfig(),
                $this->getRuntime(),
            );
        }

        return $this->renderer;
    }

    private function invalidateConfig(): void
    {
        $this->config = null;
        $this->runtime = null;
        $this->renderer = null;
    }
}
