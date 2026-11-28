<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/**
 * A mobile sheet opened inside a modal dims the modal, not only the page.
 *
 * A sheet's backdrop and panel are teleported to `<body>`, so inside a modal
 * they are siblings of it. The backdrop sat at `z-40`, under the modal's `z-50`,
 * while the panel (`z-50`, later in the document) rose above the modal: a
 * DateTimePicker, Select or Tags sheet opened over an undimmed modal, and in
 * dark mode the sheet's `gray-800` ran straight into the modal's.
 *
 * Every sheet backdrop takes its classes from `MobileSheet::BACKDROP`, which
 * sits on the modal's layer. The modals' own `data-sheet-backdrop` (the swipe
 * target behind the dialog) are their own and stay out of this.
 */
it('draws every sheet backdrop from the one class list, on the modal\'s layer', function () {
    $packages = dirname(__DIR__, 2).'/packages';
    $offenders = [];
    $shared = 0;

    foreach ((new Finder)->files()->in($packages)->path('#/resources/views/#')->name('*.blade.php') as $file) {
        $relative = str_replace('\\', '/', $file->getRelativePathname());

        if (str_contains($relative, '/views/modals/')) {
            continue;
        }

        $source = $file->getContents();
        $shared += substr_count($source, 'MobileSheet::BACKDROP');

        if (preg_match('/fixed inset-0 z-(?:10|20|30|40) bg-gray-500\//', $source) === 1) {
            $offenders[] = $relative;
        }
    }

    expect($shared)->toBeGreaterThanOrEqual(11)
        ->and($offenders)->toBe([]);
});
