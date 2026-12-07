<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use NyonCode\WireCore\Foundation\Concerns\HasRelationship;
use NyonCode\WireCore\Foundation\Concerns\HasSheetOnMobile;
use NyonCode\WireForms\Concerns\HasItemLimits;
use NyonCode\WireForms\Concerns\HasOptionsQuery;
use NyonCode\WireForms\Contracts\LoadsStateFromRecord;
use NyonCode\WireForms\Contracts\ProvidesImplicitValidationRules;
use NyonCode\WireForms\Contracts\ProvidesItemValidationRules;
use NyonCode\WireForms\Contracts\SavesAfterRecordConditionally;
use NyonCode\WireForms\Support\OptionKey;
use NyonCode\WireForms\Validation\Rules\OfferedOption;

/**
 * Free-form tag input with optional suggestions, limits, and relationship support.
 *
 * Bound with `->relationship('tags', 'name')`, the chips are the titles of a
 * many-to-many's related rows: an edit form reads them off the record, and a
 * save syncs the relation to them — creating a row for a tag that has none,
 * unless {@see allowNew()} is off and the list is closed. Only rows the
 * options scope returns ({@see modifyOptionsQueryUsing()}) are ever attached.
 *
 * What the browser sends back is held to the configuration on the server:
 * each tag a string of at most {@see MAX_TAG_LENGTH} characters, no repeats
 * unless {@see allowDuplicates()}, the {@see minItems()} / {@see maxItems()}
 * count, and — with {@see allowNew()} off — only a suggestion or a scoped row.
 */
class Tags extends Field implements LoadsStateFromRecord, ProvidesImplicitValidationRules, ProvidesItemValidationRules, SavesAfterRecordConditionally
{
    use HasItemLimits;
    use HasOptionsQuery;
    use HasRelationship;
    use HasSheetOnMobile;

    /** The longest tag accepted — a `string(255)` column holds it. */
    public const MAX_TAG_LENGTH = 255;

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

        // Existing rows only from inside the scope: a tag another tenant owns
        // is not this field's to attach, whatever its title.
        $ids = $this->scopedOptionsQuery($related)->whereIn($related->qualifyColumn($titleAttribute), $titles)
            ->pluck($related->getQualifiedKeyName(), $related->qualifyColumn($titleAttribute))
            ->all();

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

    // ─── Validation ────────────────────────────────────────────────

    /**
     * The list itself: an array, within the item limits.
     *
     * @return array<int, mixed>
     */
    public function implicitValidationRules(): array
    {
        $rules = ['array', ...array_slice($this->itemCountRules(), 1)];

        return $this->isRequired() ? $rules : ['nullable', ...$rules];
    }

    /**
     * Each tag: a string of sane length, distinct unless duplicates are
     * allowed, and — on a closed list — one the field offers.
     *
     * @return array<int, mixed>
     */
    public function itemValidationRules(): array
    {
        $rules = ['string', 'max:'.self::MAX_TAG_LENGTH];

        if (! $this->allowDuplicates) {
            $rules[] = 'distinct';
        }

        if (! $this->allowNew) {
            $rules[] = new OfferedOption(fn (mixed $tag): bool => is_string($tag) && $this->offersTag($tag));
        }

        return $rules;
    }

    /**
     * Whether a closed list offers `$tag`: a scoped related row titled so, in
     * relationship mode, or one of the suggestions.
     */
    public function offersTag(string $tag): bool
    {
        $relation = $this->record === null ? null : $this->tagRelation($this->record);

        if ($relation !== null) {
            $related = $relation->getRelated();

            return $this->scopedOptionsQuery($related)
                ->where($related->qualifyColumn((string) $this->titleAttribute), trim($tag))
                ->exists();
        }

        return isset(OptionKey::set($this->getSuggestions())[$tag]);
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
