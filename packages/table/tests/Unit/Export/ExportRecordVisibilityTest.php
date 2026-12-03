<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Export\CsvExporter;
use NyonCode\WireTable\Export\ExcelExporter;
use NyonCode\WireTable\Export\PdfExporter;
use OpenSpout\Reader\XLSX\Reader;

/*
 * A cell the table hides for a record — visibleForRecord() — is blank on screen,
 * and must be blank in the file too: an export is the same table, delivered
 * differently, not a way round what the table shows.
 */
class ErvRow extends Model
{
    protected $table = 'erv_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('erv_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('salary');
    });

    ErvRow::insert([
        ['id' => 1, 'name' => 'Own', 'salary' => 'visible-salary'],
        ['id' => 2, 'name' => 'Other', 'salary' => 'secret-salary'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('erv_rows');
});

/** @return array<int, TextColumn> */
function ervColumns(): array
{
    return [
        TextColumn::make('name'),
        TextColumn::make('salary')->visibleForRecord(fn (ErvRow $row): bool => $row->id === 1),
    ];
}

it('blanks a cell hidden for its record — CSV', function () {
    $path = tempnam(sys_get_temp_dir(), 'erv');
    (new CsvExporter)->writeTo($path, ErvRow::query(), ervColumns());
    $csv = (string) file_get_contents($path);
    @unlink($path);

    expect($csv)->toContain('visible-salary')->not->toContain('secret-salary');
});

it('blanks a cell hidden for its record — Excel', function () {
    if (! ExcelExporter::isAvailable()) {
        $this->markTestSkipped('OpenSpout is not installed.');
    }

    $path = tempnam(sys_get_temp_dir(), 'erv').'.xlsx';
    (new ExcelExporter)->writeTo($path, ErvRow::query(), ervColumns());

    $reader = new Reader;
    $reader->open($path);
    $values = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCells() as $cell) {
                $values[] = (string) $cell->getValue();
            }
        }
    }

    $reader->close();
    @unlink($path);

    expect($values)->toContain('visible-salary')->not->toContain('secret-salary');
});

it('blanks a cell hidden for its record — PDF', function () {
    $exporter = new class extends PdfExporter
    {
        /** @return array<int, array<int, string>> */
        public function rowsFor(array $columns): array
        {
            $rows = [];

            foreach (ErvRow::query()->get() as $record) {
                $rows[] = array_map(fn ($column) => $this->resolveColumnValue($column, $record), $columns);
            }

            return $rows;
        }
    };

    expect($exporter->rowsFor(ervColumns()))->toBe([['Own', 'visible-salary'], ['Other', '']]);
});
