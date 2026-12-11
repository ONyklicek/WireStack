<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Plugin;

use Closure;

/**
 * The handle {@see PluginManager::hook()} returns: one listener, removable.
 *
 * A plugin switched off while the process keeps running — an Octane worker, a
 * queue worker — used to have one option for its listeners: guard each of them
 * behind a flag of its own and stay in the list as a no-op until the restart.
 * Keeping the handle is the other option now:
 *
 * ```php
 * $registration = $manager->hook(Hook::FormSaving, $stampAuditColumns);
 *
 * $registration->remove();   // gone from the next dispatch on
 * ```
 *
 * To drop everything a plugin registered without keeping a handle per call,
 * {@see PluginManager::forgetHooksOf()} removes by owner.
 *
 * Removing does not reach into a dispatch already running: the manager walks a
 * copy of the list, so a listener that removes itself — or another — mid-dispatch
 * takes effect from the next dispatch, never halfway through this one.
 */
final class HookRegistration
{
    /**
     * @param  Closure(): bool  $remover  Removes this listener; true if it was still registered.
     *
     * @internal Built by the manager; a caller receives one, it never makes one.
     */
    public function __construct(
        public readonly string $hook,
        public readonly ?string $owner,
        public readonly int $priority,
        public readonly ?string $for,
        private readonly Closure $remover,
    ) {}

    /**
     * Unregister this listener.
     *
     * Idempotent: false when it was already gone — removed earlier, dropped by
     * {@see PluginManager::forgetHooksOf()}, or flushed with the request it was
     * registered during.
     */
    public function remove(): bool
    {
        return ($this->remover)();
    }
}
