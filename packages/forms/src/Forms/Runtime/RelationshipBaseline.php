<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Forms\Runtime;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireForms\Components\Repeater;

/**
 * What a relationship repeater was filled with — the rows the user saw.
 *
 * A save has to tell two things apart that look the same in the submitted
 * list: a row this user removed, and a row someone else added after the form
 * was opened. Neither is in the list. Only the rows the form was filled with
 * can be removed by this user, so those are remembered — per repeater, each
 * row's key, and, for a form that locks, the row's {@see RecordVersion} stamp
 * as it was then.
 *
 * Kept in the form's own state under {@see STATE_KEY}, beside the lock column's
 * baseline, because that is what survives from the request that filled the form
 * to the one that saves it. No rule names it, so validation never hands it to
 * the save as data.
 *
 * @internal
 */
final class RelationshipBaseline
{
    /** The state key the baseline travels under. */
    public const STATE_KEY = '_relationshipBaseline';

    public function __construct(
        private readonly RecordVersion $versions,
    ) {}

    /**
     * The baseline of every relationship repeater, read off the state it was
     * filled with.
     *
     * A row's stamp is read only when `$withVersions` is set — the form locks —
     * and costs one query per repeater; otherwise each row maps to null.
     *
     * @param  array<int, Repeater>  $repeaters
     * @param  array<string, mixed>  $state
     * @return array<string, array<int|string, string|null>>
     */
    public function capture(Model $record, array $repeaters, array $state, bool $withVersions): array
    {
        $baseline = [];

        foreach ($repeaters as $repeater) {
            $relation = self::relation($record, $repeater);

            if ($relation === null) {
                continue;
            }

            $keyName = $relation->getRelated()->getKeyName();
            $items = $state[$repeater->getName()] ?? [];
            $keys = [];

            foreach (is_array($items) ? $items : [] as $item) {
                $key = is_array($item) ? ($item[$keyName] ?? null) : null;

                if (is_int($key) || (is_string($key) && $key !== '')) {
                    $keys[$key] = null;
                }
            }

            if ($withVersions && $keys !== [] && $relation instanceof HasOneOrMany) {
                foreach ($relation->getQuery()->whereKey(array_keys($keys))->get() as $row) {
                    $keys[$row->getKey()] = $this->versions->stamp($row);
                }
            }

            $baseline[$repeater->getName()] = $keys;
        }

        return $baseline;
    }

    /**
     * The baseline carried in `$state`, or null when the form was never filled
     * from its record — then nothing tells a removed row from a foreign one.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, array<int|string, string|null>>|null
     */
    public static function of(array $state): ?array
    {
        $baseline = $state[self::STATE_KEY] ?? null;

        return is_array($baseline) ? $baseline : null;
    }

    /**
     * What the key a submitted relationship row carries says — the one reading
     * every step of the save shares (validation, the row cleaner, the key put
     * back after validation, the write), so no two of them can disagree on
     * whether a row is new.
     *
     * An int or a non-blank string names an existing row; null or `''` (or no
     * key at all) is a new row; anything else — `false`, an array, a blank
     * string — is no key, and the row is refused.
     *
     * @return int|string|false|null the key, null for a new row, false for no key
     */
    public static function rowKey(mixed $value): int|string|false|null
    {
        return match (true) {
            $value === null, $value === '' => null,
            is_int($value) => $value,
            is_string($value) && trim($value) !== '' => $value,
            default => false,
        };
    }

    /**
     * The relation a repeater writes, when the record has it and it is one the
     * relationship save writes.
     *
     * @return (HasOneOrMany<Model, Model, mixed>|BelongsToMany<Model, Model>)|null
     */
    public static function relation(Model $record, Repeater $repeater): ?Relation
    {
        $name = $repeater->getRelationship();

        if ($name === null || ! method_exists($record, $name)) {
            return null;
        }

        $relation = $record->{$name}();

        return $relation instanceof HasOneOrMany || $relation instanceof BelongsToMany ? $relation : null;
    }
}
