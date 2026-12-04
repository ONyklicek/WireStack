<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Icons\Icon;
use NyonCode\WireCore\Infolists\Components\IconEntry;
use NyonCode\WireTable\Columns\BooleanColumn;
use NyonCode\WireTable\Columns\IconColumn;

it('gives a boolean column, an icon column and an icon entry the same true/false setters', function (string $class) {
    $component = $class::make('active');

    $component->trueIcon(Icon::check)->falseIcon(Icon::trash)->trueColor(Color::Info)->falseColor('gray');

    $read = fn (string $prop) => (fn () => $this->{$prop})->call($component);

    expect($read('trueIcon'))->toBe(Icon::check->value())
        ->and($read('falseIcon'))->toBe(Icon::trash->value())
        ->and($read('trueColor'))->toBe('info')
        ->and($read('falseColor'))->toBe('gray');

    $component->trueIcon(null)->falseIcon(null)->trueColor(null)->falseColor(null);

    expect($read('trueIcon'))->toBe('check-circle')
        ->and($read('falseIcon'))->toBe('x-circle')
        ->and($read('trueColor'))->toBe('success')
        ->and($read('falseColor'))->toBe('danger');
})->with([BooleanColumn::class, IconColumn::class, IconEntry::class]);
