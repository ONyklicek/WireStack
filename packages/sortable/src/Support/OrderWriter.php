<?php

declare(strict_types=1);

namespace NyonCode\WireSortable\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;

/**
 * Write a set of order values in one statement.
 *
 * A drop that moves `n` rows used to cost `n` UPDATEs — one per row, each a round
 * trip, and on a board a full model `save()` apiece. This is one
 * `UPDATE … SET order = CASE key WHEN … THEN … END WHERE key IN (…)`, scoped
 * through the caller's query, so a key the scope does not cover still matches
 * nothing and is never written.
 *
 * The keys and values are written into the CASE as literals rather than bound —
 * a query-builder update drops the bindings of an expression value — through the
 * connection's own `escape()`, which leaves a number as it is and quotes a string
 * with the driver's quoting.
 */
final class OrderWriter
{
    /**
     * @param  Builder<Model>  $scope
     * @param  array<array-key, int|float|string>  $orders  key => order value
     */
    public function write(Builder $scope, string $orderColumn, string $primaryKey, array $orders): void
    {
        if ($orders === []) {
            return;
        }

        $query = (clone $scope)->reorder();
        $base = $query->getQuery();
        $grammar = $base->getGrammar();
        $connection = $base->getConnection();

        assert($connection instanceof Connection);

        $case = 'CASE '.$grammar->wrap($primaryKey);

        foreach ($orders as $key => $value) {
            $case .= ' WHEN '.$connection->escape($key).' THEN '.$connection->escape($value);
        }

        $case .= ' ELSE '.$grammar->wrap($orderColumn).' END';

        // Not a literal-string, and cannot be one: every value in it went through
        // the connection's escape() above.
        // @phpstan-ignore argument.type
        $query->whereIn($primaryKey, array_keys($orders))->update([$orderColumn => new Expression($case)]);
    }

    /**
     * Write the siblings of a moved record: in one statement, unless something
     * hears the model's saves — then each sibling is saved as a model, so an
     * observer keeping a search index or an audit trail in step still hears
     * about every row whose position changed.
     *
     * @param  Builder<Model>  $scope
     * @param  array<array-key, int|float|string>  $orders  key => order value
     */
    public function writeSiblings(Builder $scope, Model $record, string $orderColumn, array $orders): void
    {
        if ($orders === []) {
            return;
        }

        $keyName = $record->getKeyName();

        if (! $this->observed($record)) {
            $this->write($scope, $orderColumn, $keyName, $orders);

            return;
        }

        foreach ((clone $scope)->reorder()->whereKey(array_keys($orders))->get() as $sibling) {
            $sibling->setAttribute($orderColumn, $orders[$sibling->getKey()]);
            $sibling->save();
        }
    }

    /** Whether a `save()` of this model is heard by anything — an observer, a listener, a booted closure. */
    private function observed(Model $record): bool
    {
        $events = $record::getEventDispatcher();

        if ($events === null) {
            return false;
        }

        foreach (['saving', 'saved', 'updating', 'updated'] as $event) {
            if ($events->hasListeners('eloquent.'.$event.': '.$record::class)) {
                return true;
            }
        }

        return false;
    }
}
