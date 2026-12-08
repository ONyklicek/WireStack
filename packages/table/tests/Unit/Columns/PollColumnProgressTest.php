<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireTable\Columns\PollColumn;

/*
 * forProgress() drew its bar for the state 'progress', while the cell's state
 * was the number in the column — so the preset printed "55" and never a bar.
 */

class PcpJob extends Model
{
    protected $guarded = [];
}

test('the progress preset draws a bar at the record\'s percentage', function () {
    $record = (new PcpJob)->forceFill(['id' => 1, 'progress' => 55]);

    $html = PollColumn::make('progress')->forProgress()->renderCell($record);

    expect($html)->toContain('55%')->toContain('width');
});

test('the bar reads a named column against its own complete value', function () {
    $record = (new PcpJob)->forceFill(['id' => 1, 'done_steps' => 3]);

    $html = PollColumn::make('done_steps')->forProgress('done_steps', 4)->renderCell($record);

    expect($html)->toContain('75%');
});

test('a state resolver of the column\'s own still decides', function () {
    $record = (new PcpJob)->forceFill(['id' => 1, 'progress' => 100]);

    $html = PollColumn::make('progress')
        ->resolveStateUsing(fn (): string => 'finished')
        ->forProgress()
        ->stateDisplays(['finished' => 'All done'])
        ->renderCell($record);

    expect($html)->toContain('All done')->not->toContain('100%');
});
