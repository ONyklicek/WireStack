<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Support;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;

/**
 * The page's shape as the markup around the data region draws it: which rows
 * the selection may take, and where the page sits in the whole set.
 *
 * A row action fired from inside the `data-region` island is answered with that
 * island alone. That is right while the action changed a row's contents and
 * wrong once it moved the page: a delete, or a write that takes a row out of the
 * filter or the sort, changes the page's keys and the matching count, and the
 * table wrapper carries both (`data-page-keys`, `data-matching`, and the "select
 * all N matching" strip drawn from them) outside the island. The host reads the
 * shape before the action and after it, and takes the full render when they
 * differ.
 *
 * One value, hashed, because nothing reads it but the comparison.
 */
final class PageShape
{
    /**
     * @param  array<int, string>  $selectableKeys  The page's keys a selection may take, in order.
     * @param  LengthAwarePaginator<int, mixed>|Paginator<int, mixed>|CursorPaginator<int, mixed>|iterable<mixed>  $records  What the page was read as.
     */
    public static function of(array $selectableKeys, mixed $records): string
    {
        $place = match (true) {
            $records instanceof LengthAwarePaginator => [$records->total(), $records->currentPage(), $records->perPage()],
            $records instanceof Paginator => [$records->currentPage(), $records->perPage(), $records->hasMorePages()],
            $records instanceof CursorPaginator => [$records->perPage(), $records->hasMorePages(), (string) $records->nextCursor()?->encode(), (string) $records->previousCursor()?->encode()],
            // Unpaginated: the matching count is the page's own, locked rows included.
            default => [is_countable($records) ? count($records) : null],
        };

        return hash('xxh128', serialize([array_values($selectableKeys), $place]));
    }
}
