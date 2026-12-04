<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Contracts;

/**
 * A surface that refreshes itself on an interval.
 *
 * The one polling vocabulary: `poll()` and `pollOnlyVisible()` to set it up,
 * the getters to read it back. A table and a widget keep their settings in
 * their own way — a table's polling also carries change detection and
 * broadcasting — but the names an author writes are these on both.
 */
interface Polls
{
    /** Refresh on this interval ('750ms', '5s', '1m'); null turns polling off. */
    public function poll(?string $interval = '5s'): static;

    /** Poll only while the surface is visible. */
    public function pollOnlyVisible(bool $onlyVisible = true): static;

    public function isPolling(): bool;

    public function getPollingInterval(): ?string;

    public function isPollingOnlyVisible(): bool;

    /** The `wire:poll` attribute, or null when the surface does not poll. */
    public function getPollingDirective(): ?string;
}
