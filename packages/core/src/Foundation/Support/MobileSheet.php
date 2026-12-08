<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use NyonCode\WireCore\Foundation\Concerns\HasNativeControl;
use NyonCode\WireCore\Foundation\Enums\Breakpoint;

/**
 * Canonical Tailwind class vocabulary for the mobile bottom-sheet presentation,
 * parameterised by a breakpoint (sm / md / lg). Below the breakpoint a floating
 * panel becomes a sheet; from the breakpoint up it stays a floating panel.
 *
 * Every method takes an optional breakpoint override; when omitted it falls back
 * to the global `wire-core.mobile.breakpoint` config. Every returned string is a
 * literal per breakpoint (match arms) so Tailwind's scanner can see them —
 * interpolating `max-{$bp}:` would never generate the CSS.
 */
final class MobileSheet
{
    /** @var list<string> */
    public const BREAKPOINTS = ['sm', 'md', 'lg'];

    /**
     * The dimming layer behind a sheet. Pair it with the breakpoint utility that
     * shows it only where the panel is a sheet ({@see backdropHide()} or
     * {@see showBelow()}).
     *
     * `z-50`, the modal's own layer, and never lower: a sheet's backdrop and
     * panel are teleported to `<body>`, so inside a modal they are siblings of
     * it rather than its children. At `z-40` the backdrop slid under the modal
     * while the panel (`z-50`, later in the document) rose above it — the modal
     * stayed undimmed and took the taps, and in dark mode the sheet's
     * `gray-800` ran straight into the modal's.
     *
     * `z-50` is the floor, not the whole answer: a stacked modal is drawn at
     * `ModalStack::zIndexForDepth()` (60 and up), so a teleported backdrop and
     * sheet panel carry `x-sheet-layer`, which lifts them just above the modal
     * they were opened from.
     *
     * The tint and the blur are the modal's own: a sheet over a modal reads as
     * one more level of the same stack, not as a second design.
     */
    public const BACKDROP = 'fixed inset-0 z-50 bg-gray-500/75 dark:bg-gray-900/80 backdrop-blur-sm';

    /**
     * The surface of a sheet that is a sheet everywhere it shows (the touch
     * wheel, the touch select list) — the same chrome a modal's bottom sheet
     * wears: rounded top, no border, a shadow to lift it off the backdrop.
     * Position and height stay the caller's.
     *
     * No border: a 1px edge in the default border colour drew a near-black frame
     * round the sheet in dark mode and a grey box in light, which no modal has.
     */
    public const SURFACE = 'rounded-t-2xl rounded-b-none border-0 bg-white shadow-2xl dark:bg-gray-800';

    /**
     * Resolve a breakpoint token: an explicit override wins, else the global
     * config default; anything outside the sheet-supported subset (sm/md/lg)
     * falls back to `sm`. Accepts the canonical {@see Breakpoint} enum too — its
     * value is used, so a non-sheet breakpoint (xl/2xl) resolves to `sm` just like
     * the equivalent string.
     */
    public static function breakpoint(string|Breakpoint|null $override = null): string
    {
        if ($override instanceof Breakpoint) {
            $override = $override->value;
        }

        $bp = $override ?? config('wire-core.mobile.breakpoint', 'sm');

        return in_array($bp, self::BREAKPOINTS, true) ? (string) $bp : 'sm';
    }

    /**
     * Max-width (px) used by the JS side (Floating UI skip + swipe + focus trap)
     * to match the CSS breakpoint. Just under the next breakpoint's min-width.
     */
    public static function px(?string $breakpoint = null): float
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 767.98,
            'lg' => 1023.98,
            default => 639.98,
        };
    }

    /**
     * Sheet panel overrides (position, size, rounding, safe-area padding).
     */
    public static function panel(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:top-auto max-md:w-auto max-md:max-h-[var(--wire-sheet-h,85dvh)] max-md:overflow-y-auto max-md:rounded-b-none max-md:rounded-t-2xl max-md:border-0 max-md:pb-[max(1rem,env(safe-area-inset-bottom))]',
            'lg' => 'max-lg:fixed max-lg:inset-x-0 max-lg:bottom-0 max-lg:top-auto max-lg:w-auto max-lg:max-h-[var(--wire-sheet-h,85dvh)] max-lg:overflow-y-auto max-lg:rounded-b-none max-lg:rounded-t-2xl max-lg:border-0 max-lg:pb-[max(1rem,env(safe-area-inset-bottom))]',
            default => 'max-sm:fixed max-sm:inset-x-0 max-sm:bottom-0 max-sm:top-auto max-sm:w-auto max-sm:max-h-[var(--wire-sheet-h,85dvh)] max-sm:overflow-y-auto max-sm:rounded-b-none max-sm:rounded-t-2xl max-sm:border-0 max-sm:pb-[max(1rem,env(safe-area-inset-bottom))]',
        };
    }

    /**
     * Same as {@see panel()} but the safe-area padding keeps a 1rem base — for
     * panels that already carry their own inner padding (the date picker's p-4).
     */
    public static function panelPadded(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:top-auto max-md:w-auto max-md:max-h-[var(--wire-sheet-h,85dvh)] max-md:overflow-y-auto max-md:rounded-b-none max-md:rounded-t-2xl max-md:border-0 max-md:pb-[calc(1rem_+_max(0.5rem,env(safe-area-inset-bottom)))]',
            'lg' => 'max-lg:fixed max-lg:inset-x-0 max-lg:bottom-0 max-lg:top-auto max-lg:w-auto max-lg:max-h-[var(--wire-sheet-h,85dvh)] max-lg:overflow-y-auto max-lg:rounded-b-none max-lg:rounded-t-2xl max-lg:border-0 max-lg:pb-[calc(1rem_+_max(0.5rem,env(safe-area-inset-bottom)))]',
            default => 'max-sm:fixed max-sm:inset-x-0 max-sm:bottom-0 max-sm:top-auto max-sm:w-auto max-sm:max-h-[var(--wire-sheet-h,85dvh)] max-sm:overflow-y-auto max-sm:rounded-b-none max-sm:rounded-t-2xl max-sm:border-0 max-sm:pb-[calc(1rem_+_max(0.5rem,env(safe-area-inset-bottom)))]',
        };
    }

    /**
     * Enter-start / leave-end transform for the slide-up (added to the base
     * desktop scale transition). With "reduce motion" set the sheet does not
     * travel up the screen; it fades in where it rests.
     */
    public static function motion(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'max-md:scale-100 max-md:translate-y-full motion-reduce:translate-y-0',
            'lg' => 'max-lg:scale-100 max-lg:translate-y-full motion-reduce:translate-y-0',
            default => 'max-sm:scale-100 max-sm:translate-y-full motion-reduce:translate-y-0',
        };
    }

    /**
     * Show-below-breakpoint utility for the grabber handle.
     */
    public static function grabberShow(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'hidden max-md:flex',
            'lg' => 'hidden max-lg:flex',
            default => 'hidden max-sm:flex',
        };
    }

    /**
     * A scrolling region *inside* a sheet: full width, and a cap sized for a
     * phone rather than for a dropdown.
     *
     * An inner list that keeps its desktop cap strands a short, narrow column
     * inside a full-width sheet. The fix is a **bigger** cap, not `max-h-none`:
     * removing it entirely hands scrolling to the panel (which carries its own
     * `max-h-[85vh]` + `overflow-y-auto`, see {@see panel()}), and any component
     * that scrolls its list programmatically — setting `scrollTop` to reveal the
     * current value on open — silently stops working, because the element it
     * scrolls is no longer the one that scrolls.
     *
     * 60vh leaves room for the grabber, the panel padding and a footer inside the
     * sheet's own 85vh.
     *
     * Pair with the panel utilities on the panel itself; this goes on the
     * scrollable child.
     */
    public static function scrollArea(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'max-md:w-full max-md:max-h-[calc(var(--wire-sheet-h,85dvh)_-_6rem)]',
            'lg' => 'max-lg:w-full max-lg:max-h-[calc(var(--wire-sheet-h,85dvh)_-_6rem)]',
            default => 'max-sm:w-full max-sm:max-h-[calc(var(--wire-sheet-h,85dvh)_-_6rem)]',
        };
    }

    /**
     * A search field inside a sheet, pinned under the grabber (which is itself
     * pinned at the top) while the list below it scrolls.
     */
    public static function stickySearch(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'max-md:sticky max-md:top-5 max-md:z-10 max-md:bg-inherit',
            'lg' => 'max-lg:sticky max-lg:top-5 max-lg:z-10 max-lg:bg-inherit',
            default => 'max-sm:sticky max-sm:top-5 max-sm:z-10 max-sm:bg-inherit',
        };
    }

    /**
     * A list inside a sheet, inset from the screen edges with rounded rows — a
     * full-bleed highlight runs into a phone's rounded corners at the bottom.
     */
    public static function listInset(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'max-md:px-2 max-md:[&>li]:rounded-lg max-md:[&>li>*]:rounded-lg',
            'lg' => 'max-lg:px-2 max-lg:[&>li]:rounded-lg max-lg:[&>li>*]:rounded-lg',
            default => 'max-sm:px-2 max-sm:[&>li]:rounded-lg max-sm:[&>li>*]:rounded-lg',
        };
    }

    /**
     * Shown below the breakpoint only — the wrapper of a browser-native control
     * that stands in for a custom one on a phone (`->nativeOnMobile()`).
     *
     * Goes on a wrapper, never on the control: `hidden` next to the control's
     * own `block` is two display utilities, and which wins is the stylesheet's
     * order rather than the markup's.
     */
    public static function showBelow(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'hidden max-md:block',
            'lg' => 'hidden max-lg:block',
            default => 'hidden max-sm:block',
        };
    }

    /**
     * Hidden below the breakpoint — the wrapper of the custom control a native
     * one replaces there. The counterpart of {@see showBelow()}.
     */
    public static function hideBelow(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'max-md:hidden',
            'lg' => 'max-lg:hidden',
            default => 'max-sm:hidden',
        };
    }

    /**
     * Where a `<label for>` points, keyed by id, each with the classes that
     * show it. With no phone control of its own (`$mobileId` null) that is the
     * one label, always shown; otherwise the label is drawn twice and each copy
     * shows on the screen its control does — a label aimed at a display:none
     * control does nothing when tapped. `$mobileId` comes from
     * {@see HasNativeControl::mobileControlIdFor()}.
     *
     * `$display` is the label's own display utility (`block`). It goes on the
     * desktop copy and the always-shown one only: the phone copy carries its
     * display in {@see showBelow()}, and two display utilities on one element
     * resolve by stylesheet order.
     *
     * @return array<string, string|null>
     */
    public static function labelTargets(string $id, ?string $mobileId, ?string $breakpoint = null, ?string $display = null): array
    {
        if ($mobileId === null) {
            return [$id => $display];
        }

        return [
            $id => trim(($display ?? '').' '.self::hideBelow($breakpoint)),
            $mobileId => self::showBelow($breakpoint),
        ];
    }

    /**
     * A trigger sized for a thumb below the breakpoint: a 44px target and 16px
     * text (iOS Safari zooms into anything smaller). For the trigger of a
     * control that opens a touch sheet (`->touchOnMobile()`).
     */
    public static function touchTrigger(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'max-md:min-h-11 max-md:text-base',
            'lg' => 'max-lg:min-h-11 max-lg:text-base',
            default => 'max-sm:min-h-11 max-sm:text-base',
        };
    }

    /**
     * Hide-from-breakpoint utility for the dimming backdrop (mobile-only).
     */
    public static function backdropHide(?string $breakpoint = null): string
    {
        return match (self::breakpoint($breakpoint)) {
            'md' => 'md:hidden',
            'lg' => 'lg:hidden',
            default => 'sm:hidden',
        };
    }
}
