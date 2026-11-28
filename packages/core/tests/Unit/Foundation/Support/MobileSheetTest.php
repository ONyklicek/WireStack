<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Enums\Breakpoint;
use NyonCode\WireCore\Foundation\Support\MobileSheet;

afterEach(fn () => config(['wire-core.mobile.breakpoint' => 'sm']));

it('defaults to the sm breakpoint', function () {
    config(['wire-core.mobile.breakpoint' => null]);

    expect(MobileSheet::breakpoint())->toBe('sm')
        ->and(MobileSheet::px())->toBe(639.98)
        ->and(MobileSheet::panel())->toContain('max-sm:fixed')
        ->and(MobileSheet::backdropHide())->toBe('sm:hidden')
        ->and(MobileSheet::grabberShow())->toBe('hidden max-sm:flex')
        ->and(MobileSheet::scrollArea())->toBe('max-sm:w-full max-sm:max-h-[calc(var(--wire-sheet-h,85dvh)_-_6rem)]');
});

it('sizes an inner scroll region for a sheet at every breakpoint', function () {
    expect(MobileSheet::scrollArea())->toBe('max-sm:w-full max-sm:max-h-[calc(var(--wire-sheet-h,85dvh)_-_6rem)]')
        ->and(MobileSheet::scrollArea('md'))->toBe('max-md:w-full max-md:max-h-[calc(var(--wire-sheet-h,85dvh)_-_6rem)]')
        ->and(MobileSheet::scrollArea('lg'))->toBe('max-lg:w-full max-lg:max-h-[calc(var(--wire-sheet-h,85dvh)_-_6rem)]')
        ->and(MobileSheet::scrollArea('nonsense'))->toBe('max-sm:w-full max-sm:max-h-[calc(var(--wire-sheet-h,85dvh)_-_6rem)]');
});

it('keeps a cap on the inner scroll region rather than removing it', function () {
    // Not a style preference: max-h-none would hand scrolling to the panel, and a
    // list that reveals its current value by setting its own scrollTop would
    // silently stop doing so.
    expect(MobileSheet::scrollArea())->not->toContain('max-h-none');
});

it('switches every class to the configured breakpoint (md for tablets)', function () {
    config(['wire-core.mobile.breakpoint' => 'md']);

    expect(MobileSheet::px())->toBe(767.98)
        ->and(MobileSheet::panel())->toContain('max-md:fixed')->not->toContain('max-sm:')
        ->and(MobileSheet::panelPadded())->toContain('max-md:pb-[calc(1rem_+_max(0.5rem,env(safe-area-inset-bottom)))]')
        ->and(MobileSheet::motion())->toBe('max-md:scale-100 max-md:translate-y-full motion-reduce:translate-y-0')
        ->and(MobileSheet::backdropHide())->toBe('md:hidden')
        ->and(MobileSheet::grabberShow())->toBe('hidden max-md:flex');
});

it('supports lg and falls back to sm for unknown values', function () {
    config(['wire-core.mobile.breakpoint' => 'lg']);
    expect(MobileSheet::px())->toBe(1023.98)
        ->and(MobileSheet::panel())->toContain('max-lg:fixed')
        ->and(MobileSheet::panelPadded())->toContain('max-lg:pb-[calc(1rem_+_max(0.5rem,env(safe-area-inset-bottom)))]')
        ->and(MobileSheet::motion())->toBe('max-lg:scale-100 max-lg:translate-y-full motion-reduce:translate-y-0')
        ->and(MobileSheet::grabberShow())->toBe('hidden max-lg:flex')
        ->and(MobileSheet::backdropHide())->toBe('lg:hidden');

    config(['wire-core.mobile.breakpoint' => 'nonsense']);
    expect(MobileSheet::breakpoint())->toBe('sm')->and(MobileSheet::px())->toBe(639.98);
});

it('accepts a Breakpoint enum override, resolving non-sheet breakpoints to sm', function () {
    expect(MobileSheet::breakpoint(Breakpoint::Lg))->toBe('lg')
        ->and(MobileSheet::breakpoint(Breakpoint::Md))->toBe('md')
        // xl/2xl are not sheet-supported, so they fall back to sm like the string.
        ->and(MobileSheet::breakpoint(Breakpoint::Xl))->toBe('sm')
        ->and(MobileSheet::breakpoint(Breakpoint::Xl))->toBe(MobileSheet::breakpoint('xl'));
});

it('splits a control pair at the breakpoint, one side each', function () {
    expect(MobileSheet::showBelow('sm'))->toBe('hidden max-sm:block')
        ->and(MobileSheet::hideBelow('sm'))->toBe('max-sm:hidden')
        ->and(MobileSheet::showBelow('md'))->toBe('hidden max-md:block')
        ->and(MobileSheet::hideBelow('md'))->toBe('max-md:hidden')
        ->and(MobileSheet::showBelow('lg'))->toBe('hidden max-lg:block')
        ->and(MobileSheet::hideBelow('lg'))->toBe('max-lg:hidden');
});

it('insets a sheet list from the screen edges, with rounded rows', function () {
    expect(MobileSheet::listInset())->toBe('max-sm:px-2 max-sm:[&>li]:rounded-lg max-sm:[&>li>*]:rounded-lg')
        ->and(MobileSheet::listInset('md'))->toStartWith('max-md:px-2')
        ->and(MobileSheet::listInset('lg'))->toStartWith('max-lg:px-2');
});

it('pins a sheet\'s search under the grabber', function () {
    expect(MobileSheet::stickySearch())->toBe('max-sm:sticky max-sm:top-5 max-sm:z-10 max-sm:bg-inherit')
        ->and(MobileSheet::stickySearch('md'))->toStartWith('max-md:sticky')
        ->and(MobileSheet::stickySearch('lg'))->toStartWith('max-lg:sticky');
});

it('dims a sheet on the modal\'s own layer, so a sheet opened inside a modal dims the modal too', function () {
    // The backdrop is teleported to <body>, a sibling of the modal rather than
    // its child. Below the modal's z-index it slid under the modal while the
    // panel rose above it: an undimmed modal behind the sheet.
    $modal = (string) file_get_contents(__DIR__.'/../../../../resources/views/modals/modal.blade.php');

    expect($modal)->toContain('fixed inset-0 z-50')
        ->and(MobileSheet::BACKDROP)->toContain(' z-50 ')
        ->and(MobileSheet::BACKDROP)->toContain('bg-gray-500/75 dark:bg-gray-900/80 backdrop-blur-sm')
        ->and($modal)->toContain('bg-gray-500/75 dark:bg-gray-900/80 backdrop-blur-sm');
});

it('gives every sheet the modal sheet\'s chrome: rounded top, no frame', function () {
    expect(MobileSheet::SURFACE)->toContain('rounded-t-2xl')->toContain('border-0')
        ->and(MobileSheet::panel())->toContain('max-sm:border-0')->not->toContain('border-x-0')
        ->and(MobileSheet::panelPadded('md'))->toContain('max-md:border-0')->toContain('max-md:rounded-t-2xl');
});
