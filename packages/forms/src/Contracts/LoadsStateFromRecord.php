<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * A field whose state the record's attributes do not carry.
 *
 * A form is filled from data its caller passes — usually the record's
 * attributes — and a field that saves itself against a relation is not among
 * them. When the caller passes nothing for such a field and the form edits an
 * existing record, the form asks the field to read its state off the record
 * instead; it is the write path's counterpart in {@see SavesAfterRecord}.
 */
interface LoadsStateFromRecord
{
    /**
     * The field's state for this record, or null for nothing to load (the
     * field then starts from its default like any other).
     */
    public function loadStateFromRecord(Model $record): mixed;
}
