<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Query;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * The value a relation sort orders by, as one correlated scalar subquery.
 *
 * A relation sort used to LEFT JOIN the related table, and the join had two
 * costs beyond the ORDER BY. It rode along into every COUNT and aggregate run
 * over the same query — the paginator's total, the footer's sums — which a
 * belongsTo leaves correct, only slower. And a hasOne that is one of many
 * (`latestOfMany()`, `ofMany()`, or simply several rows on the foreign key) was
 * joined on the foreign key alone: an order with two payments came back twice,
 * counted twice, summed twice.
 *
 * `ORDER BY (SELECT payments.amount FROM payments WHERE payments.order_id =
 * orders.id … LIMIT 1)` asks for exactly one value per row. It is built from the
 * relation itself (its existence query), so what the relation means — its own
 * where()s, the related model's global scopes, the one-of-many choice — is what
 * the sort reads, and COUNT strips it with the rest of the ORDER BY.
 *
 * A path of several singular relations nests: each step selects the next one's
 * subquery. Anything else — a to-many or morph step, a relation that does not
 * resolve — yields null, and the planner plans the sort as it always did.
 */
final class RelationSortSubquery
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<int, string>  $relationNames
     * @return Builder<Model>|null
     */
    public function build(string $modelClass, array $relationNames, string $column): ?Builder
    {
        if ($relationNames === [] || ! class_exists($modelClass)) {
            return null;
        }

        $parent = new $modelClass;

        return $this->step($parent, $parent->newQuery(), $relationNames, $column);
    }

    /**
     * @param  Builder<Model>  $parentQuery
     * @param  non-empty-array<int, string>  $relationNames
     * @return Builder<Model>|null
     */
    private function step(Model $parent, Builder $parentQuery, array $relationNames, string $column): ?Builder
    {
        $relation = $this->relation($parent, array_shift($relationNames));

        if ($relation === null) {
            return null;
        }

        $related = $relation->getRelated();
        // Built the way whereHas() builds its EXISTS: the relation's existence
        // query, then the relation method's own where()s merged in.
        $query = $relation->getRelationExistenceQuery($related->newQueryWithoutRelationships(), $parentQuery)
            ->mergeConstraintsFrom($relation->getQuery());
        $table = $this->tableOf($query);

        if ($relationNames === []) {
            return $query->select("{$table}.{$column}")->limit(1);
        }

        $inner = $this->step($related, $query, $relationNames, $column);

        if ($inner === null) {
            return null;
        }

        $query->getQuery()->columns = null;

        return $query->selectSub($inner, 'wire_sort_value')->limit(1);
    }

    /** @return Relation<Model, Model, mixed>|null */
    private function relation(Model $parent, string $name): ?Relation
    {
        $method = Str::camel($name);

        if (! method_exists($parent, $method)) {
            return null;
        }

        // Without the parent's constraints, as whereHas() builds it: on a model
        // with no key they would read "where order_id is null" — and a
        // one-of-many relation carries them into its inner query too.
        $relation = Relation::noConstraints(fn () => $parent->{$method}());

        return $relation instanceof BelongsTo || $relation instanceof HasOne || $relation instanceof HasOneThrough
            ? $relation
            : null;
    }

    /**
     * The name the related table goes by inside the subquery — its alias when
     * the relation points at its own table (Eloquent aliases it then).
     *
     * @param  Builder<Model>  $query
     */
    private function tableOf(Builder $query): string
    {
        $from = $query->getQuery()->from;
        $from = is_string($from) ? $from : $query->getModel()->getTable();

        return preg_match('/\s+as\s+(\S+)$/i', $from, $m) === 1 ? $m[1] : $from;
    }
}
