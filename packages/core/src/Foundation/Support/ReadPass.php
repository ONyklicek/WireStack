<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use Closure;

/**
 * A stretch of a request that only reads: one render of a form, one validation.
 *
 * Inside it nothing a component's closures read can change — the state is not
 * written while a form draws itself or checks itself, the record is the record,
 * the user is the user. So an answer a component works out during the pass is
 * still the answer the next time the same pass asks, and a component may keep
 * it for the rest of the pass instead of working it out again: the option list a
 * select draws and then looks its headings up in, the permission its visibility
 * and its validation both ask about.
 *
 * Outside a pass {@see current()} is null and nothing is kept — every read runs
 * live, exactly as it did before passes existed. A pass ends when its callback
 * returns or throws, so what one request kept never reaches the next (or, under
 * Octane, the next request on the same worker). A pass opened inside another
 * joins it rather than starting over.
 */
final class ReadPass
{
    private static int $opened = 0;

    private static ?int $current = null;

    /**
     * Run `$read` as one pass.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public static function run(Closure $read): mixed
    {
        if (self::$current !== null) {
            return $read();
        }

        self::$current = ++self::$opened;

        try {
            return $read();
        } finally {
            self::$current = null;
        }
    }

    /** The open pass, or null when none is — and nothing may be kept. */
    public static function current(): ?int
    {
        return self::$current;
    }
}
