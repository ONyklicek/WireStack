<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Colors\StatusPalette;
use NyonCode\WireCore\Foundation\Support\TextControl;
use NyonCode\WireCore\Foundation\View\Palette;
use NyonCode\WireCore\Foundation\View\Primitives;

/*
 * The chrome that reports a state, drawn in the role it reports. With the
 * shipped roles every surface answers what its view used to spell out by hand,
 * so moving it here changed nothing on screen; with a role re-pointed, all of
 * it moves.
 */

const STATUS_SLOTS = ['control', 'border', 'within', 'ring', 'track', 'message', 'count', 'hoverText', 'icon', 'hoverTint', 'menuItem', 'banner', 'bannerStrong', 'bannerAction', 'bannerLink'];

const STATUS_HUES = ['red', 'rose', 'pink', 'fuchsia', 'purple', 'violet', 'indigo', 'blue', 'primary', 'sky', 'cyan', 'teal', 'emerald', 'green', 'lime', 'yellow', 'amber', 'orange', 'slate', 'zinc', 'neutral', 'stone', 'gray'];

it('answers, with the shipped roles, the hue and shade the views used to carry', function () {
    expect(StatusPalette::control())->toBe('!border-red-500 focus:!border-red-500 focus:!ring-red-500')
        ->and(StatusPalette::border())->toBe('!border-red-500')
        ->and(StatusPalette::within())->toBe('!border-red-500 focus-within:!border-red-500 focus-within:!ring-red-500')
        ->and(StatusPalette::ring())->toBe('!ring-red-500')
        ->and(StatusPalette::track())->toBe('!bg-red-100 dark:!bg-red-900/30 !ring-red-500')
        ->and(StatusPalette::message())->toBe('text-red-600 dark:text-red-400')
        ->and(StatusPalette::count())->toBe('bg-red-600 text-white')
        ->and(StatusPalette::hoverText())->toBe('hover:text-red-600 dark:hover:text-red-400')
        ->and(StatusPalette::icon())->toBe('text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300')
        ->and(StatusPalette::hoverTint())->toBe('hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-900/30 dark:hover:text-red-400')
        ->and(StatusPalette::menuItem())->toBe('text-red-700 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/30')
        ->and(StatusPalette::banner())->toBe('bg-amber-50 text-amber-900 ring-amber-200 dark:bg-amber-400/10 dark:text-amber-200 dark:ring-amber-400/30')
        ->and(StatusPalette::bannerStrong())->toBe('bg-amber-100 text-amber-900 ring-amber-300 dark:bg-amber-400/15 dark:text-amber-200 dark:ring-amber-400/30')
        ->and(StatusPalette::bannerAction())->toBe('bg-amber-400 text-gray-950 hover:bg-amber-300 focus-visible:ring-amber-500')
        ->and(StatusPalette::bannerLink())->toBe('text-amber-900 hover:bg-amber-100 dark:text-amber-200 dark:hover:bg-amber-400/15');
});

it('lays a field state over the chrome by importance, so no hue loses to gray', function () {
    // A rejected control sits on border-gray-300 / dark:border-gray-600 and a
    // primary focus ring; Tailwind orders equal utilities by name, and amber
    // sorts before gray. Every utility of a field-state slot is important.
    foreach (['control', 'border', 'within', 'ring', 'track'] as $slot) {
        foreach (STATUS_HUES as $hue) {
            foreach (explode(' ', StatusPalette::{$slot}($hue)) as $utility) {
                $bare = substr($utility, (int) strrpos($utility, ':') + (str_contains($utility, ':') ? 1 : 0));

                expect($bare)->toStartWith('!', "{$slot}({$hue}) draws {$utility}");
            }
        }
    }

    // The surfaces that are a thing's only colour stay ordinary utilities.
    expect(StatusPalette::message())->not->toContain('!')
        ->and(StatusPalette::banner())->not->toContain('!');
});

it('has a literal arm for every hue a role can be pointed at, on every surface', function () {
    foreach (STATUS_SLOTS as $slot) {
        foreach (STATUS_HUES as $hue) {
            $classes = StatusPalette::{$slot}($hue);

            // Every utility the surface carries is in that hue — bar the
            // gray-950 and white a solid surface prints its text in.
            $utilities = array_filter(
                explode(' ', $classes),
                fn (string $class): bool => ! in_array($class, ['text-gray-950', 'text-white'], true),
            );

            foreach ($utilities as $utility) {
                expect(str_contains($utility, "-{$hue}-"))->toBeTrue("{$slot}({$hue}) draws {$utility}");
            }
        }
    }
});

it('keeps the contrast floor when a role is pointed at a bright hue', function () {
    // -600 text is fine on white for red; amber at -600 is not.
    expect(StatusPalette::message('amber'))->toBe('text-amber-700 dark:text-amber-400')
        ->and(StatusPalette::count('amber'))->toBe('bg-amber-400 text-gray-950')
        ->and(StatusPalette::hoverText('emerald'))->toBe('hover:text-emerald-700 dark:hover:text-emerald-400')
        ->and(StatusPalette::icon('lime'))->toStartWith('text-lime-700 ');
});

it('reads a role, its alias, and what it cannot draw', function () {
    expect(StatusPalette::control('success'))->toBe(StatusPalette::control('emerald'))
        ->and(StatusPalette::banner('info'))->toBe(StatusPalette::banner('cyan'))
        ->and(StatusPalette::ring('secondary'))->toBe('!ring-gray-500')
        // No scale for a border: a role pointed at white keeps its shipped hue…
        ->and(StatusPalette::border('white'))->toBe('!border-gray-500')
        ->and(StatusPalette::border('not-a-colour'))->toBe('!border-gray-500');

    config()->set('wire-core.colors.danger', 'white');

    // …and the role keeps its shipped hue rather than going gray.
    expect(StatusPalette::control('danger'))->toBe('!border-red-500 focus:!border-red-500 focus:!ring-red-500');
});

it('moves every surface when a role is re-pointed', function () {
    config()->set('wire-core.colors', ['danger' => 'rose', 'warning' => 'violet', 'success' => 'teal', 'info' => 'indigo']);

    expect(Palette::getFieldStateClasses())->toBe('!border-rose-500 focus:!border-rose-500 focus:!ring-rose-500')
        ->and(Palette::getFieldStateBorderClasses())->toBe('!border-rose-500')
        ->and(Palette::getFieldStateWithinClasses())->toContain('focus-within:!ring-rose-500')
        ->and(Palette::getFieldStateRingClasses())->toBe('!ring-rose-500')
        ->and(Palette::getFieldStateTrackClasses())->toContain('!bg-rose-100')
        ->and(Palette::getStatusMessageClasses())->toBe('text-rose-600 dark:text-rose-400')
        ->and(Palette::getCountBadgeClasses())->toBe('bg-rose-600 text-white')
        ->and(Palette::getDestructiveHoverClasses())->toContain('hover:text-rose-600')
        ->and(Palette::getDestructiveIconClasses())->toContain('text-rose-500')
        ->and(Palette::getDestructiveTintClasses())->toContain('hover:bg-rose-50')
        ->and(Palette::getDestructiveMenuItemClasses())->toContain('text-rose-700')
        ->and(Palette::getBannerClasses())->toContain('bg-violet-50')
        ->and(Palette::getBannerClasses(strong: true))->toContain('bg-violet-100')
        ->and(Palette::getBannerActionClasses())->toContain('bg-violet-400')
        ->and(Palette::getBannerLinkClasses())->toContain('text-violet-900')
        ->and(Palette::getStatusMessageClasses('success'))->toBe('text-teal-700 dark:text-teal-400')
        ->and(Palette::getBannerClasses('info'))->toContain('bg-indigo-50')
        ->and(Palette::getSolidButtonClasses('danger'))->toContain('bg-rose-600')
        ->and(TextControl::rejected())->toBe('!border-rose-500 focus:!border-rose-500 focus:!ring-rose-500')
        ->and(app(Primitives::class)->successCheck())->toContain('text-teal-700');
});

it('still lets a caller draw the success check in its own colour', function () {
    expect(app(Primitives::class)->successCheck('h-4 w-4', 'text-sky-500'))->toContain('text-sky-500')
        ->and(app(Primitives::class)->successCheck())->toContain('text-emerald-700');
});
