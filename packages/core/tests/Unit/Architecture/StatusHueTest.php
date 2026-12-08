<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/*
 * A colour that reports a state — a rejected field, an unread count, a delete,
 * a banner — comes from a role in `wire-core.colors`, through the palettes in
 * Foundation/Colors. Written as a literal `red-500` in a view it stops
 * following the role: re-pointing `danger` repaints every button and leaves
 * that one place red. About sixty views did exactly that until the status
 * palette took them over; this keeps the literal hues from coming back.
 *
 * The test reads every package's `src/` and `resources/views/` for a utility
 * class in a chromatic hue. Gray and its neutrals are not a state, and
 * `primary` is a scale the theme owns, so neither is looked for.
 */

/**
 * Where a literal hue is right, and why. A path ending in `/` covers the
 * directory; otherwise the entry is a file, and the list names the lines'
 * needles it may carry — so a status hue added beside an allowed one still
 * fails.
 *
 * @var array<string, array{reason: string, needles?: list<string>}>
 */
const STATUS_HUE_EXCEPTIONS = [
    'packages/core/src/Foundation/Colors/' => [
        'reason' => 'The owner: every palette spells each hue once, literally, so Tailwind sees it.',
    ],
    'packages/core/resources/views/widgets/bar-chart/safelist.blade.php' => [
        'reason' => 'A Tailwind safelist for an app that scans views but not src; never rendered.',
    ],
    'packages/forms/src/Components/Rating.php' => [
        'reason' => 'The star palette: one -500 arm per hue behind SemanticPalette::hue(), so it follows the roles.',
    ],
    'packages/forms/resources/views/components/code-editor.blade.php' => [
        'reason' => 'The window chrome above the editor: three traffic-light dots, a picture of a window, not a state.',
        'needles' => ['rounded-full bg-red-500 opacity-80', 'rounded-full bg-yellow-500 opacity-80', 'rounded-full bg-green-500 opacity-80'],
    ],
];

const STATUS_HUE_PATTERN = '/(?<![\w-])(?:[\w-]+:)*(?:bg|text|border|ring|ring-offset|from|via|to|fill|stroke|outline|divide|decoration|accent|caret|shadow|placeholder)-(?:red|rose|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink)-\d{2,3}\b/';

it('draws no state in a literal hue outside the palettes', function () {
    $root = dirname(__DIR__, 5);

    $files = Finder::create()
        ->files()
        ->in(glob($root.'/packages/*/{src,resources/views}', GLOB_BRACE | GLOB_ONLYDIR))
        ->name(['*.php']);

    $offenders = [];

    foreach ($files as $file) {
        $path = str_replace($root.'/', '', $file->getRealPath());
        $exception = null;

        foreach (STATUS_HUE_EXCEPTIONS as $allowed => $rule) {
            if ($path === $allowed || (str_ends_with($allowed, '/') && str_starts_with($path, $allowed))) {
                $exception = $rule;
            }
        }

        if ($exception !== null && ! isset($exception['needles'])) {
            continue;
        }

        foreach (file($file->getRealPath()) as $number => $line) {
            $code = ltrim($line);

            // Prose may name a hue — "drawn `bg-red-100`" — only markup is the fault.
            if (str_starts_with($code, '*') || str_starts_with($code, '/*') || str_starts_with($code, '//') || str_starts_with($code, '{{--')) {
                continue;
            }

            if (preg_match(STATUS_HUE_PATTERN, $line) !== 1) {
                continue;
            }

            $needles = $exception['needles'] ?? [];
            $stripped = str_replace($needles, '', $line);

            if (preg_match(STATUS_HUE_PATTERN, $stripped) === 1) {
                $offenders[] = $path.':'.($number + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('records a reason for every exception it allows', function () {
    $root = dirname(__DIR__, 5);

    foreach (STATUS_HUE_EXCEPTIONS as $path => $rule) {
        expect(file_exists($root.'/'.$path))->toBeTrue("{$path} is allowed but no longer exists")
            ->and($rule['reason'])->not->toBe('');
    }
});

it('finds a literal status hue when one is written', function () {
    // The pattern is the whole test; prove it bites on the shapes the views used.
    foreach ([
        'class="mt-1 text-xs text-red-600 dark:text-red-400"',
        "'border-red-500 focus:border-red-500' => \$hasError,",
        'class="bg-amber-50 ring-amber-200"',
        'focus-within:ring-rose-500',
        'class="text-green-700"',
        "'!border-red-500 dark:!bg-red-900/30' => \$hasError,",
    ] as $markup) {
        expect(preg_match(STATUS_HUE_PATTERN, $markup))->toBe(1);
    }

    foreach (['text-gray-500 dark:text-gray-400', 'bg-primary-600', 'ring-white', 'border-slate-200'] as $markup) {
        expect(preg_match(STATUS_HUE_PATTERN, $markup))->toBe(0);
    }
});
