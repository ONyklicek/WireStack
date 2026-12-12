<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Support\Srcset;

/*
 * The srcset/sizes pair every image surface renders: width candidates are
 * chosen by how wide the picture is drawn, so they — and only they — carry a
 * `sizes`.
 */

it('builds a width srcset smallest first, skipping what is not a candidate', function () {
    expect(Srcset::fromWidths([1280 => '/l.webp', 320 => '/s.webp', 640 => null, 0 => '/zero.webp', 960 => '']))
        ->toBe('/s.webp 320w, /l.webp 1280w')
        ->and(Srcset::fromWidths([]))->toBeNull();
});

it('tells width candidates from density ones', function (?string $srcset, bool $widths) {
    expect(Srcset::usesWidths($srcset))->toBe($widths);
})->with([
    'widths' => ['/a.webp 320w, /b.webp 640w', true],
    'one width' => ['/a.webp 320w', true],
    'densities' => ['/a.webp 1x, /b.webp 2x', false],
    'a w in the address' => ['/w/320w.webp 2x', false],
    'none' => [null, false],
]);

it('answers the given sizes, the configured default, or nothing', function () {
    config()->set('wire-core.images.sizes', '50vw');

    expect(Srcset::sizesFor('/a.webp 320w', '240px'))->toBe('240px')
        ->and(Srcset::sizesFor('/a.webp 320w', '  '))->toBe('50vw')
        ->and(Srcset::sizesFor('/a.webp 320w'))->toBe('50vw')
        ->and(Srcset::sizesFor('/a.webp 2x', '240px'))->toBeNull();

    config()->set('wire-core.images.sizes', null);

    expect(Srcset::sizesFor('/a.webp 320w'))->toBe('100vw');
});
