<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The options query of a relation-backed choice field, with the owner's scope
 * applied so that nothing added afterwards can widen it.
 *
 * A scope is the owner's `modifyOptionsQueryUsing()` callback, and it may end
 * in `orWhere()`. A condition appended after such a scope — a search term, a
 * key, a title — binds to its last disjunct only, so `tenant = mine OR vip`
 * plus `AND name LIKE …` returned every row of the first half whatever was
 * typed. Both shapes here close the scope first: {@see scoped()} wraps its
 * conditions in one nested group, which keeps its order and joins, and
 * {@see forKeys()} asks for the keys inside the scope as a subquery.
 */
final class OptionsQuery
{
    /**
     * The related model's query, scoped, with the scope's conditions grouped.
     *
     * @param  Closure|null  $scope  fn (Builder $query): ?Builder
     * @return Builder<Model>
     */
    public static function scoped(Model $model, ?Closure $scope): Builder
    {
        $query = $model->newQuery();

        if ($scope !== null) {
            $query = $scope($query) ?? $query;
        }

        $base = $query->getQuery();

        if ($base->wheres !== []) {
            $nested = $base->forNestedWhere();
            $nested->wheres = $base->wheres;
            $nested->bindings['where'] = $base->bindings['where'];

            $base->wheres = [];
            $base->bindings['where'] = [];
            $base->addNestedWhereQuery($nested);
        }

        return $query;
    }

    /**
     * The related rows keyed `$keys` that the scope returns.
     *
     * @param  array<int, mixed>  $keys
     * @return Builder<Model>
     */
    public static function forKeys(Model $model, ?Closure $scope, array $keys): Builder
    {
        $key = $model->getQualifiedKeyName();

        return $model->newQuery()
            ->whereKey($keys)
            ->whereIn($key, self::scoped($model, $scope)->select($key));
    }
}
