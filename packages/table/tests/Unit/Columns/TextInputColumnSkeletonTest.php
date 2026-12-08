<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireCore\Foundation\View\Markup;
use NyonCode\WireTable\Columns\TextInputColumn;

/**
 * §7 boundary evaluation — inline-edit multi-token skeleton
 * (render-optimization-audit-2026-07-17.md).
 *
 * The editable cell is NOT finite-state (value/key/version are per-record, unbounded),
 * but its structure is fixed: exactly three per-record values. This tests whether a
 * multi-token skeleton splice can reproduce `renderCell` byte-for-byte despite the
 * value appearing in two encodings (JSON in the Alpine config, HTML attr in
 * data-server-value), and measures the speed-up. The verdict is the pass/fail below.
 */
function editRecord(int|string $id, string $value, int $ts): Model
{
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill([
        'id' => $id,
        'name' => $value,
        'updated_at' => Carbon::createFromTimestamp($ts),
    ]);

    return $record;
}

/** The view rendered for this one record, the way every cell was before the skeleton. */
function editViewFor(TextInputColumn $col, Model $record): string
{
    return Markup::squeeze((fn () => $this->renderEditableView($this->getState($record), $record))->call($col));
}

dataset('cell values', [
    // The value is the hard case: it lands in a JSON string AND an HTML attribute.
    'plain' => ['Alice'],
    'markup and quotes' => ['a "quote" & <b>x</b>'],
    'apostrophe' => ["it's"],
    'backslash' => ['back\\slash'],
    'empty' => [''],
    'zero' => ['0'],
    'unicode' => ['Ünïcödé — ř'],
    'a tab' => ["tab\tstop"],
    'json' => ['{"json":true}'],
    'script' => ['<script>alert(1)</script>'],
]);

it('splices a record into the skeleton byte for byte as its own render', function (string $value) {
    $col = TextInputColumn::make('name');
    $record = editRecord(7, $value, 1_600_000_000);

    expect($col->renderCell($record))
        ->toBe(editViewFor($col, $record))
        ->toBe($col->renderEditableCellFast($record));
})->with('cell values');

it('leaves a line break in the value alone', function () {
    // The skeleton is squeezed before a value goes in; squeezing the filled cell
    // would turn this into a space and the cell would "sync" to a different value.
    $html = TextInputColumn::make('name')->renderCell(editRecord(8, "two\nlines", 1_600_000_000));

    expect($html)
        ->toContain("data-server-value=\"two\nlines\"")
        ->toContain('value: &quot;two\\nlines&quot;');
});

it('carries the record\'s own version outside UTC', function (string $timezone) {
    config()->set('app.timezone', $timezone);
    date_default_timezone_set($timezone);

    $record = editRecord(9, 'v', 1_600_000_000);
    $version = app(RecordVersion::class)->stamp($record);

    expect(TextInputColumn::make('name')->renderCell($record))
        ->toContain("data-record-version=\"{$version}\"")
        ->toContain("recordVersion: '{$version}'")
        ->not->toContain('17171717');
})->with(['Europe/Prague', 'America/New_York', 'Asia/Tokyo'])->after(fn () => date_default_timezone_set('UTC'));

it('handles a non-numeric (uuid-like) record key identically', function () {
    $col = TextInputColumn::make('name');
    $record = editRecord('9f3c-ab12-"x"&y', 'val', 1_600_000_000);

    expect($col->renderCell($record))->toBe(editViewFor($col, $record));
});

it('renders the editable view once for the whole column, not per row', function () {
    $col = TextInputColumn::make('name');
    $records = array_map(fn ($i) => editRecord($i, "v$i", 1_600_000_000 + $i), range(1, 100));

    $n = 0;
    View::composer('wire-table::tables.columns.text-input-editable', function () use (&$n) {
        $n++;
    });

    foreach ($records as $r) {
        $col->renderEditableCellFast($r);
    }

    // One skeleton render for all 100 rows.
    expect($n)->toBe(1);
});

it('memoises input classes/attributes per column without changing output (Tier-2g)', function () {
    $col = TextInputColumn::make('name')->numeric()->placeholder('Amount')->inputClass('font-mono');

    // Repeated calls are identical (cache correct) …
    expect($col->buildInputAttributes())->toBe($col->buildInputAttributes())
        ->and($col->buildInputClasses(true, false))->toBe($col->buildInputClasses(true, false))
        // … the attributes reflect the config …
        ->and($col->buildInputAttributes())->toContain('type="number"')
        ->and($col->buildInputAttributes())->toContain('placeholder="Amount"')
        // … and the prefix/suffix variants stay distinct and correct.
        ->and($col->buildInputClasses(true, false))->toContain('pl-7')
        ->and($col->buildInputClasses(false, true))->toContain('pr-8')
        ->and($col->buildInputClasses(true, false))->not->toBe($col->buildInputClasses(false, true))
        ->and($col->buildInputClasses(false, false))->toContain('font-mono');
});

it('measures the inline-edit skeleton speed-up', function () {
    $rows = 2000;
    $records = array_map(fn ($i) => editRecord($i, "value $i", 1_600_000_000 + $i), range(1, $rows));

    $time = function (callable $fn): float {
        $t = microtime(true);
        $fn();

        return (microtime(true) - $t) * 1000;
    };

    // The way every cell was rendered before: the view, once per cell.
    $slowCol = TextInputColumn::make('name');
    $slowMs = $time(function () use ($slowCol, $records) {
        foreach ($records as $r) {
            (fn () => $this->renderEditableView($this->getState($r), $r))->call($slowCol);
        }
    });

    $fastCol = TextInputColumn::make('name');
    $fastMs = $time(function () use ($fastCol, $records) {
        foreach ($records as $r) {
            $fastCol->renderCell($r);
        }
    });

    fwrite(STDERR, "\n=== §7 inline-edit multi-token skeleton — {$rows} cells ===\n");
    fwrite(STDERR, sprintf("  view per cell: %.1f ms\n", $slowMs));
    fwrite(STDERR, sprintf("  renderCell (skeleton splice): %.1f ms   (%.1f× faster)\n\n", $fastMs, $slowMs / max($fastMs, 0.001)));

    expect($fastMs)->toBeLessThan($slowMs);
});
