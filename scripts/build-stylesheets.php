<?php

declare(strict_types=1);

// Writes each package's stylesheet from its classes map (Foundation\View\Stylesheet).
// A test holds the shipped files to the maps, so run this after changing one.

require __DIR__.'/../vendor/autoload.php';

use NyonCode\WireCore\Foundation\View\CoreClasses;
use NyonCode\WireCore\Foundation\View\Stylesheet;
use NyonCode\WireTable\Support\TableClasses;

$targets = [
    __DIR__.'/../packages/core/resources/css/wire-core.css' => [CoreClasses::MAP, 'NyonCode\WireCore\Foundation\View\CoreClasses::MAP'],
    __DIR__.'/../packages/table/resources/css/wire-table.css' => [TableClasses::MAP, 'NyonCode\WireTable\Support\TableClasses::MAP'],
];

foreach ($targets as $path => [$map, $source]) {
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, Stylesheet::css($map, $source));
    echo 'wrote '.realpath($path).PHP_EOL;
}
