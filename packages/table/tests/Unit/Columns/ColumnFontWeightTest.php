<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Enums\FontWeight;
use NyonCode\WireCore\Infolists\Components\TextEntry;
use NyonCode\WireTable\Columns\TextColumn;

it('keeps one weight vocabulary on a column and an infolist entry', function () {
    $column = TextColumn::make('name')->weight(FontWeight::Bold);
    $entry = TextEntry::make('name')->weight(FontWeight::Bold);

    expect($column->getWeight())->toBe('bold')
        ->and($entry->getWeight())->toBe('bold')
        ->and($column->getWeightClass())->toBe($entry->getWeightClass())
        ->and($column->getTextClasses())->toBe('font-bold')
        ->and(TextEntry::make('a')->getWeightClass())->toBe('font-normal')
        ->and(TextColumn::make('a')->getTextClasses())->toBe('');
});

it('takes a Closure for the weight', function () {
    expect(TextColumn::make('a')->weight(fn () => 'semibold')->getTextClasses())->toBe('font-semibold')
        ->and(TextEntry::make('a')->weight(fn () => FontWeight::Medium)->getWeight())->toBe('medium');
});

it('keeps getTextWeight() as a deprecated alias of getWeight()', function () {
    $weight = expectDeprecation(fn () => TextColumn::make('a')->weight('bold')->getTextWeight(), 'Column::getTextWeight', 'Column::getWeight');

    expect($weight)->toBe('bold');
});
