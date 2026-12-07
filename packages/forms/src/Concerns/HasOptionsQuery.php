<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireForms\Support\OptionsQuery;

/**
 * Scoping the query a relation-backed choice offers its records from.
 *
 * One owner for `modifyOptionsQueryUsing()` across BelongsToSelect, Tags in
 * relationship mode and each MorphToSelect type. The same scope decides what
 * the field lists, what its search finds, and what it accepts back on submit
 * — so a row a tenant scope hides can be neither picked nor forged. The query
 * mechanics live in {@see OptionsQuery}.
 */
trait HasOptionsQuery
{
    /** @var Closure|null fn (Builder): ?Builder */
    protected ?Closure $modifyOptionsQueryUsing = null;

    /** Modify the options query with a callback (e.g. to scope or order it). */
    public function modifyOptionsQueryUsing(?Closure $callback): static
    {
        $this->modifyOptionsQueryUsing = $callback;

        return $this;
    }

    /**
     * The related model's query, scoped and closed against widening.
     *
     * @return Builder<Model>
     */
    protected function scopedOptionsQuery(Model $related): Builder
    {
        return OptionsQuery::scoped($related, $this->modifyOptionsQueryUsing);
    }

    /**
     * The related rows keyed `$keys` inside the scope.
     *
     * @param  array<int, mixed>  $keys
     * @return Builder<Model>
     */
    protected function scopedOptionKeysQuery(Model $related, array $keys): Builder
    {
        return OptionsQuery::forKeys($related, $this->modifyOptionsQueryUsing, $keys);
    }
}
