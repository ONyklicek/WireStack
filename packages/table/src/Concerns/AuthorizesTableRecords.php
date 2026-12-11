<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireCore\Actions\Concerns\ExercisesRecordAbility;
use NyonCode\WireCore\Actions\ModalFooterAction;
use NyonCode\WireCore\Foundation\Contracts\AuthorizesRecordAbilities;
use NyonCode\WireTable\Support\RecordAction;
use NyonCode\WireTable\Table;

/**
 * The table's rules about who may create, update, delete and view its records.
 *
 * `authorize()` asks the model's policy; the four `authorizeX()` overrides answer
 * instead of it. Configuration and one resolver — the places that act on a
 * record ask {@see allowsRecordAbility()} and nothing else:
 *
 *  - **an inline write** — a cell edit, its live validation, a fill — asks
 *    `update` in `Services\CellEditPipeline::guardRecord()`, and the editors
 *    are drawn read-only for a record it refuses (the rule reaches them the
 *    way the inactive-row lock does, {@see HasInactiveRecords});
 *  - **an action** that exercises an ability ({@see ExercisesRecordAbility} —
 *    `DeleteAction` deletes, `EditAction` updates, `ViewAction` views) asks it
 *    through `canExecute()`, which decides both the drawn button and the call;
 *  - **a bulk action** asks it once per selected record, and the records it
 *    refuses are left out of the run and counted.
 *
 * The table is that action's {@see AuthorizesRecordAbilities}: it hands itself
 * to every action it registers, inside groups too, so the answer is the
 * table's whatever surface draws the action.
 *
 * Nothing is asked until the table says so. A table without `authorize()` and
 * without an override allows everything here, exactly as before.
 *
 * @phpstan-require-extends Table
 */
trait AuthorizesTableRecords
{
    protected bool $usePolicy = false;

    protected bool|Closure|null $authorizeCreate = null;

    protected bool|Closure|null $authorizeUpdate = null;

    protected bool|Closure|null $authorizeDelete = null;

    protected bool|Closure|null $authorizeView = null;

    /**
     * Enable model policy auto-resolution.
     *
     * When enabled, create/update/delete/view permissions are resolved
     * automatically from the model's Laravel Policy. Fails closed: a model
     * without a policy, or a policy without the ability, refuses.
     */
    public function authorize(bool $usePolicy = true): static
    {
        $this->usePolicy = $usePolicy;
        $this->inactiveStatePending = true;

        return $this;
    }

    public function usesPolicy(): bool
    {
        return $this->usePolicy;
    }

    /**
     * Override create authorization (refuses an action that creates when denied).
     */
    public function authorizeCreate(bool|Closure $authorize = true): static
    {
        $this->authorizeCreate = $authorize;

        return $this;
    }

    /**
     * Override update authorization (per row: inline edits and update actions).
     */
    public function authorizeUpdate(bool|Closure $authorize = true): static
    {
        $this->authorizeUpdate = $authorize;
        $this->inactiveStatePending = true;

        return $this;
    }

    /**
     * Override delete authorization (per row: delete actions, bulk included).
     */
    public function authorizeDelete(bool|Closure $authorize = true): static
    {
        $this->authorizeDelete = $authorize;

        return $this;
    }

    /**
     * Override view authorization (per row: view actions).
     */
    public function authorizeView(bool|Closure $authorize = true): static
    {
        $this->authorizeView = $authorize;

        return $this;
    }

    /**
     * Check if the current user can create a new record.
     */
    public function canCreate(): bool
    {
        if ($this->authorizeCreate !== null) {
            return $this->authorizeCreate instanceof Closure
                ? (bool) ($this->authorizeCreate)()
                : $this->authorizeCreate;
        }

        $model = $this->authorizedModelClass();

        if ($this->usePolicy && $model !== null) {
            return Gate::allows('create', $model);
        }

        return true;
    }

    /**
     * Check if the current user can update the given record.
     */
    public function canUpdate(Model $record): bool
    {
        return $this->resolveRecordRule($this->authorizeUpdate, 'update', $record);
    }

    /**
     * Check if the current user can delete the given record.
     */
    public function canDelete(Model $record): bool
    {
        return $this->resolveRecordRule($this->authorizeDelete, 'delete', $record);
    }

    /**
     * Check if the current user can view the given record.
     */
    public function canView(Model $record): bool
    {
        return $this->resolveRecordRule($this->authorizeView, 'view', $record);
    }

    /**
     * The one question every place that acts on a record asks.
     *
     * `create` is answered with or without a record. Any other ability without
     * a record is the question asked before there is one, and is left to the
     * call that has it. An ability outside the four — `restore`, `forceDelete` —
     * goes to the policy when the table asks it, and is allowed otherwise.
     */
    public function allowsRecordAbility(string $ability, ?Model $record = null): bool
    {
        if ($ability === 'create') {
            return $this->canCreate();
        }

        if ($record === null) {
            return true;
        }

        // A record of another model — a sub-row's child — answers to its own
        // policy when the table asks one. The overrides are written for the
        // table's model (`fn (Order $record)`) and are never handed a child.
        if (! $this->ownsRecord($record)) {
            return ! $this->usePolicy || Gate::allows($ability, $record);
        }

        return match ($ability) {
            'update' => $this->canUpdate($record),
            'delete' => $this->canDelete($record),
            'view' => $this->canView($record),
            default => ! $this->usePolicy || Gate::allows($ability, $record),
        };
    }

    /**
     * Whether this table answers `$ability` itself — through the policy or an
     * override — rather than allowing it outright. The cheap check the per-row
     * paths take before asking anything per record.
     */
    public function authorizesRecordAbility(string $ability): bool
    {
        $override = match ($ability) {
            'create' => $this->authorizeCreate,
            'update' => $this->authorizeUpdate,
            'delete' => $this->authorizeDelete,
            'view' => $this->authorizeView,
            default => null,
        };

        return $this->usePolicy || $override !== null;
    }

    /**
     * Make this table the authority for every action in the list — inside
     * groups, record-action bindings, the actions a modal registers and its
     * footer actions too, at any depth.
     *
     * @param  iterable<mixed>  $actions
     */
    protected function handRecordAuthorityTo(iterable $actions): void
    {
        foreach ($actions as $action) {
            if ($action instanceof RecordAction) {
                $action = $action->getAction();
            }

            if ($action instanceof ActionGroup) {
                $this->handRecordAuthorityTo($action->getActions());
            } elseif ($action instanceof BaseAction) {
                $action->setRecordAuthority($this);
                $this->handRecordAuthorityTo($action->getRegisteredActions());
                $this->handRecordAuthorityTo($action->getModalFooterActions());
            } elseif ($action instanceof ModalFooterAction) {
                $action->setRecordAuthority($this);
            }
        }
    }

    /** The model this table lists, from `model()` or the query it was given. */
    private function authorizedModelClass(): ?string
    {
        if ($this->model !== null) {
            return $this->model;
        }

        return $this->query !== null ? $this->query->getModel()::class : null;
    }

    /** Whether the record is one of this table's own, rather than a sub-row's child. */
    private function ownsRecord(Model $record): bool
    {
        $model = $this->authorizedModelClass();

        return $model === null || $record instanceof $model;
    }

    /** An override when there is one, else the policy when asked, else allowed. */
    private function resolveRecordRule(bool|Closure|null $override, string $ability, Model $record): bool
    {
        if ($override !== null) {
            return $override instanceof Closure ? (bool) $override($record) : $override;
        }

        return ! $this->usePolicy || Gate::allows($ability, $record);
    }
}
