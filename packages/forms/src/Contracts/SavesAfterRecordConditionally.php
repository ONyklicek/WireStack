<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Contracts;

/**
 * A field that saves itself against the record only in one of its modes.
 *
 * {@see SavesAfterRecord} is a property of the field type: its name is never a
 * column. Some types are a column in one configuration and a relation in
 * another — a `Tags` field writes its own JSON column, or, bound with
 * `->relationship()`, syncs a many-to-many. Such a field implements this and
 * says which it is; while it answers false it is an ordinary column field and
 * {@see saveAfterRecord()} is never called.
 */
interface SavesAfterRecordConditionally extends SavesAfterRecord
{
    /** Whether this field, as configured, saves itself after the record. */
    public function savesAfterRecord(): bool;
}
