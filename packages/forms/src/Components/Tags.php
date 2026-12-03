<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use NyonCode\WireCore\Foundation\Concerns\HasRelationship;
use NyonCode\WireCore\Foundation\Concerns\HasSheetOnMobile;
use NyonCode\WireForms\Concerns\HasItemLimits;
use NyonCode\WireForms\Contracts\LoadsStateFromRecord;
use NyonCode\WireForms\Contracts\SavesAfterRecordConditionally;

/**
 * Free-form tag input with optional suggestions, limits, and relationship support.
 *
 * Bound with `->relationship('tags', 'name')`, the chips are the titles of a
 * many-to-many's related rows: an edit form reads them off the record, and a
 * save syncs the relation to them — creating a row for a tag that has none,
 * unless {@see allowNew()} is off and the list is closed.
 */
class Tags extends Field implements LoadsStateFromRecord, SavesAfterRecordConditionally
{
    use HasItemLimits;
    use HasRelationship;
    use HasSheetOnMobile;

    /** @var array<int, string>|Closure */
    protected array|Closure $suggestions = [];

    /** @var array<int, string> */
    protected array $splitKeys = ['Enter', ','];

    protected bool $allowNew = true;

    protected bool $allowDuplicates = false;

    /**
     * Set predefined tag values offered as autocomplete suggestions.
     *
     * @param  array<int, string>|Closure  $suggestions  Predefined values shown as autocomplete.
     */
    public function suggestions(array|Closure $suggestions): static
    {
        $this->suggestions = $suggestions;

        return $this;
    }

    /**
     * Set the keys that commit the current input as a tag.
     *
     * @param  array<int, string>  $keys  Keys that commit the current input as a tag (e.g. ['Enter', ',']).
     */
    public function splitKeys(array $keys): static
    {
        $this->splitKeys = $keys;

        return $this;
    }

    /** Allow the user to create tags not in the suggestions list. */
    public function allowNew(bool $condition = true): static
    {
        $this->allowNew = $condition;

        return $this;
    }

    /** Allow the same tag value to be added more than once. */
    public function allowDuplicates(bool $condition = true): static
    {
        $this->allowDuplicates = $condition;

        return $this;
    }

    /**
     * A relationship-bound Tags field is keyed by a relation name, not a column;
     * its rows are synced against that relation, so the key itself must never
     * reach the record. A plain, column-backed Tags field keeps its array value.
     */
    public function isDehydrated(): bool
    {
        return $this->relationship === null && parent::isDehydrated();
    }

    /** A relationship-bound field syncs its relation after the record is saved. */
    public function savesAfterRecord(): bool
    {
        return $this->relationship !== null;
    }

    /**
     * The titles of the record's related rows, for a relationship-bound field.
     */
    public function loadStateFromRecord(Model $record): mixed
    {
        $relation = $this->tagRelation($record);

        if ($relation === null) {
            return null;
        }

        return $relation->pluck($relation->getRelated()->qualifyColumn((string) $this->titleAttribute))
            ->map(static fn (mixed $title): string => (string) $title)
            ->values()
            ->all();
    }

    /**
     * Sync the relation to the chips: an existing row by its title, a new one
     * created for a title that has none — or, with {@see allowNew()} off, left
     * out, since a closed list has nothing new to offer.
     */
    public function saveAfterRecord(Model $record, mixed $state): void
    {
        $relation = $this->tagRelation($record);

        if ($relation === null) {
            return;
        }

        $titleAttribute = (string) $this->titleAttribute;
        $related = $relation->getRelated();

        $titles = array_values(array_unique(array_filter(
            array_map(static fn (mixed $tag): string => trim(is_scalar($tag) ? (string) $tag : ''), is_array($state) ? $state : []),
            static fn (string $tag): bool => $tag !== '',
        )));

        $ids = $related->newQuery()->whereIn($titleAttribute, $titles)->pluck($related->getKeyName(), $titleAttribute)->all();

        if ($this->allowNew) {
            foreach (array_diff($titles, array_keys($ids)) as $title) {
                $ids[$title] = $related->newQuery()->create([$titleAttribute => $title])->getKey();
            }
        }

        $relation->sync(array_values($ids));
    }

    /**
     * The many-to-many this field is bound to on the record, or null when it
     * is not bound (or the name is not such a relation).
     *
     * @return BelongsToMany<Model, Model>|null
     */
    private function tagRelation(Model $record): ?BelongsToMany
    {
        if ($this->relationship === null || $this->titleAttribute === null || ! method_exists($record, $this->relationship)) {
            return null;
        }

        $relation = $record->{$this->relationship}();

        return $relation instanceof BelongsToMany ? $relation : null;
    }

    // ─── Getters ───────────────────────────────────────────────────

    /**
     * @return array<int, string>
     */
    public function getSuggestions(): array
    {
        return $this->evaluate($this->suggestions);
    }

    /**
     * @return array<int, string>
     */
    public function getSplitKeys(): array
    {
        return $this->splitKeys;
    }

    public function isAllowNew(): bool
    {
        return $this->allowNew;
    }

    public function isAllowDuplicates(): bool
    {
        return $this->allowDuplicates;
    }

    public function getStateType(): string
    {
        return 'array';
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.tags';
    }
}
