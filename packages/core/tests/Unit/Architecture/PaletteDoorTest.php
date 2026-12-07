<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/*
 * A colour resolver is asked through `Foundation\View\Palette` (or `self::` on a
 * class that uses the trait), never as `HasColor::getX()`. Calling a static
 * method on the trait itself is deprecated since PHP 8.1 — one notice per render,
 * per call site — and the repository had thirty-odd of them across src and Blade.
 */
it('never calls a colour resolver statically on the HasColor trait', function () {
    $root = dirname(__DIR__, 5);

    $files = Finder::create()
        ->files()
        ->in(glob($root.'/packages/*/{src,resources/views}', GLOB_BRACE | GLOB_ONLYDIR))
        ->name(['*.php']);

    $offenders = [];

    foreach ($files as $file) {
        foreach (file($file->getRealPath()) as $number => $line) {
            $code = ltrim($line);

            // Prose may name the trait's methods; only a call is the fault.
            if (str_starts_with($code, '*') || str_starts_with($code, '/*') || str_starts_with($code, '//') || str_contains($line, '@see') || str_contains($line, '@var')) {
                continue;
            }

            if (preg_match('/(?<![\w\\\\])(?:\\\\?NyonCode\\\\WireCore\\\\Foundation\\\\Concerns\\\\)?HasColor::get/', $line) === 1) {
                $offenders[] = str_replace($root.'/', '', $file->getRealPath()).':'.($number + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});
