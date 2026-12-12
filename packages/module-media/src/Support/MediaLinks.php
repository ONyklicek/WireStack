<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use NyonCode\WireModuleMedia\Models\Media;

/**
 * A record's files, through `wire_mediables` — Laravel's `MorphToMany`, with
 * the record's key compared the way both shapes of the key column accept.
 *
 * `mediable_id` is an integer column until the application opts into string
 * keys ({@see MediableKeys}), and an integer-keyed model keeps working on both.
 * Three things in the stock relation assume the column has the model's type:
 *
 *  - the key is bound as the model has it. An integer compared with a string
 *    column makes MySQL convert every row and use no index;
 *  - eager loading inlines integer keys into the SQL, which PostgreSQL refuses
 *    to compare with a string column;
 *  - `whereHas()` joins the owner's key to the column, the same refusal — and
 *    for a native `uuid` key, too.
 *
 * So the key is always bound as a string, and the join casts the owner's key
 * when the column holds strings. Nothing else differs from the stock relation.
 *
 * @template TDeclaringModel of Model
 *
 * @extends MorphToMany<Media, TDeclaringModel>
 */
final class MediaLinks extends MorphToMany
{
    /** @return $this */
    protected function addWhereConstraints()
    {
        $this->query->where(
            $this->getQualifiedForeignPivotKeyName(), '=', MediableKeys::key($this->parent->{$this->parentKey})
        );

        $this->query->where($this->qualifyPivotColumn($this->morphType), $this->morphClass);

        return $this;
    }

    /** @param  array<int, TDeclaringModel>  $models */
    public function addEagerConstraints(array $models)
    {
        $this->whereInEager(
            'whereIn',
            $this->getQualifiedForeignPivotKeyName(),
            array_map(MediableKeys::key(...), $this->getKeys($models, $this->parentKey)),
        );

        $this->query->where($this->qualifyPivotColumn($this->morphType), $this->morphClass);
    }

    /**
     * @param  Builder<Media>  $query
     * @param  Builder<TDeclaringModel>  $parentQuery
     * @param  array<int, string>|string  $columns
     * @return Builder<Media>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
    {
        $connection = $this->related->getConnection();

        if (! app(MediableKeys::class)->areStrings($connection)) {
            return parent::getRelationExistenceQuery($query, $parentQuery, $columns);
        }

        $this->performJoin($query);

        $grammar = $query->getQuery()->getGrammar();

        return $query->select($columns)
            ->whereRaw(
                MediableKeys::castToString($connection, $grammar->wrap($this->getQualifiedParentKeyName()))
                .' = '.$grammar->wrap($this->getExistenceCompareKey())
            )
            ->where($this->qualifyPivotColumn($this->morphType), $this->morphClass);
    }
}
