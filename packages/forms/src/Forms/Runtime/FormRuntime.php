<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Forms\Runtime;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use NyonCode\WireCore\Core\State\StateHydrator;
use NyonCode\WireCore\Foundation\Components\Component;
use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireCore\Foundation\Contracts\HydratesState;
use NyonCode\WireCore\Foundation\Schema\Step;
use NyonCode\WireCore\Foundation\Schema\Wizard;
use NyonCode\WireCore\Foundation\Support\EnumResolver;
use NyonCode\WireCore\Foundation\Support\ReadPass;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Contracts\LoadsStateFromRecord;
use NyonCode\WireForms\Forms\Config\FormConfig;
use NyonCode\WireForms\Support\StateAccess;
use NyonCode\WireForms\Validation\FormValidationResolver;

/**
 * Orchestrates runtime operations: validate, save, getState.
 *
 * @internal This class is not part of the public API.
 */
final class FormRuntime
{
    /** @var array<int, Component>|null */
    private ?array $cachedFlatComponents = null;

    private bool $isPrepared = false;

    /**
     * {@see findComponent()} answers for any component, by path.
     *
     * @var array<string, Component|null>
     */
    private array $componentLookups = [];

    public function __construct(
        private readonly FormConfig $config,
        private readonly StateManager $stateManager,
    ) {}

    public function getStateManager(): StateManager
    {
        return $this->stateManager;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(): array
    {
        $this->prepare();

        // Shown layouts only: a field inside a hidden section or tab is as
        // unseen as a hidden field, so its rules must not block the submit and
        // its value must not reach the validated data the save writes.
        //
        // One read pass: validating writes no state, so what a field works out
        // while its rules are gathered still holds while they are checked.
        return ReadPass::run(fn (): array => $this->runValidation(new FormValidationResolver(
            $this->flattenComponents($this->config->schema, shownOnly: true),
            $this->config->statePath,
            $this->config->validationMessages,
            $this->collectRepeaters($this->config->schema, shownOnly: true),
        )));
    }

    /**
     * Validate only the fields inside one wizard step, so "Next" can gate on the
     * current step without flagging untouched later steps. A missing wizard or
     * out-of-range step index validates nothing (returns an empty array).
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateWizardStep(int $stepIndex, ?string $wizardName = null): array
    {
        $step = $this->findWizardStep($stepIndex, $wizardName);

        if ($step === null) {
            return [];
        }

        return ReadPass::run(fn (): array => $this->runValidation(new FormValidationResolver(
            $this->flattenComponents($step->getSchema(), shownOnly: true),
            $this->config->statePath,
            $this->config->validationMessages,
            $this->collectRepeaters($step->getSchema(), shownOnly: true),
        )));
    }

    /**
     * Absolute state paths owned by one wizard step's fields (wildcards for
     * repeaters), so the host can clear that step's stale error-bag entries
     * before revalidating.
     *
     * @return array<int, string>
     */
    public function getWizardStepFieldPaths(int $stepIndex, ?string $wizardName = null): array
    {
        return $this->findWizardStep($stepIndex, $wizardName)?->getDescendantFieldStatePaths() ?? [];
    }

    /**
     * Whether the schema contains a wizard — optionally one with the given name.
     */
    public function hasWizard(?string $wizardName = null): bool
    {
        return $this->getWizard($wizardName) !== null;
    }

    /**
     * The wizard in the schema — optionally the one with the given name, else the
     * first. A surface that renders the wizard's navigation itself (a modal
     * footer) needs the instance, not just its presence: its name scopes the
     * client-side events and its visible step count sizes the controls.
     */
    public function getWizard(?string $wizardName = null): ?Wizard
    {
        $this->prepare();

        return $this->findWizard($this->config->schema, $wizardName);
    }

    private function findWizardStep(int $stepIndex, ?string $wizardName): ?Step
    {
        $this->prepare();

        $wizard = $this->findWizard($this->config->schema, $wizardName);

        // getSteps() re-indexes over *visible* steps, matching the client's
        // rendered step order.
        return $wizard?->getSteps()[$stepIndex] ?? null;
    }

    /**
     * Locate a wizard in the schema, descending through nested layouts. With a
     * name, only a wizard of that name matches; without, the first one wins.
     *
     * @param  array<int, mixed>  $components
     */
    private function findWizard(array $components, ?string $wizardName): ?Wizard
    {
        foreach ($components as $component) {
            if ($component instanceof Wizard
                && ($wizardName === null || $component->getName() === $wizardName)
            ) {
                return $component;
            }

            if ($component instanceof LayoutComponent) {
                $found = $this->findWizard($component->getSchema(), $wizardName);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * Run a prepared resolver through the host (Livewire) or a standalone
     * validator — the shared tail of full-form and step-scoped validation.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function runValidation(FormValidationResolver $resolver): array
    {
        $rules = $resolver->getRules();
        $messages = $resolver->getMessages();
        $attributes = $resolver->getAttributes();

        // Nothing to check is an answer, not a request for the host's own rules:
        // Livewire reads `validate([])` as "use the component's rules()", so a form
        // made only of display fields (Html, Placeholder) threw MissingRulesException
        // on a host with none — and on a host with some, validated what it never showed.
        if ($rules === []) {
            return [];
        }

        $livewire = $this->stateManager->getLivewire();

        if ($livewire !== null) {
            return $livewire->validate(
                $rules,
                $messages,
                $attributes,
            );
        }

        // In standalone mode, nest state under statePath so rules like "data.name" match
        $state = $this->stateManager->getState();

        if ($this->config->statePath) {
            $validationData = [];
            data_set($validationData, $this->config->statePath, $state);
        } else {
            $validationData = $state;
        }

        return app('validator')->make($validationData, $rules, $messages)
            ->setAttributeNames($attributes)
            ->validate();
    }

    public function save(): mixed
    {
        $handler = new SaveHandler($this->config, $this);

        return $handler->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function fill(array $data): void
    {
        $data = $this->loadStateFromRecord($data);

        $definitions = $this->buildStateDefinitions();

        if (! empty($definitions)) {
            $data = (new StateHydrator)->hydrate($data, $definitions);
        }

        // Then let each field shape the cast value into its own state — the read
        // counterpart of SaveHandler's dehydration step (ADR 0021). Runs after
        // StateHydrator so a field receives the type-correct value, not raw input.
        $data = $this->hydrateFields($data);

        // Seed every schema key the caller did not provide with its field
        // ->default() (create-mode intent) or, failing that, its type-correct
        // blank. The union keeps incoming values, so a record's persisted value —
        // even an intentional null — is never overwritten by a default; only
        // genuinely-absent keys (create mode, or new/virtual fields the record
        // has no column for) fall back. This makes a plain ->fill() self-seed:
        // callers no longer have to list every field just so array inputs get an
        // array instead of collapsing.
        $data += $this->getInitialState();

        // Opt-in only: a field marked ->defaultOnNull() treats an edit-mode null
        // (or empty string) as unset and takes its default too. The union above
        // has already covered absent keys; this covers present-but-empty ones.
        $data = $this->applyDefaultOnNull($data);

        $data = $this->captureOptimisticLockBaseline($data);

        $model = $this->config->model;

        if ($model instanceof Model && $model->exists) {
            $baseline = $this->relationshipBaseline($model, $data);

            if ($baseline !== null) {
                $data[RelationshipBaseline::STATE_KEY] = $baseline;
            }
        }

        $this->stateManager->fill($data);
    }

    /**
     * Take the lock column's baseline again from the database, after a save
     * that moved it — so the next save of the same form compares with what this
     * one wrote, not with what the form was opened with. Only where a baseline
     * was captured: a form that had none stays unlocked, as documented.
     */
    public function refreshOptimisticLockBaseline(Model $record): void
    {
        $column = $this->config->optimisticLockColumn;

        if ($column === null || ! array_key_exists($column, $this->stateManager->getState())) {
            return;
        }

        // The raw column, as fill() took it ({@see captureOptimisticLockBaseline()})
        // and as the save's check reads it — not the model's cast value.
        $this->stateManager->set(
            $column,
            $record->newQueryWithoutScopes()->whereKey($record->getKey())->toBase()->value($column),
        );
    }

    /**
     * Take the relationship baseline again from the state the form holds now —
     * after a save, which wrote exactly that.
     */
    public function captureRelationshipBaseline(Model $record): void
    {
        $baseline = $this->relationshipBaseline($record, $this->stateManager->getState());

        if ($baseline !== null) {
            $this->stateManager->set(RelationshipBaseline::STATE_KEY, $baseline);
        }
    }

    /**
     * The rows each relationship repeater holds in `$state`, or null for a form
     * without one — it then carries no baseline at all.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, array<int|string, string|null>>|null
     */
    private function relationshipBaseline(Model $record, array $state): ?array
    {
        $repeaters = (new RelationshipSaveHandler)->relationshipRepeaters($this->config->schema);

        if ($repeaters === []) {
            return null;
        }

        return app(RelationshipBaseline::class)->capture(
            $record,
            $repeaters,
            $state,
            withVersions: $this->config->optimisticLockColumn !== null,
        );
    }

    /**
     * Let a field the record's attributes do not carry read its state off the
     * record ({@see LoadsStateFromRecord}) — only when the caller passed
     * nothing for it, and only for a record that exists.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function loadStateFromRecord(array $data): array
    {
        $record = $this->config->model;

        if (! $record instanceof Model || ! $record->exists) {
            return $data;
        }

        foreach ($this->getFlatComponents() as $component) {
            if (! $component instanceof LoadsStateFromRecord || array_key_exists($component->getName(), $data)) {
                continue;
            }

            $state = $component->loadStateFromRecord($record);

            if ($state !== null) {
                $data[$component->getName()] = $state;
            }
        }

        return $data;
    }

    /**
     * Fill the default of every ->defaultOnNull() field whose current value is
     * null or an empty string. Scoped to opted-in fields so no other field's
     * intentional null is ever overwritten.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyDefaultOnNull(array $data): array
    {
        foreach ($this->getFlatComponents() as $component) {
            if (! $component instanceof Field || ! $component->isDefaultOnNull()) {
                continue;
            }

            $name = $component->getName();

            if ($name === '' || ! in_array($data[$name] ?? null, [null, ''], true)) {
                continue;
            }

            $default = EnumResolver::scalarDeep($component->getDefault());

            if ($default !== null) {
                $data[$name] = $default;
            }
        }

        return $data;
    }

    /**
     * What a new repeater row starts with: the `->default()` each of its fields
     * declares, cast the way the field reads its state — and nothing for a field
     * that declares none.
     *
     * Defaults only, not the structural blanks {@see getInitialState()} adds: a
     * row of a relationship repeater becomes a record, and a key set to `null`
     * there overrides the column's own database default where an absent key
     * would have left it alone.
     *
     * @param  array<int, mixed>  $components  The row's schema.
     * @return array<string, mixed>
     */
    public function getDefaultStateFor(array $components): array
    {
        [, $defaults, $types] = $this->collectInitialState($components);

        $types = array_intersect_key($types, $defaults);

        return $types !== [] && $defaults !== [] ? (new StateHydrator)->hydrate($defaults, $types) : $defaults;
    }

    /**
     * The schema-derived initial state: a key for every field (and top-level
     * repeater) mapped to its ->default() when set, otherwise its type-correct
     * blank. This is the single canonical seed both {@see fill()} and modal
     * action hosts layer their fill/record/fillFormUsing data on top of.
     *
     * Read-only: it walks the raw schema without preparing the render-bound
     * component tree, so a host can seed the Livewire state bag at mount without
     * side effects on the instance that later renders.
     *
     * @return array<string, mixed>
     */
    public function getInitialState(): array
    {
        [$blank, $defaults, $types] = $this->collectInitialState($this->config->schema);

        // Defaults win over the structural blank; every field still has a key.
        $seed = $defaults + $blank;

        if ($types !== [] && $seed !== []) {
            $seed = (new StateHydrator)->hydrate($seed, $types);
        }

        return $seed;
    }

    /**
     * Walk the schema collecting each stateful component's blank value, its
     * explicit ->default() (only when non-null — an unset default must not
     * override a field's structural blank), and its hydration type hint.
     *
     * Layouts are descended into; a repeater is treated as a leaf whose own key
     * seeds to its default or an empty array — its per-item children live at
     * wildcard paths and are seeded when rows are added, never at the template
     * path.
     *
     * @param  array<int, mixed>  $components
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, string>}
     */
    private function collectInitialState(array $components): array
    {
        $blank = [];
        $defaults = [];
        $types = [];

        foreach ($components as $component) {
            if ($component instanceof Repeater) {
                $name = $component->getName();

                if ($name !== '') {
                    $blank[$name] = [];
                    $types[$name] = 'array';

                    $default = EnumResolver::scalarDeep($component->getDefault());

                    if ($default !== null) {
                        $defaults[$name] = $default;
                    }
                }

                continue;
            }

            if ($component instanceof LayoutComponent) {
                [$nestedBlank, $nestedDefaults, $nestedTypes] = $this->collectInitialState($component->getSchema());

                $blank += $nestedBlank;
                $defaults += $nestedDefaults;
                $types += $nestedTypes;

                continue;
            }

            if ($component instanceof Field) {
                $name = $component->getName();

                if ($name !== '') {
                    $blank[$name] = $component->getBlankState();

                    // An enum-cast column's ->default(Status::Draft) is an enum instance;
                    // the seed feeds Livewire state directly, so it must be scalar here for
                    // the same reason fill() normalises (see StateManager::fill()).
                    $default = EnumResolver::scalarDeep($component->getDefault());

                    if ($default !== null) {
                        $defaults[$name] = $default;
                    }

                    $type = $component->getStateType();

                    if ($type !== 'string') {
                        $types[$name] = $type;
                    }
                }
            }
        }

        return [$blank, $defaults, $types];
    }

    /**
     * When optimistic locking is enabled and a persisted model is configured,
     * snapshot the lock column's raw database value into form state so the
     * save-time comparison has a format-stable baseline that survives the
     * Livewire round trip. No-op when locking is off or the model is not yet
     * persisted (create mode).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function captureOptimisticLockBaseline(array $data): array
    {
        $column = $this->config->optimisticLockColumn;

        if ($column === null) {
            return $data;
        }

        $model = $this->config->model;

        if ($model instanceof Model && $model->exists) {
            $data[$column] = $model->getRawOriginal($column);
        }

        return $data;
    }

    /**
     * Collect state type hints from all field components in the schema.
     *
     * @return array<string, string>
     */
    /**
     * Apply every field's own hydration, then the owner's formatStateUsing(), to
     * the state about to be filled.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function hydrateFields(array $data): array
    {
        $record = $this->config->model instanceof Model ? $this->config->model : null;

        foreach ($this->getFlatComponents() as $component) {
            if (! $component instanceof Field) {
                continue;
            }

            $name = $component->getName();

            if ($name === '' || ! array_key_exists($name, $data)) {
                continue;
            }

            $value = $data[$name];

            if ($component instanceof HydratesState) {
                $value = $component->hydrateState($value, $record);
            }

            // The owner's callback last, over the value the field type already
            // shaped — the mirror image of the save path, where its counterpart
            // dehydrateStateUsing() also has the final say.
            $data[$name] = $component->applyStateFormatter($value, $record);
        }

        // Fields inside repeater rows and builder blocks: the flat pass above
        // treats a repeater as a leaf, so their own hydration needs the walk the
        // save path already takes.
        return (new StateDehydrator)->hydrateNested($data, $this->config->schema, $record);
    }

    /**
     * @return array<string, string>
     */
    private function buildStateDefinitions(): array
    {
        $definitions = [];

        foreach ($this->getFlatComponents() as $component) {
            if ($component instanceof Field) {
                $name = $component->getName();
                $type = $component->getStateType();

                if ($name !== '' && $type !== 'string') {
                    $definitions[$name] = $type;
                }
            }
        }

        return $definitions;
    }

    /**
     * @return array<string, mixed>
     */
    public function getState(): array
    {
        return $this->stateManager->getState();
    }

    /**
     * Prepare all components with state paths and disabled state.
     */
    public function prepare(): void
    {
        if ($this->isPrepared) {
            return;
        }

        $livewire = $this->stateManager->getLivewire();

        foreach ($this->config->schema as $component) {
            if ($component instanceof LayoutComponent) {
                $component->prepareChildren($this->config->statePath ?? '', $this->config->isLive, $livewire, $this->config->isDisabled);
            } elseif ($component instanceof Component) {
                if ($this->config->statePath) {
                    $component->statePath($this->config->statePath);
                }
                if ($this->config->isDisabled) {
                    $component->disabled();
                }
                if ($this->config->isLive && method_exists($component, 'live')) {
                    $component->live();
                }
                if ($livewire !== null) {
                    $component->livewire($livewire);
                }
            }
        }

        $this->isPrepared = true;

        // Give relationship-aware fields (e.g. BelongsToSelect) the form's parent
        // record, so they can resolve their related model — both to auto-load
        // options and to auto-create a new option from createOptionForm() without
        // an explicit createOptionUsing(). Only a Model instance carries a usable
        // relationship; a bare class string is instantiated for introspection.
        // Runs after isPrepared is set so getFlatComponents() (which calls
        // prepare()) short-circuits instead of recursing.
        $this->propagateRecordToFields();
    }

    /**
     * Hand the form's parent record to every field exposing a record() setter.
     */
    private function propagateRecordToFields(): void
    {
        $model = $this->config->model;

        $record = match (true) {
            $model instanceof Model => $model,
            is_string($model) => new $model,
            default => null,
        };

        if ($record === null) {
            return;
        }

        $this->applyRecordToSchema($this->config->schema, $record);
    }

    /**
     * Recursively set the parent record on record-aware fields throughout the
     * schema — including inside layouts and Repeater templates. A Repeater is a
     * LayoutComponent, so descending into its template schema is enough: each
     * per-item field is a (deep) clone of that template built in
     * getItemSchema(), and cloning carries the record reference into every item
     * (and hence into a repeater item's create/edit-option flow).
     *
     * @param  array<int, mixed>  $components
     */
    private function applyRecordToSchema(array $components, Model $record): void
    {
        foreach ($components as $component) {
            if (is_object($component) && method_exists($component, 'record')) {
                $component->record($record);
            }

            if ($component instanceof LayoutComponent) {
                $this->applyRecordToSchema($component->getSchema(), $record);
            }
        }
    }

    /**
     * Get flat list of all field components (recursively flattened).
     *
     * @return array<int, Component>
     */
    public function getFlatComponents(): array
    {
        if ($this->cachedFlatComponents !== null) {
            return $this->cachedFlatComponents;
        }

        $this->prepare();

        return $this->cachedFlatComponents = $this->flattenComponents($this->config->schema);
    }

    /**
     * @param  array<int, mixed>  $components
     * @return array<int, Component>
     */
    private function flattenComponents(array $components, bool $shownOnly = false): array
    {
        $flat = [];

        foreach ($components as $component) {
            if ($component instanceof Repeater) {
                // A repeater is a leaf for flattening: its template children live at
                // per-item wildcard paths and are validated via getRepeaters(), not
                // as flat fields at the (wrong) template path.
                continue;
            }

            if ($component instanceof LayoutComponent) {
                if ($shownOnly && ! StateAccess::isShown($component)) {
                    continue;
                }

                $flat = array_merge($flat, $this->flattenComponents($component->getSchema(), $shownOnly));
            } elseif ($component instanceof Component) {
                $flat[] = $component;
            }
        }

        return $flat;
    }

    /**
     * Locate the component bound to the given absolute state path.
     *
     * Flat fields (including layout-wrapped ones) are matched directly; paths
     * inside repeater items — `{repeater}.{index}.{field…}` — resolve through
     * the repeater's prepared per-item schema, so reactive dispatch (field
     * actions, live validation, afterStateUpdated, remote search) reaches
     * fields inside repeater items even though flattening treats a repeater as
     * a leaf. Nested repeaters resolve recursively. Returns null when no
     * component owns the path.
     */
    public function findComponentByStatePath(string $absolutePath): ?Component
    {
        return $this->findComponent($absolutePath, shownOnly: false);
    }

    /**
     * {@see findComponentByStatePath()}, but only for a component the user can
     * see: shown itself, and not inside a hidden layout or repeater.
     *
     * What every browser-called endpoint resolves through. Rendering a field
     * hidden is only a promise in the markup; the endpoint is still callable
     * with any path, so a field the user was never shown must not answer it.
     */
    public function findShownComponentByStatePath(string $absolutePath): ?Component
    {
        $component = $this->findComponent($absolutePath, shownOnly: true);

        return $component !== null && StateAccess::isShown($component) ? $component : null;
    }

    private function findComponent(string $absolutePath, bool $shownOnly): ?Component
    {
        $statePath = $this->config->statePath;

        // A path outside the form's state is no field of it — the host's other
        // properties pass through every `updated` hook and need no walk.
        if ($statePath !== null && $statePath !== '' && ! str_starts_with($absolutePath, $statePath.'.')) {
            return null;
        }

        // A shown-only lookup guards an endpoint, and whether a field is shown
        // follows the state the same request may just have changed: never
        // remembered.
        if ($shownOnly) {
            return $this->locateComponent($absolutePath, true);
        }

        // Otherwise once per request and path: a row's answer is a fresh clone
        // of the row's schema, and one update asks twice (afterStateUpdated,
        // then live validation). The clone is bound to the path, not to the
        // row's data, so it stays the right answer while the request lasts.
        if (array_key_exists($absolutePath, $this->componentLookups)) {
            return $this->componentLookups[$absolutePath];
        }

        return $this->componentLookups[$absolutePath] = $this->locateComponent($absolutePath, false);
    }

    private function locateComponent(string $absolutePath, bool $shownOnly): ?Component
    {
        $this->prepare();

        $flat = $shownOnly ? $this->flattenComponents($this->config->schema, shownOnly: true) : $this->getFlatComponents();

        foreach ($flat as $component) {
            if ($component->getStatePath() === $absolutePath) {
                return $component;
            }
        }

        return $this->findInRepeaters($this->collectRepeaters($this->config->schema, $shownOnly), $absolutePath, $shownOnly);
    }

    /**
     * @param  array<int, Repeater>  $repeaters
     */
    private function findInRepeaters(array $repeaters, string $absolutePath, bool $shownOnly): ?Component
    {
        foreach ($repeaters as $repeater) {
            if ($shownOnly && ! StateAccess::isShown($repeater)) {
                continue;
            }

            $base = $repeater->getStatePath().'.';

            if (! str_starts_with($absolutePath, $base)) {
                continue;
            }

            // The segment right after the repeater path must be an item index.
            $index = explode('.', substr($absolutePath, strlen($base)), 2)[0];

            if (! ctype_digit($index)) {
                continue;
            }

            $found = $this->searchItemComponents($this->itemSchemaAt($repeater, $index), $absolutePath, $shownOnly);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Search prepared item-schema clones (descending into layouts, recursing
     * into nested repeaters) for the component bound to the path.
     *
     * @param  array<int, mixed>  $components
     */
    private function searchItemComponents(array $components, string $absolutePath, bool $shownOnly): ?Component
    {
        $nestedRepeaters = [];

        foreach ($components as $component) {
            if ($component instanceof Repeater) {
                $nestedRepeaters[] = $component;

                continue;
            }

            if ($component instanceof LayoutComponent) {
                if ($shownOnly && ! StateAccess::isShown($component)) {
                    continue;
                }

                $found = $this->searchItemComponents($component->getSchema(), $absolutePath, $shownOnly);

                if ($found !== null) {
                    return $found;
                }

                continue;
            }

            if ($component instanceof Component && $component->getStatePath() === $absolutePath) {
                return $component;
            }
        }

        return $this->findInRepeaters($nestedRepeaters, $absolutePath, $shownOnly);
    }

    /**
     * The repeater bound to `$absolutePath` — one of the form's own, or one
     * nested in a row of another (`data.contacts.0.phones`).
     *
     * Separate from {@see findComponentByStatePath()}, which answers fields: a
     * repeater is a layout rather than a component, kept out of the flat list
     * and skipped when an item's schema is searched.
     */
    public function findRepeaterByStatePath(string $absolutePath): ?Repeater
    {
        return $this->findRepeaterIn($this->getRepeaters(), $absolutePath, shownOnly: false);
    }

    /**
     * {@see findRepeaterByStatePath()}, but only for a repeater the user can
     * see — itself, every layout around it and every row it is nested in.
     */
    public function findShownRepeaterByStatePath(string $absolutePath): ?Repeater
    {
        $this->prepare();

        return $this->findRepeaterIn($this->collectRepeaters($this->config->schema, shownOnly: true), $absolutePath, shownOnly: true);
    }

    /**
     * @param  array<int, Repeater>  $repeaters
     */
    private function findRepeaterIn(array $repeaters, string $absolutePath, bool $shownOnly): ?Repeater
    {
        foreach ($repeaters as $repeater) {
            if ($shownOnly && ! StateAccess::isShown($repeater)) {
                continue;
            }

            $path = $repeater->getStatePath();

            if ($path === $absolutePath) {
                return $repeater;
            }

            if (! str_starts_with($absolutePath, $path.'.')) {
                continue;
            }

            // The segment right after the repeater path must be an item index.
            $index = explode('.', substr($absolutePath, strlen($path) + 1), 2)[0];

            if (! ctype_digit($index)) {
                continue;
            }

            $found = $this->findRepeaterIn($this->collectRepeaters($this->itemSchemaAt($repeater, $index), $shownOnly), $absolutePath, $shownOnly);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The schema editing one row of `$repeater`, read against what the row
     * holds now — for a Builder, the block its `type` names.
     *
     * @return array<int, Component|LayoutComponent>
     */
    private function itemSchemaAt(Repeater $repeater, string $index): array
    {
        return $repeater->getItemSchemaFor((int) $index, $this->stateAt($repeater->getStatePath().'.'.$index));
    }

    /**
     * The value at an absolute state path (`data.blocks.1`), from the host
     * when there is one, else from the form's own container.
     */
    private function stateAt(string $absolutePath): mixed
    {
        $livewire = $this->stateManager->getLivewire();

        if ($livewire !== null) {
            return data_get($livewire, $absolutePath);
        }

        $statePath = $this->config->statePath;
        $relative = $statePath !== null && $statePath !== '' && str_starts_with($absolutePath, $statePath.'.')
            ? substr($absolutePath, strlen($statePath) + 1)
            : $absolutePath;

        return $this->stateManager->get($relative);
    }

    /**
     * Collect all repeaters in the schema (recursively), after preparation so
     * each repeater reports its resolved, prefixed state path.
     *
     * @return array<int, Repeater>
     */
    public function getRepeaters(): array
    {
        $this->prepare();

        return $this->collectRepeaters($this->config->schema);
    }

    /**
     * @param  array<int, mixed>  $components
     * @return array<int, Repeater>
     */
    private function collectRepeaters(array $components, bool $shownOnly = false): array
    {
        $repeaters = [];

        foreach ($components as $component) {
            if ($component instanceof Repeater) {
                $repeaters[] = $component;
            } elseif ($component instanceof LayoutComponent) {
                if ($shownOnly && ! StateAccess::isShown($component)) {
                    continue;
                }

                $repeaters = array_merge($repeaters, $this->collectRepeaters($component->getSchema(), $shownOnly));
            }
        }

        return $repeaters;
    }
}
