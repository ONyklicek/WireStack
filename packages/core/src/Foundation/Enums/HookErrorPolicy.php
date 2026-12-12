<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Enums;

/**
 * What a listener that throws does to the dispatch it was part of.
 *
 * A property of the **hook**, not of the listener: whether a failure may be
 * stepped over depends on what the dispatch is for, and only the code that
 * dispatches it knows. A hook that saves, scopes or authorizes needs the
 * exception — a tenancy listener that failed and was stepped over leaves a
 * query unscoped. A hook that decorates a page does not — one broken badge
 * should not take the page down with it.
 *
 * Every hook propagates unless something declares otherwise, which is how
 * every hook behaved before this existed. See `PluginManager::isolate()` and
 * `wire-core.hooks.isolate`.
 */
enum HookErrorPolicy: string
{
    /** The exception reaches the code that dispatched the hook. The default. */
    case Propagate = 'propagate';

    /**
     * The exception is reported, that listener's result is dropped, and the
     * dispatch carries on with the payload as it was before the listener ran.
     */
    case Isolate = 'isolate';
}
