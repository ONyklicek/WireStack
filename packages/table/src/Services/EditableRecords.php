<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use NyonCode\WireCore\Foundation\Support\RowLock;
use NyonCode\WireTable\Table;

/**
 * The records an inline write is about, locked for it, found the way the table
 * lists them.
 *
 * Through `Table::getQuery()`, so a key outside the table's own scope matches
 * nothing. With the key qualified, because a table sorted or filtered by a
 * relation carries a join and both tables commonly have an `id`. And among the
 * trashed too when the table lists them (a `TrashedFilter`), exactly as
 * `Table::findRecord()` does for an action — a row the user can see is a row
 * the user's edit can reach.
 *
 * One query for every key: a paste sends a cell per entry, and a lock per cell
 * was a query per cell.
 */
final class EditableRecords
{
    /**
     * @param  array<int, int|string>  $keys
     * @return array<string, Model> keyed by the key as a string
     */
    public function lock(Table $table, array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $query = $table->getQuery();

        if ($table->resolvesTrashedRecords()) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        // RowLock: a table sorted or filtered by a relation carries an outer
        // join, and PostgreSQL refuses a plain FOR UPDATE over one.
        RowLock::forUpdate($query->whereIn($query->getModel()->getQualifiedKeyName(), array_values(array_unique($keys))));

        $records = [];

        /** @var Model $record */
        foreach ($query->get() as $record) {
            $records[(string) $record->getKey()] = $record;
        }

        return $records;
    }
}
