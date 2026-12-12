<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Services;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Core\Events\CellUpdated;
use NyonCode\WireCore\Core\Plugin\HookDispatch;
use NyonCode\WireCore\Core\Plugin\Hooks\CellUpdatingPayload;
use NyonCode\WireCore\Core\Plugin\HookTarget;
use NyonCode\WireCore\Core\Validation\ValidationPipeline;
use NyonCode\WireCore\Foundation\Contracts\DehydratesState;
use NyonCode\WireCore\Foundation\Contracts\HydratesState;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Support\CellEditOutcome;
use NyonCode\WireTable\Support\CellVersion;
use NyonCode\WireTable\Table;

/**
 * The stages of one inline-cell edit: guard, dehydrate, validate, commit, settle.
 *
 * This is the body of `WithTable::updateTableCell()` — a 166-line method in a
 * 2,200-line trait — lifted out so it can be read, tested and reused. It is
 * split into named stages rather than one `run()` because the two callers need
 * different granularity: a single cell edit runs every stage once, while a fill
 * over N rows writes one value to many records and must run the column-level
 * stages (guard, the record-less dehydrate and validation) exactly once, then
 * {@see commit()} and {@see settle()} per record.
 *
 * Deliberately not owned here: resolving and locking the record, and the
 * transaction. The caller decides those, exactly as {@see CellValueWriter}
 * already assumes ("the caller is expected to have locked the row already") —
 * one row under `lockForUpdate()` for an edit, a set under one transaction for a
 * fill.
 */
final class CellEditPipeline
{
    public function __construct(
        private readonly CellValueWriter $writer,
        private readonly RecordVersion $version,
        private readonly ValidationPipeline $validator,
        private readonly CellVersion $cellVersion,
    ) {}

    /**
     * Column-level refusals, checked before the value is touched at all.
     *
     * Runs before {@see dehydrate()} on purpose: dehydration can invoke an
     * author's `beforeSave()` closure, and a column the user may not write must
     * not run one.
     *
     * Returns null when the edit may proceed.
     */
    public function guard(Column $column): ?CellEditOutcome
    {
        if (! $column->isEditable()) {
            return CellEditOutcome::rejected(__('wire-table::messages.column_not_editable'));
        }

        // The canonical fail-CLOSED authorization owner (HasAuthorization), a Gate
        // check that works with Laravel policies and Spatie alike. It returns true
        // when no permission is configured, so unrestricted columns are unaffected.
        if (! $column->isAuthorized()) {
            return CellEditOutcome::rejected(__('wire-table::messages.no_permission_view'));
        }

        // The narrower ability — authorizeInline(), who may *write* the column —
        // is asked with the record, in guardRecord(): a policy's update() needs
        // the row, and asked about none it refuses everybody.
        return null;
    }

    /**
     * Record-level refusals: the table's lock on an inactive record and its
     * `update` authorization, for every editable column, the column's
     * `authorizeInline()` ability and `visibleForRecord()`, both asked with the
     * record, and the column's own per-record disabled state.
     *
     * The client-side disabled state is only cosmetic — a forged request
     * reaches the host all the same — so all of them are checked here, on the
     * write and on the live validation that predicts it. The table is optional
     * for a caller that has none; the column's own check runs either way.
     */
    public function guardRecord(Column $column, Model $record, ?Table $table = null): ?CellEditOutcome
    {
        if ($table?->isRecordEditLocked($record)) {
            return CellEditOutcome::rejected(__('wire-table::messages.no_permission_edit'));
        }

        if ($table !== null && ! $table->allowsRecordAbility('update', $record)) {
            return CellEditOutcome::rejected(__('wire-table::messages.no_permission_edit'));
        }

        // authorizeInline(): who may write this column, asked about this record.
        if (! $column->canInlineEdit($record)) {
            return CellEditOutcome::rejected(__('wire-table::messages.no_permission_edit'));
        }

        // A cell visibleForRecord() hides for this record is not drawn, so it is
        // not offered either: a forged write to it is refused like any other.
        if (! $column->isVisibleForRecord($record)) {
            return CellEditOutcome::rejected(__('wire-table::messages.no_permission_edit'));
        }

        if (method_exists($column, 'canEdit') && ! $column->canEdit($record)) {
            return CellEditOutcome::rejected(__('wire-table::messages.no_permission_edit'));
        }

        return null;
    }

    /**
     * Whether a refusal for this column depends on the record, so the write
     * must ask {@see guardRecord()} before it touches the value.
     *
     * {@see guard()} runs before dehydration so a column the user may not
     * write never runs its `beforeSave()`; a rule that needs the record cannot
     * be answered there, and this is how the caller knows to fetch it first.
     */
    public function guardsRecordBeforeWrite(Column $column, ?Table $table = null): bool
    {
        return $column->getInlineEditAbility() !== null
            || $column->hasRecordVisibility()
            || ($table !== null && $table->authorizesRecordAbility('update'));
    }

    /**
     * Apply the column's write-path transform (ADR 0021).
     *
     * Always call this on the client's original state, never on its own output:
     * `dehydrateState()` is a pure function of its arguments, which does not make
     * it idempotent under self-composition — feeding it back would apply a
     * `beforeSave()` closure twice.
     */
    public function dehydrate(Column $column, mixed $state, ?Model $record = null): mixed
    {
        return $column instanceof DehydratesState
            ? $column->dehydrateState($state, $record)
            : $state;
    }

    /**
     * The basic rules, checked before a record is fetched or locked.
     *
     * Returns null when the value passes, or when the column declares no
     * record-less rules.
     */
    public function validateWithoutRecord(Column $column, string $columnName, mixed $value): ?CellEditOutcome
    {
        $rules = $column->getEditableRules(null);

        if ($rules === []) {
            return null;
        }

        $result = $this->validator->validate(
            [$columnName => $value],
            [$columnName => $rules],
        );

        if (! $result->failed()) {
            return null;
        }

        $errors = $result->getError($columnName) ?? [];

        return CellEditOutcome::invalid(
            $errors[0] ?? __('wire-table::messages.validation_failed'),
            $errors,
        );
    }

    /**
     * Validate a value against a record, without writing anything.
     *
     * The live check behind an editable cell: the client asks "would this
     * save?" while the user is still typing, so it must see the same rules and
     * the same dehydrated value the commit would — a check that validates the
     * raw input and then stores something else has told the user nothing.
     *
     * Which is why this shares {@see dehydrate()} rather than repeating it.
     * Its previous home spelled `$column->dehydrateState($value, $record)` out
     * again, and a second copy of a rule is a rule that will diverge from the
     * commit path without anything failing.
     *
     * A column carrying its own `validate()` — `TextInputColumn` does — answers
     * for itself; that is the column's contract, not something to route around.
     *
     * @return array{valid: bool, errors: array<int, string>}
     */
    public function validateAgainstRecord(Column $column, string $columnName, mixed $value, Model $record): array
    {
        $value = $this->dehydrate($column, $value, $record);

        if (method_exists($column, 'validate')) {
            /** @var array{valid: bool, errors: array<int, string>} $result */
            $result = $column->validate($value, $record);

            return $result;
        }

        $rules = $column->getEditableRules($record);

        if ($rules === []) {
            return ['valid' => true, 'errors' => []];
        }

        $result = $this->validator->validate(
            [$columnName => $value],
            [$columnName => $rules],
        );

        if (! $result->failed()) {
            return ['valid' => true, 'errors' => []];
        }

        return [
            'valid' => false,
            'errors' => $result->getError($columnName) ?? [],
        ];
    }

    /**
     * The record-aware half: per-record permission, optimistic lock, the
     * record-aware dehydrate and validation, then the write.
     *
     * `$state` is the client's original state, not the output of
     * {@see dehydrate()} — see that method.
     *
     * The caller must already hold a transaction and a lock on `$record`.
     */
    public function commit(
        Column $column,
        string $columnName,
        Model $record,
        mixed $state,
        ?string $clientVersion,
        ?Table $table = null,
    ): CellEditOutcome {
        $oldValue = $record->{$columnName};

        if ($failure = $this->guardRecord($column, $record, $table)) {
            return $failure;
        }

        // A pivot column writes the record's pivot, and a record looked up
        // outside its relation has none. Saving nothing and answering success
        // is the one outcome that must not happen.
        if ($column->isPivot() && ! $record->getAttribute('pivot') instanceof Model) {
            return CellEditOutcome::rejected(__('wire-table::messages.column_not_editable'));
        }

        [$recordVersion, $relatedVersion] = $this->cellVersion->split($column, $clientVersion);

        if ($this->version->conflicts($record, $recordVersion)) {
            return $this->conflicted($column, $record, $record->{$columnName});
        }

        // A relation column writes the related row, not $record: that row is
        // locked and checked too, or a rename made elsewhere — on its own page,
        // from another row — leaves $record's version where it was and is
        // overwritten without a word.
        $related = $this->writer->relatedRow($column, $record);

        if ($related !== null) {
            if (! $this->lockRelated($related)) {
                return CellEditOutcome::rejected(__('wire-table::messages.record_not_found'));
            }

            if ($this->version->conflicts($related, $relatedVersion)) {
                return $this->conflicted($column, $record, $related->getAttribute((string) $column->getRelationshipAttribute()));
            }
        }

        $value = $this->dehydrate($column, $state, $record);

        if (method_exists($column, 'validate')) {
            $validation = $column->validate($value, $record);

            if (! $validation['valid']) {
                return CellEditOutcome::invalid(
                    $validation['errors'][0] ?? __('wire-table::messages.validation_failed'),
                    $validation['errors'],
                );
            }
        }

        // The one seam an inline edit had none of. Last, deliberately: the
        // column's own permission check, the optimistic-lock check and its
        // validation have all run, so a callback narrows what is written and
        // cannot widen past a guard the column declared — the ordering
        // `search.querying` follows around its policy check.
        //
        // Here rather than in the two callers: the inline editor and the fill
        // handle both funnel through this method, and a hook on one of them would
        // be a rule that a drag across a column quietly escapes.
        $payload = HookDispatch::typed(Hook::CellUpdating, fn () => new CellUpdatingPayload(
            column: $column,
            columnName: $columnName,
            record: $record,
            value: $value,
            oldValue: $oldValue,
            target: HookTarget::for('cell', null, $record),
        ));

        if ($payload !== null) {
            if ($payload->refusal !== null) {
                return CellEditOutcome::rejected($payload->refusal);
            }

            $value = $payload->value;
        }

        $record = $this->writer->write($column, $record, $columnName, $value);

        return CellEditOutcome::saved(
            $record,
            $this->cellVersion->stamp($column, $record),
            $value,
            $oldValue,
        );
    }

    /** A refused stale write, with the stored value and version to reconcile with. */
    private function conflicted(Column $column, Model $record, mixed $currentValue): CellEditOutcome
    {
        if ($column instanceof HydratesState) {
            $currentValue = $column->hydrateState($currentValue, $record);
        }

        return CellEditOutcome::conflicted(
            __('wire-table::messages.record_conflict'),
            $currentValue,
            $this->cellVersion->stamp($column, $record),
        );
    }

    /**
     * Lock the related row for the rest of the transaction and read it again
     * under the lock, in place — the instance the writer saves. False when the
     * row is gone.
     */
    private function lockRelated(Model $related): bool
    {
        $locked = $related->newQueryWithoutScopes()->whereKey($related->getKey())->lockForUpdate()->first();

        if (! $locked instanceof Model) {
            return false;
        }

        $related->setRawAttributes($locked->getAttributes(), sync: true);

        return true;
    }

    /**
     * Side effects that must happen after the lock is released: the column's
     * afterStateUpdated callback and the CellUpdated event.
     *
     * A no-op for anything but a successful commit. `$recordKey` is the key the
     * client sent, so the event carries the same identity the caller was given.
     */
    public function settle(
        CellEditOutcome $outcome,
        Column $column,
        string $hostId,
        string $columnName,
        mixed $recordKey,
    ): void {
        if (! $outcome->success || $outcome->record === null) {
            return;
        }

        if (method_exists($column, 'getAfterStateUpdatedCallback') && $column->getAfterStateUpdatedCallback()) {
            call_user_func($column->getAfterStateUpdatedCallback(), $outcome->record, $outcome->savedValue);
        }

        event(new CellUpdated($hostId, $columnName, $recordKey, $outcome->oldValue, $outcome->savedValue));
    }
}
