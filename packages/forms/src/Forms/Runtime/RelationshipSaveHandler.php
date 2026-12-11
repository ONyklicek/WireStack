<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Forms\Runtime;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use NyonCode\WireCore\Foundation\Components\Component;
use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireForms\Components\Repeater;

/**
 * Handles saving relationship data from repeaters (owned-rows cascade and
 * BelongsToMany pivot sync).
 *
 * Called after the parent model is saved to sync children. An owned relation
 * (`HasMany` / `MorphMany`, both `HasOneOrMany`) creates/updates/deletes its rows
 * — a morph relation's `create()` sets the morph type/id automatically; a
 * `BelongsToMany` repeater syncs the pivot (attach/detach/update pivot columns),
 * keyed by the related model's key.
 *
 * A repeater with {@see Repeater::orderColumn()} also writes each row's position
 * into that column (a pivot column, for a `BelongsToMany`) — without it a drag
 * lives only as long as the page, since the rows come back in the database's
 * order.
 *
 * @internal
 */
final class RelationshipSaveHandler
{
    /**
     * Save all relationship fields for the given record.
     *
     * `$baselines` is what each repeater was filled with
     * ({@see RelationshipBaseline}); a repeater missing from it falls back to
     * "the submitted rows are the whole relation". `$lockRows` also refuses a
     * row someone else edited since — the form's own optimistic lock, carried
     * down to its rows.
     *
     * Returns, per repeater writing an owned relation, the key of every row it
     * wrote, by the row's index in the submitted list — so the form can hold
     * the key of a row it just created.
     *
     * @param  array<int, Component|LayoutComponent>  $schema
     * @param  array<string, mixed>  $data
     * @param  array<string, array<int|string, string|null>>|null  $baselines
     * @return array<string, array{keyName: string, keys: array<int|string, mixed>}>
     *
     * @throws StaleModelException
     */
    public function save(Model $record, array $schema, array $data, ?array $baselines = null, bool $lockRows = false): array
    {
        $written = [];

        foreach ($this->relationshipRepeaters($schema) as $repeater) {
            $baseline = $baselines[$repeater->getName()] ?? null;
            $keys = $this->saveRepeater($record, $repeater, $data, is_array($baseline) ? $baseline : null, $lockRows);

            if ($keys !== null) {
                $written[$repeater->getName()] = $keys;
            }
        }

        return $written;
    }

    /**
     * Every repeater in the schema bound to a relationship, through layouts.
     *
     * @param  array<int, mixed>  $schema
     * @return array<int, Repeater>
     */
    public function relationshipRepeaters(array $schema): array
    {
        $repeaters = [];

        foreach ($schema as $component) {
            if ($component instanceof Repeater && $component->getRelationship() !== null) {
                $repeaters[] = $component;
            } elseif ($component instanceof LayoutComponent) {
                $repeaters = array_merge($repeaters, $this->relationshipRepeaters($component->getSchema()));
            }
        }

        return $repeaters;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int|string, string|null>|null  $baseline
     * @return array{keyName: string, keys: array<int|string, mixed>}|null
     */
    private function saveRepeater(Model $record, Repeater $repeater, array $data, ?array $baseline, bool $lockRows): ?array
    {
        $relation = RelationshipBaseline::relation($record, $repeater);
        $relationName = (string) $repeater->getRelationship();

        $items = $data[$repeater->getName()] ?? [];
        if ($relation === null || ! is_array($items)) {
            return null;
        }

        $mutator = $repeater->getMutateRelationshipDataBeforeSaveUsing();
        $orderColumn = $repeater->getOrderColumn();

        if ($relation instanceof BelongsToMany) {
            $this->syncBelongsToMany($relation, $items, $mutator, $orderColumn, $baseline);

            return null;
        }

        // HasMany and MorphMany (both HasOneOrMany) share the same create/update/
        // delete cascade — a morph create() sets the *_type/*_id on its own.
        $primaryKey = $relation->getRelated()->getKeyName();

        // Every row the relation holds now, read once and locked for the rest
        // of the save's transaction: what is checked below is what is written.
        $existing = $relation->lockForUpdate()->get()->keyBy($primaryKey);

        // Pass 1: shape each row and decide what happens to it — before any of
        // them is written, so a refused row leaves nothing half-done.
        $rows = [];
        $position = 0;

        foreach ($items as $index => $itemData) {
            if ($mutator) {
                $itemData = $mutator($itemData);
            }

            // After the mutator, so a mutator that reorders or renames fields
            // cannot overwrite the position — and before the key is read, so the
            // column travels with both the create and the update branch.
            // Counted here rather than taken from the array key: a repeater whose
            // rows were removed and re-added can hand us a non-list, and the
            // stored order has to be 0..n-1 whatever the keys say.
            if ($orderColumn !== null && is_array($itemData)) {
                $itemData[$orderColumn] = $position;
            }

            $position++;

            $id = RelationshipBaseline::rowKey($itemData[$primaryKey] ?? null);

            // Validation refuses such a row; a save that was not validated does
            // not guess whether it is new.
            if ($id === false) {
                throw StaleModelException::rowGone($record, $relationName, $primaryKey, get_debug_type($itemData[$primaryKey]));
            }

            // Never mass-assign the primary key from client state (it is used only
            // to match existing rows, not to write into create/update payloads).
            unset($itemData[$primaryKey]);

            $row = null;

            if ($id !== null) {
                // A key the relation does not hold is not a new row. Either the
                // row was deleted after the form was opened — writing it back
                // would undo somebody's delete — or the key was never one of
                // this record's rows. Creating one would do either silently.
                $row = $existing->get($id) ?? throw StaleModelException::rowGone($record, $relationName, $primaryKey, $id);

                $this->guardRow($record, $relationName, $row, $baseline, $lockRows);
            }

            $rows[$index] = [$row, $itemData];
        }

        $kept = array_map(fn (array $row): mixed => $row[0]?->getKey(), $rows);

        // Removed is what the form was filled with and no longer lists. A row
        // the form never showed — added by someone else since — is not this
        // user's to remove. Without a baseline, the submitted list is all there
        // is to go by.
        $candidates = $baseline === null ? $existing->keys()->all() : array_keys($baseline);
        $removed = $existing->only(array_diff($candidates, array_filter($kept, fn (mixed $key): bool => $key !== null)));

        foreach ($removed as $row) {
            $this->guardRow($record, $relationName, $row, $baseline, $lockRows);
        }

        // Pass 2: write.
        $keys = [];

        foreach ($rows as $index => [$row, $itemData]) {
            if ($row instanceof Model) {
                // fill+save rather than a query-builder `->update()`, so casts,
                // mutators and model events fire — a plain 'array'/'json' cast
                // survives the builder by accident (the grammar json_encodes an
                // array binding on its own), which is why that half reads as
                // safe; a cast whose set() transforms the value — 'encrypted', an
                // enum, any CastsAttributes — and every model event do not. This
                // mirrors the create branch (casts via the model) and the delete
                // branch (models, so events fire and SoftDeletes is respected).
                $row->fill($itemData)->save();
            } else {
                $row = $relation->create($itemData);
            }

            $keys[$index] = $row->getKey();
        }

        // Delete removed items individually to fire model events and respect SoftDeletes
        $removed->each->delete();

        return ['keyName' => $primaryKey, 'keys' => $keys];
    }

    /**
     * Refuse a row someone else edited since the form was filled — only for a
     * form that locks, and only for a row whose stamp was taken.
     *
     * @param  array<int|string, string|null>|null  $baseline
     *
     * @throws StaleModelException
     */
    private function guardRow(Model $record, string $relationName, Model $row, ?array $baseline, bool $lockRows): void
    {
        $stamp = $lockRows ? ($baseline[$row->getKey()] ?? null) : null;

        if ($stamp !== null && app(RecordVersion::class)->conflicts($row, $stamp)) {
            throw StaleModelException::rowChanged($record, $relationName, $row);
        }
    }

    /**
     * Sync a BelongsToMany from repeater rows. Each row carries the related
     * model's key (under its key name) plus any pivot columns; the whole set is
     * `sync()`ed so unlisted rows detach, listed ones attach, and pivot columns
     * update — in one statement.
     *
     * With a baseline, only what the form was filled with and no longer lists
     * is detached: a link someone else made since is not this user's to undo.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @param  array<int, mixed>  $items
     * @param  array<int|string, string|null>|null  $baseline
     */
    private function syncBelongsToMany(BelongsToMany $relation, array $items, ?\Closure $mutator, ?string $orderColumn, ?array $baseline): void
    {
        $relatedKeyName = $relation->getRelated()->getKeyName();

        /** @var array<int|string, array<string, mixed>> $sync */
        $sync = [];
        $position = 0;

        foreach ($items as $itemData) {
            if (! is_array($itemData)) {
                continue;
            }

            if ($mutator) {
                $itemData = $mutator($itemData);
            }

            $relatedId = $itemData[$relatedKeyName] ?? null;

            if ($relatedId === null || $relatedId === '') {
                continue;
            }

            // A pivot column here, not a column on the related model: everything
            // but the related key is pivot data, and the order of a many-to-many
            // belongs to the link, not to the thing linked.
            //
            // Numbered after the skip above, not before it: a half-filled row
            // that names no related model is not synced, and letting it consume a
            // position would leave a hole in the stored order.
            if ($orderColumn !== null) {
                $itemData[$orderColumn] = $position;
                $position++;
            }

            // Everything but the related key is pivot data.
            unset($itemData[$relatedKeyName]);

            $sync[$relatedId] = $itemData;
        }

        if ($baseline === null) {
            $relation->sync($sync);

            return;
        }

        $relation->sync($sync, detaching: false);

        $removed = array_diff(array_map(strval(...), array_keys($baseline)), array_map(strval(...), array_keys($sync)));

        if ($removed !== []) {
            $relation->detach(array_values($removed));
        }
    }
}
