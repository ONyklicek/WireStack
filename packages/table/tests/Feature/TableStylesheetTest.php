<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Exceptions\StylesheetException;
use NyonCode\WireCore\Foundation\View\CoreClasses;
use NyonCode\WireCore\Foundation\View\Stylesheet;
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Support\TableClasses;

/*
 * Short classes for what a table repeats (Foundation\View\Stylesheet): off by
 * default, the utilities themselves; on, one class the package's stylesheet
 * gives the same utilities.
 */

function stylesheetRecord(): Model
{
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 3, 'name' => 'Alice', 'status' => 'open']);
    $record->exists = true;

    return $record;
}

it('ships each stylesheet exactly as its map generates it', function (string $file, array $map, string $source) {
    expect(file_get_contents(dirname(__DIR__, 3).'/'.$file))->toBe(Stylesheet::css($map, $source));
})->with([
    'wire-core' => ['core/resources/css/wire-core.css', CoreClasses::MAP, 'NyonCode\WireCore\Foundation\View\CoreClasses::MAP'],
    'wire-table' => ['table/resources/css/wire-table.css', TableClasses::MAP, 'NyonCode\WireTable\Support\TableClasses::MAP'],
]);

it('keeps group out of every map, which Tailwind cannot apply', function () {
    foreach ([...CoreClasses::MAP, ...TableClasses::MAP] as $utilities) {
        expect(explode(' ', $utilities))->not->toContain('group');
    }
});

it('writes the utilities while the stylesheet is off and the short class once it is on', function (bool $on, string $expected) {
    config(['wire-core.stylesheet' => $on]);

    expect(TableClasses::get('wt-input'))->toBe($expected);
})->with([
    'off' => [false, TableClasses::MAP['wt-input']],
    'on' => [true, 'wt-input'],
]);

it('refuses a class no map declares', function () {
    TableClasses::get('wt-nope');
})->throws(StylesheetException::class);

it('draws an editable cell with the short classes and a fraction of the bytes', function () {
    config(['wire-core.stylesheet' => false]);
    $long = (string) TextInputColumn::make('name')->renderCell(stylesheetRecord());

    config(['wire-core.stylesheet' => true]);
    $short = (string) TextInputColumn::make('name')->renderCell(stylesheetRecord());

    expect($short)->toContain('class="wt-input"')
        ->not->toContain('focus:border-primary-500')
        ->and(strlen($short))->toBeLessThan(strlen($long) - 200);
});

it('draws a select cell trigger with the short class', function () {
    config(['wire-core.stylesheet' => true]);

    $html = (string) SelectColumn::make('status')->options(['open' => 'Open'])->renderCell(stylesheetRecord());

    expect($html)->toContain('wc-select-trigger')->toContain('wc-select-chevron')->toContain('wt-cell-message')
        ->not->toContain('hover:border-gray-400');
});
