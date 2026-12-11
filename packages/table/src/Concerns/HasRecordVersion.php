<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Support\CellVersion;

/**
 * Optimistic-lock version token for an editable cell, as the client should hold it.
 *
 * Delegates to {@see RecordVersion}, the canonical owner of the convention — the
 * same object the server compares against in CellEditPipeline::commit(). It has
 * to be the same one: this trait used to read the literal `updated_at` attribute,
 * so a model naming its timestamp something else (`const UPDATED_AT`) rendered
 * the '0' sentinel, `conflicts()` reads '0' as "the client never had a version",
 * and every inline edit on such a model went through unguarded. The panel side
 * was moved onto RecordVersion when that was found; the table side was not.
 *
 * '0' remains the wire form of "no version" — a model without timestamps has
 * nothing to guard with, and the client must send something.
 */
trait HasRecordVersion
{
    /**
     * Held for the life of the column, which renders every row of the table.
     *
     * `app()` is not free even for a bound singleton — it still walks the
     * container's resolve path — and this sits in the per-cell hot loop, so a
     * 500-row table with three editable columns paid it 1,500 times for one
     * stateless object. Memoised on the instance, the same way the column already
     * memoises its input attributes and its skeleton.
     */
    private ?CellVersion $recordVersionResolver = null;

    /**
     * The token this cell holds: the record's version, and the related row's
     * beside it for a cell that writes one ({@see CellVersion}).
     */
    protected function recordVersion(Model $record): string
    {
        return ($this->recordVersionResolver ??= app(CellVersion::class))
            ->stamp($this instanceof Column ? $this : null, $record);
    }
}
