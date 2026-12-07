<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Lock the rows a query reads for an update, whatever the query joins.
 *
 * `lockForUpdate()` is enough until the query carries an outer join — which a
 * table sorted or filtered by a relation does. PostgreSQL then refuses the whole
 * statement ("FOR UPDATE cannot be applied to the nullable side of an outer
 * join"), so the write it guarded fails on that database alone. There the lock
 * names the model's own table (`FOR UPDATE OF …`): the rows being written are
 * the ones locked, and a joined row is only read. MySQL, MariaDB and SQL Server
 * lock through a join as it is, and SQLite has no row locks to take.
 */
final class RowLock
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function forUpdate(Builder $query): Builder
    {
        $base = $query->getQuery();

        // A raw expression as the source names no table to lock by.
        if ($query->getModel()->getConnection()->getDriverName() !== 'pgsql' || $base->joins === null || $base->joins === [] || ! is_string($base->from)) {
            return $query->lockForUpdate();
        }

        return $query->lock('for update of '.$base->getGrammar()->wrap(self::lockedName($base->from)));
    }

    /** The name the base table goes by in the query: its alias when it has one. */
    private static function lockedName(string $from): string
    {
        return Str::contains(strtolower($from), ' as ')
            ? trim((string) preg_replace('/^.*\s+as\s+/i', '', $from))
            : $from;
    }
}
