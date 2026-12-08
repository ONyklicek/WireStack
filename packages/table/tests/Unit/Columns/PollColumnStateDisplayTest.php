<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireTable\Columns\PollColumn;

/*
 * The docs map states to labels — stateDisplays(['pending' => 'Waiting…']) —
 * and the column called every entry as a function, so a plain label threw
 * "Call to undefined function" out of renderCell() and took the table with it.
 */

class PsdJob extends Model
{
    protected $guarded = [];
}

test('a state display may be a plain label', function () {
    $record = (new PsdJob)->forceFill(['status' => 'pending']);

    $html = PollColumn::make('status')
        ->stateDisplays(['pending' => 'Waiting for payment'])
        ->renderCell($record);

    expect($html)->toContain('Waiting for payment');
});

test('a plain label is escaped like any other cell text', function () {
    $record = (new PsdJob)->forceFill(['status' => 'pending']);

    $html = PollColumn::make('status')
        ->displayForState('pending', '<b>Waiting</b>')
        ->renderCell($record);

    expect($html)->toContain('&lt;b&gt;Waiting&lt;/b&gt;')->not->toContain('<b>Waiting</b>');
});

test('a state display may still be a closure over the record', function () {
    $record = (new PsdJob)->forceFill(['status' => 'pending', 'number' => 'INV-1']);

    $html = PollColumn::make('status')
        ->stateDisplays(['pending' => fn (Model $record): string => $record->number.' is waiting'])
        ->renderCell($record);

    expect($html)->toContain('INV-1 is waiting');
});
