<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Enums;

/**
 * The widths a record preview can be looked at in — the switcher above
 * `<x-wire::record-preview>`.
 *
 * Owned here rather than by the preview, so the name a page passes
 * (`devices: ['desktop', 'mobile']`), the width the frame is drawn at, the
 * label and the icon on its button are one table and not three.
 *
 * Desktop is the container's full width, not a fixed number: a preview inside a
 * slide-over is narrower than any desktop, and a frame wider than its box would
 * only scroll sideways. Tablet and mobile are the common portrait widths, capped
 * at the container so a narrow slide-over never overflows.
 */
enum PreviewDevice: string
{
    case Desktop = 'desktop';
    case Tablet = 'tablet';
    case Mobile = 'mobile';

    /**
     * Resolve a name (or enum) to a device, or null for a name that is none.
     */
    public static function tryResolve(string|self $device): ?self
    {
        return $device instanceof self ? $device : self::tryFrom($device);
    }

    /** The frame's CSS width at this device: the full box on a desktop. */
    public function width(): string
    {
        return match ($this) {
            self::Desktop => '100%',
            self::Tablet => '768px',
            self::Mobile => '375px',
        };
    }

    public function label(): string
    {
        return (string) __('wire-core::messages.preview_device_'.$this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Desktop => 'outline:computer-desktop',
            self::Tablet => 'outline:device-tablet',
            self::Mobile => 'outline:device-phone-mobile',
        };
    }
}
