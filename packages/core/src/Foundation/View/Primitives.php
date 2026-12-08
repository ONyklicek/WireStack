<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\View;

use NyonCode\WireCore\Foundation\Icons\IconManager;
use NyonCode\WireCore\Foundation\Icons\IconSprite;
use NyonCode\WireCore\Foundation\Icons\ResolvedIcon;

/**
 * Canonical owner of atomic, record-invariant UI primitive markup.
 *
 * A loading spinner or a success check is byte-identical on every table row, so
 * `@include`ing its Blade partial per row is pure N×View waste (see
 * architecture/plans/render-engine-htmlable-first.md §3). This resolves each
 * primitive once per distinct parameter set and memoises the string, so a caller in
 * a row loop pays one render for the whole table instead of one per row.
 *
 * The spinner's Blade partial stays the single source of markup (and the vendor
 * override point) — it is rendered at most once per (class, wireTarget); the success
 * check delegates to {@see IconManager}, which memoises its own SVG output. This is a
 * container singleton (mirroring `IconManager`) so the memo spans the whole request.
 */
final class Primitives
{
    /** @var array<string, string> */
    private array $cache = [];

    /** @var array<string, ResolvedIcon> */
    private array $spinnerIcons = [];

    /** @var array<string, string> */
    private array $spritedSpinners = [];

    public function __construct(private readonly IconManager $icons) {}

    /**
     * The canonical loading spinner as a ready-to-echo string.
     *
     * Pass a `$wireTarget` only when the spinner itself must carry
     * `wire:loading wire:target="…"`; omit it when an ancestor already gates
     * visibility (a wrapping `wire:loading` element or an Alpine `x-show`), which is
     * the common case in table cells and keeps the string record-invariant.
     */
    public function spinner(string $class = 'h-4 w-4 text-primary-500', ?string $wireTarget = null): string
    {
        $key = 'spinner'."\0".$class."\0".((string) $wireTarget);

        $svg = $this->cache[$key] ??= view('wire-core::partials.spinner', [
            'class' => $class,
            'wireTarget' => $wireTarget,
        ])->render();

        // Inside a sprite scope it is drawn the way an icon is, a `<use>` of a
        // symbol the scope carries once ({@see IconSprite}): an editable cell
        // holds one, so a page of them repeated the same 400 bytes per cell.
        // Built from the rendered view, so a published spinner is the one sprited.
        $icon = $this->spinnerIcons[$key] ??= ResolvedIcon::fromSvg($svg);
        $body = $this->icons->body($icon);

        if ($body === $icon->body) {
            return $svg;
        }

        return $this->spritedSpinners[$key."\0".$body] ??= preg_replace_callback(
            '~^(\s*<svg\b[^>]*>).*(</svg>\s*)$~s',
            static fn (array $m): string => $m[1].$body.$m[2],
            $svg,
        ) ?? $svg;
    }

    /**
     * A success check icon as a ready-to-echo string. Delegates to the canonical
     * icon owner, so it is themeable and its SVG is memoised there. Drawn in the
     * `success` role unless the caller names its own colour classes.
     */
    public function successCheck(string $class = 'h-4 w-4', ?string $color = null): string
    {
        return $this->icons->render('check-circle', $class, $color ?? Palette::getTextColorClasses('success'));
    }
}
