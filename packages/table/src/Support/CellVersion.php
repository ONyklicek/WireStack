<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Support;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Services\CellValueWriter;

/**
 * The optimistic-lock version an editable cell holds — the row's
 * {@see RecordVersion} stamp, and the related row's beside it when the cell
 * writes one.
 *
 * A relation column (`customer.name` on an orders table) writes the customer,
 * not the order, so the order's version alone cannot tell that the customer was
 * renamed elsewhere in the meantime. The cell therefore carries both:
 * `{order}~{relation}={customer}`. The client treats the token as opaque, and it
 * travels to the row's other cells as any version does — so the record's half
 * stays the part every cell of the row compares, and the related half is only
 * read by a cell writing that same relation. A cell holding no related half (one
 * that adopted a sibling's plain version) has nothing to compare its row with
 * and is let through, as a cell without a version always was.
 */
final class CellVersion
{
    private const RELATED = '~';

    private const NAMED = '=';

    public function __construct(
        private readonly RecordVersion $versions,
        private readonly CellValueWriter $writer,
    ) {}

    /**
     * The token a cell of `$column` renders, and a commit of it answers with —
     * the record's alone without a column.
     */
    public function stamp(?Column $column, Model $record): string
    {
        $stamp = $this->versions->stamp($record) ?? '0';

        if ($column === null) {
            return $stamp;
        }

        $related = $this->writer->relatedRow($column, $record);
        $relatedStamp = $related !== null ? $this->versions->stamp($related) : null;

        return $relatedStamp === null
            ? $stamp
            : $stamp.self::RELATED.$column->getRelation().self::NAMED.$relatedStamp;
    }

    /**
     * The record's half of a token a client sent, and the related row's half
     * when it names the relation `$column` writes.
     *
     * @return array{0: string|null, 1: string|null}
     */
    public function split(Column $column, ?string $token): array
    {
        if ($token === null || ! str_contains($token, self::RELATED)) {
            return [$token, null];
        }

        [$record, $related] = explode(self::RELATED, $token, 2);
        [$relation, $stamp] = array_pad(explode(self::NAMED, $related, 2), 2, null);

        return [$record, $relation === $column->getRelation() ? $stamp : null];
    }
}
