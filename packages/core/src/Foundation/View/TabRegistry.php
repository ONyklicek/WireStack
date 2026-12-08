<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\View;

/**
 * The tabs one <x-wire::tabs> holds, collected while its panels render.
 *
 * Blade renders a component's slot before the component's own view, so by the
 * time the tab bar is drawn every <x-wire::tab> inside has said what it is
 * called and been given its index. That is what lets the server draw the bar
 * and show the active panel: before, the bar was an `x-for` over labels the
 * panels registered from `x-init`, and every panel was `x-cloak`ed, so nothing
 * of the section was on screen until Alpine had started — on a page with a
 * large table, seconds after the HTML arrived.
 *
 * A panel reaches it through `@aware`, never through shared state, so nested
 * tab sets and concurrent requests cannot see each other's tabs.
 */
final class TabRegistry
{
    /** @var list<string> */
    private array $labels = [];

    public function __construct(public readonly int $active = 0) {}

    /** Record a panel and answer its index, in document order. */
    public function add(string $label): int
    {
        $this->labels[] = $label;

        return count($this->labels) - 1;
    }

    /** @return list<string> */
    public function labels(): array
    {
        return $this->labels;
    }

    public function isActive(int $index): bool
    {
        return $index === $this->active;
    }
}
