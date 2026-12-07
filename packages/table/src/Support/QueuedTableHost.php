<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Support;

use ReflectionMethod;

/**
 * Whether a worker can rebuild a table host the way the user saw it.
 *
 * A queued export or import carries the host's class and its table state, and
 * the worker mounts the class with nothing. That is faithful for a host whose
 * table is decided by the class and the state alone. A host whose `mount()`
 * takes anything — a team, a parent record, a relation manager's owner — is
 * scoped by what it was handed, and a blind rebuild reads another scope or
 * none. Such a host is refused when the work is queued.
 *
 * What this cannot see is a scope set some other way — a property the URL fills,
 * a session value read in `table()`. A host that does that must not queue.
 */
final class QueuedTableHost
{
    /** @param  class-string  $host */
    public static function canBeRebuilt(string $host): bool
    {
        return ! method_exists($host, 'mount')
            || (new ReflectionMethod($host, 'mount'))->getNumberOfParameters() === 0;
    }
}
