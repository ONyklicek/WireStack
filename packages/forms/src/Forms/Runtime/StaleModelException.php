<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Forms\Runtime;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Contracts\WireException;
use RuntimeException;

/**
 * Thrown when an optimistic-lock check detects that the record was modified by
 * someone else between the time the form was filled and the time it was saved.
 *
 * The save is aborted so the stale write never overwrites the newer data.
 *
 * A relationship repeater's rows are checked the same way. Then `$model` is
 * still the form's record, `$relation` names the repeater's relation, and
 * `$lockColumn` is the column of the row that told: its key, for a row that is
 * gone, or its version column, for one edited since.
 *
 * NOTE: this class predates the `Exceptions/` convention and stays here rather
 * than moving to `NyonCode\WireForms\Exceptions\`. The docs publish this exact
 * FQCN and tell applications to catch it, so relocating it would break real
 * code for tidiness alone. It moves in 2.0; see ADR 0022.
 */
final class StaleModelException extends RuntimeException implements WireException
{
    public function __construct(
        public readonly Model $model,
        public readonly string $lockColumn,
        public readonly ?string $relation = null,
        ?string $message = null,
    ) {
        parent::__construct($message ?? sprintf(
            'Optimistic lock failed: %s#%s was modified concurrently (column "%s").',
            $model::class,
            (string) $model->getKey(),
            $lockColumn,
        ));
    }

    /**
     * A submitted row names a key the relation no longer has: someone else
     * deleted the row — or the key was never one of this record's.
     */
    public static function rowGone(Model $record, string $relation, string $keyName, int|string $key): self
    {
        return new self($record, $keyName, $relation, sprintf(
            'Optimistic lock failed: %s#%s has no "%s" row with %s "%s" any more.',
            $record::class,
            (string) $record->getKey(),
            $relation,
            $keyName,
            (string) $key,
        ));
    }

    /** A row the form was filled with was edited by someone else since. */
    public static function rowChanged(Model $record, string $relation, Model $row): self
    {
        $column = $row->getUpdatedAtColumn() ?? $row->getKeyName();

        return new self($record, $column, $relation, sprintf(
            'Optimistic lock failed: %s#%s "%s" row %s was modified concurrently (column "%s").',
            $record::class,
            (string) $record->getKey(),
            $relation,
            (string) $row->getKey(),
            $column,
        ));
    }
}
