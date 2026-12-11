<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Support;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Throwable;

/**
 * What an action may not move if its answer is to be the rows it named.
 *
 * Under `Table::rowPartials()` a row action, a row's modal submit and a bulk
 * action answer with the rows they acted on — plus their cards, their groups'
 * subtotals and the totals — instead of the table. That answer is right only
 * while everything else the page draws is what it was before the action ran,
 * and this is the record of "before" the action is checked against:
 *
 *  - **the page's shape** — which rows it holds, in what order, in which
 *    groups, and where it sits in the set (its total, its page). An action that
 *    deletes, creates, re-sorts or re-groups a row moves it, and no set of rows
 *    can describe that;
 *  - **the rest of the view** — every piece of table state the page draws from
 *    outside the rows (filters, search, sort, columns, the summary scope…) and
 *    every public property of the host. An action that resets a filter or sets
 *    a property of its page changes what a full render would draw around the
 *    rows;
 *  - **the keys it named** — the record of a row action, the selected rows of a
 *    bulk action as they stood when it ran (a bulk action may deselect them).
 *
 * Selection, modal and poll state are left out of the view on purpose: the
 * selection is drawn in the browser (and the totals that depend on it are in
 * the answer), the modal is answered by its own island, and the poll stamps
 * are bookkeeping no render shows.
 */
final class ScopedActionAnswer
{
    /** Table state the page draws nothing from outside the rows' own answer. */
    private const VOLATILE_STATE = ['selection', 'modal', 'polling'];

    /**
     * @param  array<int, array-key>  $affected  Keys the action named, on this page.
     */
    private function __construct(
        public readonly string $shape,
        public readonly string $view,
        public readonly string $modal,
        public readonly array $affected,
    ) {}

    /**
     * Take the "before".
     *
     * @param  array<array-key, mixed>  $page  The page's records keyed by primary key, in order.
     * @param  LengthAwarePaginator<int, mixed>|Paginator<int, mixed>|CursorPaginator<int, mixed>|iterable<mixed>  $records  What the page was read as.
     * @param  array<string, mixed>  $state  The table state, whole.
     * @param  array<string, mixed>  $properties  The host's public properties, the table state left out.
     * @param  string  $modal  The modal stack, as one value.
     * @param  array<int, string>  $affected  Keys the action names, wherever they are.
     */
    public static function before(
        array $page,
        mixed $records,
        ?string $groupColumn,
        array $state,
        array $properties,
        string $modal,
        array $affected,
    ): ?self {
        $view = self::view($state, $properties);

        if ($view === null) {
            return null;
        }

        // The page's own keys, as the page holds them: an integer key stays an
        // integer, which is what the row partials match against.
        $onPage = array_values(array_filter(
            array_keys($page),
            fn (int|string $key): bool => in_array((string) $key, $affected, true),
        ));

        return new self(self::shape($page, $records, $groupColumn), $view, $modal, $onPage);
    }

    /**
     * The page's shape: its rows, their order, their groups, its place in the set.
     *
     * @param  array<array-key, mixed>  $page
     */
    public static function shape(array $page, mixed $records, ?string $groupColumn): string
    {
        $groups = $groupColumn === null
            ? []
            : array_map(fn (mixed $record): string => (string) data_get($record, $groupColumn), array_values($page));

        $place = match (true) {
            $records instanceof LengthAwarePaginator => [$records->total(), $records->currentPage(), $records->perPage()],
            $records instanceof Paginator => [$records->currentPage(), $records->perPage(), $records->hasMorePages()],
            $records instanceof CursorPaginator => [$records->perPage(), $records->hasMorePages(), (string) $records->nextCursor()?->encode(), (string) $records->previousCursor()?->encode()],
            default => [],
        };

        return hash('xxh128', serialize([array_map('strval', array_keys($page)), $groups, $place]));
    }

    /**
     * Everything else the page draws, as one value — or null when part of it
     * cannot be compared, which keeps the full render.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $properties
     */
    public static function view(array $state, array $properties): ?string
    {
        foreach (self::VOLATILE_STATE as $key) {
            unset($state[$key]);
        }

        try {
            return hash('xxh128', serialize([$state, $properties]));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Whether the action left the page as it found it — so the rows it named,
     * and what they move, are the whole of the answer.
     */
    public function holds(string $shape, ?string $view): bool
    {
        return $view !== null && $shape === $this->shape && $view === $this->view;
    }
}
