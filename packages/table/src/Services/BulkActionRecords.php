<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireTable\Table;

/**
 * Which of the selected records a bulk action may run on.
 *
 * A bulk action acts on records, so it is authorized per record — the button
 * is drawn without asking about any one of them, and this is where each one is
 * asked, by the host, before the callback sees the set:
 *
 *  - **the table's selection lock** — an inactive row that may not be ticked
 *    (`InactiveRow::selectable(false)`) is refused here too, which is what keeps
 *    it out of a "select all matching" selection: that one is a query, and the
 *    PHP predicate could not be put into it;
 *  - **the table's edit lock** for an action that updates (`BulkEditAction`, or
 *    any action whose record ability is `update`) — the record inline editing
 *    refuses is not written by the bulk twin of inline editing either;
 *  - **the action's own authorization** — `authorize()`, `permission()`,
 *    `authorizeUsing()` — asked with the record;
 *  - **the table's rule** for the ability the action exercises (`delete` for
 *    `DeleteBulkAction`), when the table asks it.
 *
 * The answer is the records allowed and the number left out; the host reports
 * the count and refuses a run with nothing left. A table and an action that
 * declare none of this get the selection back untouched.
 */
final class BulkActionRecords
{
    /**
     * @param  Collection<int, mixed>  $records
     * @return array{0: Collection<int, mixed>, 1: int} The records the action may run on, and how many were left out.
     */
    public function partition(Table $table, BulkAction $action, Collection $records): array
    {
        $allowed = $records->filter(fn (mixed $record): bool => $this->allows($table, $action, $record))->values();
        $skipped = $records->count() - $allowed->count();

        return [$skipped === 0 ? $records : $allowed, $skipped];
    }

    /**
     * Whether any record could be refused — the cheap check a path that holds
     * the selection as keys takes before reading a single model. False when the
     * table locks no inactive row, the action declares no authorization, and
     * the table does not answer the ability the action exercises.
     */
    public function asksPerRecord(Table $table, BulkAction $action): bool
    {
        if ($table->hasInactiveRecords() || $action->declaresAuthorization()) {
            return true;
        }

        $ability = $action->getRecordAbility();

        return $ability !== null && $table->authorizesRecordAbility($ability);
    }

    /** Whether the action may run on this one record. */
    public function allows(Table $table, BulkAction $action, mixed $record): bool
    {
        if (! $record instanceof Model) {
            return $action->isAuthorized($record);
        }

        $ability = $action->getRecordAbility();

        if ($table->isRecordSelectionLocked($record)
            || ($ability === 'update' && $table->isRecordEditLocked($record))) {
            return false;
        }

        return $action->isAuthorized($record)
            && ($ability === null || $table->allowsRecordAbility($ability, $record));
    }
}
