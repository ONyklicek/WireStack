<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Forms\Runtime;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use NyonCode\WireCore\Core\Hydration\CastResolver;
use NyonCode\WireCore\Core\Hydration\Dehydrator;
use NyonCode\WireCore\Core\Hydration\ValueTransformer;
use NyonCode\WireCore\Core\Plugin\HookDispatch;
use NyonCode\WireCore\Core\Plugin\Hooks\FormSavedPayload;
use NyonCode\WireCore\Core\Plugin\Hooks\FormSavingPayload;
use NyonCode\WireCore\Core\Plugin\HookTarget;
use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireCore\Foundation\Contracts\CanBeDehydrated;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\FileUpload;
use NyonCode\WireForms\Components\MorphToSelect;
use NyonCode\WireForms\Contracts\SavesAfterRecord;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Forms\Config\FormConfig;
use Throwable;

/**
 * Handles the save lifecycle: validate → mutate → beforeSave → persist → afterSave → notify.
 *
 * @internal This class is not part of the public API.
 */
final class SaveHandler
{
    private readonly StateDehydrator $dehydrator;

    /**
     * Object ids of the schema components whose browser value this save does
     * not take ({@see StateDehydrator::unwritableComponents()}).
     *
     * @var array<int, true>
     */
    private array $unwritable = [];

    private readonly RelationshipSaveHandler $relationships;

    /**
     * The key of every relationship row this save wrote, per repeater
     * ({@see RelationshipSaveHandler::save()}).
     *
     * @var array<string, array{keyName: string, keys: array<int|string, mixed>}>
     */
    private array $writtenRows = [];

    public function __construct(
        private readonly FormConfig $config,
        private readonly FormRuntime $runtime,
    ) {
        $this->dehydrator = new StateDehydrator;
        $this->relationships = new RelationshipSaveHandler;
    }

    public function save(): mixed
    {
        // 1. Validate
        $data = $this->runtime->validate();

        // Livewire's validate() returns the full component state keyed by statePath
        // (e.g. ['data' => ['name' => '...']]).  Unwrap so persist() gets flat attributes.
        if ($this->config->statePath && array_key_exists($this->config->statePath, $data)) {
            $data = (array) $data[$this->config->statePath];
        }

        // 1b. What the user could not edit is not taken from the browser: a
        // hidden field's value is nobody's, a disabled or read-only one keeps
        // the record's (or, for a new record, its own default).
        $data = $this->withoutUnwritableState($data);
        $data = $this->dehydrator->withoutUnwritableRows(
            $data,
            $this->config->schema,
            fn (array $components): array => $this->runtime->getDefaultStateFor($components),
            $this->runtime->getStateManager()->getState(),
        );

        // 1c. A morph select's two columns are validated under their own keys,
        // so they come back in the validated data — for a field the user could
        // not edit too. They are written from morphColumns() alone, which takes
        // them for writable fields only and checks them once more against the
        // types and records the field offers, before anything is written.
        foreach ($this->morphToSelectFields() as $field) {
            unset($data[$field->getTypeColumn()], $data[$field->getIdColumn()]);
        }

        $morphColumns = $this->morphColumns();

        // 2. Mutate data
        if ($this->config->mutateDataBeforeSave) {
            $data = ($this->config->mutateDataBeforeSave)($data);
            if ($data === null) {
                return null;
            }
        }

        // 2.5 – 7. The write, as one unit: a failure anywhere from storing a
        // file to afterSave() leaves neither a half-written record nor a stored
        // file nothing points at.
        try {
            $record = $this->write($data, $morphColumns);
        } catch (Throwable $e) {
            $this->settleStoredUploads(discard: true);

            if ($e instanceof StaleModelException) {
                $this->notifyConflict();
            }

            throw $e;
        }

        $this->settleStoredUploads(discard: false);

        // 7b. The form stays on the record it saved (an edit page does): what it
        // now holds is what was just written, so that is what the next save is
        // compared with — not what the form was opened with.
        if ($record instanceof Model && $this->config->model instanceof Model) {
            $this->rebaseline($record);
        }

        // 8. Plugin hook: form.saved (observation)
        $manager = HookDispatch::manager(Hook::FormSaved);

        if ($manager !== null) {
            $target = $this->hookTarget();

            $manager->runHook('form.saved', [
                'config' => $this->config,
                'record' => $record,
            ], $target);

            $manager->runTypedHook(
                'form.saved',
                new FormSavedPayload($this->config, $record, $target),
            );
        }

        // 9. Success notification
        $this->notifySuccess($record);

        return $record;
    }

    /**
     * Steps 2.5 to 7: dehydrate, the saving hooks, and the transactional write.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $morphColumns
     */
    private function write(array $data, array $morphColumns): mixed
    {
        // 2.5 Let each field shape its own value before it is persisted — the
        // write-path counterpart of getStateType() (ADR 0021). This is how a
        // FileUpload moves validated temporary uploads to permanent storage (so
        // an abandoned form leaves no orphan) and how a date field applies its
        // storage format and timezone.
        $data = $this->dehydrateFields($data);

        // 3. Plugin hook: form.saving (can modify data)
        //
        // One of the seven legacy names, so both dispatchers run — see
        // `PluginManager::callbackExpectsArray()`. The guard is HookDispatch's,
        // which is also where the `hasHook()` short-circuit comes from: this used
        // to build both payloads whenever a manager was bound at all.
        $manager = HookDispatch::manager(Hook::FormSaving);

        if ($manager !== null) {
            $target = $this->hookTarget();

            $payload = $manager->runHook('form.saving', [
                'config' => $this->config,
                'data' => $data,
            ], $target);
            $hookData = $payload['data'] ?? $data;
            $data = is_array($hookData) ? $hookData : $data;

            $typedPayload = $manager->runTypedHook(
                'form.saving',
                new FormSavingPayload($this->config, $data, $target),
            );
            $data = $typedPayload->data;
        }

        // 4. beforeSave hook (void)
        if ($this->config->beforeSave) {
            ($this->config->beforeSave)($data);
        }

        // 5 – 7 run in one database transaction: the record, its relationship
        // rows, the fields that save themselves and afterSave() commit together.
        return $this->transaction(function () use ($data, $morphColumns): mixed {
            // 5. Persist
            $record = $this->persist($data, $morphColumns);

            // 6. Save relationships (Repeater cascade)
            if ($record instanceof Model) {
                // Restore each relationship-repeater item's primary key, dropped by
                // validate() (the key is not a schema field, so it carries no rule).
                // Without it RelationshipSaveHandler matches no existing row and
                // recreates every child on update — losing its identity and any
                // column not present in the form.
                $data = $this->restoreRelationshipRepeaterKeys($record, $data);

                $this->writtenRows = $this->relationships->save(
                    $record,
                    $this->writable($this->relationships->relationshipRepeaters($this->config->schema)),
                    $data,
                    RelationshipBaseline::of($this->runtime->getStateManager()->getState()),
                    lockRows: $this->config->optimisticLockColumn !== null,
                );
            }

            // 6b. Fields that persist themselves against the saved record.
            //
            // After the record, never before: a new one has no key until it is
            // written, and a pivot row needs that key. Given the raw state rather
            // than the validated data, because these fields carry no rule of their
            // own and validate() drops what it was not asked about.
            foreach ($this->writable($this->afterRecordFields()) as $field) {
                $field->saveAfterRecord($record, $this->runtime->getStateManager()->getState()[$field->getName()] ?? null);
            }

            // 7. afterSave hook (void)
            if ($this->config->afterSave) {
                ($this->config->afterSave)($record);
            }

            return $record;
        });
    }

    /**
     * Run the write in a transaction on the record's own connection.
     *
     * @param  Closure(): mixed  $write
     */
    private function transaction(Closure $write): mixed
    {
        $model = $this->config->model;

        $connection = match (true) {
            $model instanceof Model => $model->getConnection(),
            is_string($model) => (new $model)->getConnection(),
            default => DB::connection(),
        };

        return $connection->transaction($write);
    }

    /**
     * Files the dehydration stored for this save: kept once it succeeded,
     * deleted again when it failed.
     */
    private function settleStoredUploads(bool $discard): void
    {
        foreach ($this->fileUploads($this->config->schema) as $field) {
            $discard ? $field->discardFreshUploads() : $field->keepFreshUploads();
        }
    }

    /**
     * Every FileUpload in the schema, the template of a repeater row included
     * — the instance a row's upload was stored through.
     *
     * @param  array<int, mixed>  $schema
     * @return array<int, FileUpload>
     */
    private function fileUploads(array $schema): array
    {
        $fields = [];

        foreach ($schema as $component) {
            if ($component instanceof FileUpload) {
                $fields[] = $component;
            } elseif ($component instanceof LayoutComponent) {
                $fields = [...$fields, ...$this->fileUploads($component->getSchema())];
            }
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $morphColumns
     */
    private function persist(array $data, array $morphColumns = []): mixed
    {
        // Custom persistence
        if ($this->config->using) {
            return ($this->config->using)($data);
        }

        $model = $this->config->model;

        if ($model === null) {
            throw FormConfigurationException::noModel();
        }

        // Whatever the schema says is not a column on this record: a relationship
        // repeater's has-many rows (written by RelationshipSaveHandler after the
        // parent), a relationship-bound Tags field, a morph select, a password
        // confirmation, anything an owner switched off with dehydrated(false).
        // Left in place, each would dehydrate a column that does not exist and
        // fatal. Only the payload is stripped — $data keeps every key for the
        // relationship pass and the after-record fields further down.
        foreach ($this->nonDehydratedNames() as $name) {
            unset($data[$name]);
        }

        // A MorphToSelect is dropped by the sweep above with everything else that
        // is not a column; what is particular to it is the replacement — the two
        // real columns it manages, checked in {@see morphColumns()}.
        $data = $morphColumns + $data;

        $dehydrator = new Dehydrator(new ValueTransformer, new CastResolver);

        // Update mode
        if ($model instanceof Model) {
            $this->verifyOptimisticLock($model);

            $dehydrator->dehydrate($data, $model);
            $model->save();

            return $model;
        }

        // Create mode (model is class-string)
        $instance = new $model;
        $dehydrator->dehydrate($data, $instance);
        $instance->save();

        return $instance;
    }

    /**
     * Drop the state of every component the user could not have edited.
     *
     * A new record still gets what a disabled or read-only field was going to
     * show it: the field's own default, taken from the schema rather than from
     * the state that carried it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutUnwritableState(array $data): array
    {
        $unwritable = $this->dehydrator->unwritableComponents($this->config->schema);
        $creating = ! $this->config->model instanceof Model || ! $this->config->model->exists;

        foreach ([...$unwritable['hidden'], ...$unwritable['locked']] as $component) {
            $this->unwritable[spl_object_id($component)] = true;

            unset($data[$component->getName()]);
        }

        if ($creating) {
            $data = $this->runtime->getDefaultStateFor($unwritable['locked']) + $data;
        }

        return $data;
    }

    /**
     * The given components minus those whose browser value this save does not
     * take.
     *
     * @template T of object
     *
     * @param  array<int, T>  $components
     * @return array<int, T>
     */
    private function writable(array $components): array
    {
        return array_values(array_filter(
            $components,
            fn (object $component): bool => ! isset($this->unwritable[spl_object_id($component)]),
        ));
    }

    /**
     * The `{name}_type` / `{name}_id` columns of every writable MorphToSelect.
     *
     * Read from raw state, the one source for writable and unwritable fields
     * alike, and checked by the field itself against what it offers
     * ({@see MorphToSelect::columnsFromState()}).
     *
     * @return array<string, mixed>
     */
    private function morphColumns(): array
    {
        $rawState = $this->runtime->getStateManager()->getState();
        $columns = [];

        foreach ($this->writable($this->morphToSelectFields()) as $field) {
            $columns += $field->columnsFromState($rawState);
        }

        return $columns;
    }

    /**
     * Apply every field's own dehydration to the data about to be persisted.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function dehydrateFields(array $data): array
    {
        return $this->dehydrator->dehydrate(
            $data,
            $this->config->schema,
            $this->config->model instanceof Model ? $this->config->model : null,
        );
    }

    /**
     * Names of schema components whose state must not be written to the record.
     *
     * Asked of the schema rather than enumerated here: a component says whether
     * it is a column, and the ones that are not say so for their own reasons —
     * a relation name, a morph pair, an owner's `dehydrated(false)`.
     * Both hosts of the payload — a field and a repeater — answer the
     * {@see CanBeDehydrated} contract, so the question is asked without a type
     * check.
     * {@see SavesAfterRecord} is the one implication left in this layer: a field
     * that writes itself against the saved record is by definition not a column
     * on it, so the contract answers for it and no field has to declare both.
     *
     * @return array<int, string>
     */
    private function nonDehydratedNames(): array
    {
        $names = [];

        foreach ($this->dehydrator->payloadComponents($this->config->schema) as $component) {
            if ($this->dehydrator->savesAfterRecord($component) || ! $component->isDehydrated()) {
                $names[] = $component->getName();
            }
        }

        return $names;
    }

    /**
     * Re-attach each relationship-repeater item's primary key from raw state. The
     * key is not a schema field, so validate() drops it; RelationshipSaveHandler
     * needs it to update an existing child in place instead of recreating it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function restoreRelationshipRepeaterKeys(Model $record, array $data): array
    {
        $rawState = $this->runtime->getStateManager()->getState();

        foreach ($this->relationships->relationshipRepeaters($this->config->schema) as $repeater) {
            $name = $repeater->getName();
            $relation = RelationshipBaseline::relation($record, $repeater);

            if ($relation === null || ! isset($data[$name]) || ! is_array($data[$name])) {
                continue;
            }

            $keyName = $relation->getRelated()->getKeyName();
            /** @var array<int|string, mixed> $rawItems */
            $rawItems = is_array($rawState[$name] ?? null) ? $rawState[$name] : [];

            foreach ($data[$name] as $index => $item) {
                if (! is_array($item) || array_key_exists($keyName, $item)) {
                    continue;
                }

                // Put back as sent — a value that is no key included, so the
                // write refuses the row rather than create it as new.
                $rawKey = data_get($rawItems, "{$index}.{$keyName}");
                if (RelationshipBaseline::rowKey($rawKey) !== null) {
                    $data[$name][$index][$keyName] = $rawKey;
                }
            }
        }

        return $data;
    }

    /**
     * MorphToSelect fields anywhere in the schema. Their own key is a morph
     * relation, not a column, and their `{name}_type` / `{name}_id` sub-fields
     * carry no validation rule — so the save payload needs both rewriting.
     *
     * @return array<int, MorphToSelect>
     */
    private function morphToSelectFields(): array
    {
        return $this->collectMorphToSelectFields($this->config->schema);
    }

    /**
     * Every field in the schema that saves itself after the record.
     *
     * @return array<int, Field&SavesAfterRecord>
     */
    private function afterRecordFields(): array
    {
        return $this->collectAfterRecordFields($this->config->schema);
    }

    /**
     * @param  array<int, mixed>  $schema
     * @return array<int, Field&SavesAfterRecord>
     */
    private function collectAfterRecordFields(array $schema): array
    {
        $fields = [];

        foreach ($schema as $component) {
            // Both, because the name comes from the field and the behaviour
            // from the contract: something that implements one without the other
            // is not a form field and has no name to remove from the data.
            if ($component instanceof Field && $component instanceof SavesAfterRecord && $this->dehydrator->savesAfterRecord($component)) {
                $fields[] = $component;
            } elseif ($component instanceof LayoutComponent) {
                $fields = array_merge($fields, $this->collectAfterRecordFields($component->getSchema()));
            }
        }

        return $fields;
    }

    /**
     * @param  array<int, mixed>  $schema
     * @return array<int, MorphToSelect>
     */
    private function collectMorphToSelectFields(array $schema): array
    {
        $fields = [];

        foreach ($schema as $component) {
            if ($component instanceof MorphToSelect) {
                $fields[] = $component;
            } elseif ($component instanceof LayoutComponent) {
                $fields = array_merge($fields, $this->collectMorphToSelectFields($component->getSchema()));
            }
        }

        return $fields;
    }

    /**
     * Optimistic locking guard (opt-in via Form::optimisticLock()).
     *
     * Compares the baseline lock value captured at fill time (carried in form
     * state) against the authoritative current database value. A mismatch means
     * the record was changed — or deleted — by someone else since the form was
     * opened, so the save is aborted before it can overwrite that change.
     *
     * @throws StaleModelException
     */
    private function verifyOptimisticLock(Model $model): void
    {
        $column = $this->config->optimisticLockColumn;

        if ($column === null || ! $model->exists) {
            return;
        }

        $state = $this->runtime->getStateManager()->getState();

        // No baseline captured (e.g. ->fill() ran before ->model()) — cannot
        // lock without a reference point, so fall through rather than block.
        if (! array_key_exists($column, $state)) {
            return;
        }

        // Read under a row lock, inside the save's transaction: a concurrent
        // save waits here until this one commits, so the check and the write
        // that follows it cannot interleave with another check-then-write.
        $current = $model->newQueryWithoutScopes()
            ->whereKey($model->getKey())
            ->lockForUpdate()
            ->first()
            ?->getRawOriginal($column);

        if ((string) $state[$column] === (string) $current) {
            return;
        }

        throw new StaleModelException($model, $column);
    }

    /**
     * Make what this save wrote the form's new starting point: each row it
     * created gets its key in the form's state, and the relationship and lock
     * baselines are taken again.
     *
     * Without the key a created row is new again on the next save — created a
     * second time, and the first copy removed as a row the user dropped. Without
     * the lock baseline the next save compares with the version from before this
     * one, and reports this user's own save as someone else's.
     */
    private function rebaseline(Model $record): void
    {
        $state = $this->runtime->getStateManager();

        foreach ($this->writtenRows as $name => $written) {
            foreach ($written['keys'] as $index => $key) {
                if (data_get($state->getState(), "{$name}.{$index}") !== null) {
                    $state->set("{$name}.{$index}.{$written['keyName']}", $key);
                }
            }
        }

        $this->runtime->captureRelationshipBaseline($record);
        $this->runtime->refreshOptimisticLockBaseline($record);
    }

    private function notifyConflict(): void
    {
        $managerClass = 'NyonCode\\WireCore\\Notifications\\NotificationManager';

        if (! class_exists($managerClass) || ! app()->bound($managerClass)) {
            return;
        }

        $manager = app($managerClass);
        $manager::error(trans('wire-forms::messages.stale'));
    }

    private function notifySuccess(mixed $record): void
    {
        $message = $this->resolveSuccessMessage($record);

        if ($message === null) {
            return;
        }

        $managerClass = 'NyonCode\\WireCore\\Notifications\\NotificationManager';

        if (! class_exists($managerClass) || ! app()->bound($managerClass)) {
            return;
        }

        $manager = app($managerClass);
        $manager::success($message);
    }

    private function resolveSuccessMessage(mixed $record): ?string
    {
        $message = $this->config->successMessage;

        if ($message === null) {
            return null;
        }

        if ($message === '__default__') {
            return $this->config->isEditing()
                ? trans('wire-forms::messages.updated')
                : trans('wire-forms::messages.created');
        }

        if ($message instanceof Closure) {
            return ($message)($record);
        }

        return $message;
    }

    /**
     * Where a save hook's callbacks are being run.
     *
     * The host is asked of the runtime rather than held here: a form may be
     * saved from a Livewire component, from a modal action or from nothing at
     * all, and only the state manager knows which. A form with no host is still
     * addressable by its model.
     */
    private function hookTarget(): HookTarget
    {
        return HookTarget::for(
            'form',
            $this->runtime->getStateManager()->getLivewire(),
            $this->config->model,
        );
    }
}
