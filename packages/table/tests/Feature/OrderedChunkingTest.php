<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Core\Query\QueryPlan;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Data\EloquentDataSource;
use NyonCode\WireTable\Export\CsvExporter;
use NyonCode\WireTable\Export\ExcelExporter;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Table;
use OpenSpout\Reader\XLSX\Reader;

/*
 * A sorted table read in chunks has to come out whole, once, and in the order
 * it was sorted. Keyset chunking by id over a query sorted by name does none of
 * the three: the cursor moves by id while the rows arrive by name, so 2 500 rows
 * came out as 2 406 lines with 1 373 distinct ones. Exports, the table's own
 * chunk() and a bulk action over "all matching" all read this way.
 */
class OcPerson extends Model
{
    protected $table = 'oc_people';

    protected $guarded = [];

    public $timestamps = false;
}

class OcTable extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(OcPerson::class)
            ->selectable()
            ->columns([
                TextColumn::make('name')->sortable(),
                TextColumn::make('city'),
            ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

const OC_ROWS = 2500;

beforeEach(function () {
    Schema::create('oc_people', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('city');
    });

    // Names repeat (ties the sort has to break) and run against the key order.
    $names = range(1, OC_ROWS);
    mt_srand(7);
    shuffle($names);

    foreach (array_chunk($names, 500) as $batch) {
        OcPerson::insert(array_map(fn (int $n): array => [
            'name' => sprintf('n%04d', intdiv($n, 3)),
            'city' => 'c'.$n,
        ], $batch));
    }
});

afterEach(function () {
    Schema::dropIfExists('oc_people');
});

/** @return list<string> the ids in the order the table sorts them */
function ocExpectedOrder(string $direction = 'asc'): array
{
    return OcPerson::query()->orderBy('name', $direction)->orderBy('id', $direction)->pluck('id')
        ->map(fn ($id): string => (string) $id)->all();
}

it('visits every row once, in sort order, through the data source', function () {
    $seen = [];

    (new EloquentDataSource(OcPerson::query()->orderBy('name')->orderBy('id')))
        ->chunk(new QueryPlan, 1000, function ($records) use (&$seen): void {
            foreach ($records as $record) {
                $seen[] = (string) $record->getKey();
            }
        });

    expect($seen)->toBe(ocExpectedOrder());
});

it('still reads an unsorted query whole, by key', function () {
    $seen = [];

    (new EloquentDataSource(OcPerson::query()))->chunk(new QueryPlan, 700, function ($records) use (&$seen): void {
        foreach ($records as $record) {
            $seen[] = $record->getKey();
        }
    });

    expect($seen)->toHaveCount(OC_ROWS)->and(array_unique($seen))->toHaveCount(OC_ROWS);
});

it('reads a query it cannot key by offset, in order', function () {
    // DISTINCT: a row of the result is not a record, so there is no key to chunk by.
    $seen = [];

    (new EloquentDataSource(OcPerson::query()->select('name')->distinct()->orderBy('name', 'desc')))
        ->chunk(new QueryPlan, 300, function ($records) use (&$seen): void {
            foreach ($records as $record) {
                $seen[] = $record->name;
            }
        });

    expect($seen)->toBe(OcPerson::query()->distinct()->orderBy('name', 'desc')->pluck('name')->all());
});

it('keeps a sort by a selected aggregate alias', function () {
    // The alias exists only in the select list; reading the keys must keep it.
    $query = OcPerson::query()
        ->select('oc_people.*')
        ->selectSub(fn ($q) => $q->selectRaw('length(city)'), 'city_length')
        ->orderBy('city_length', 'desc')
        ->orderBy('id');

    $seen = [];

    (new EloquentDataSource($query))->chunk(new QueryPlan, 1000, function ($records) use (&$seen): void {
        foreach ($records as $record) {
            $seen[] = (string) $record->getKey();
        }
    });

    $expected = OcPerson::query()->orderByRaw('length(city) desc')->orderBy('id')->pluck('id')
        ->map(fn ($id): string => (string) $id)->all();

    expect($seen)->toBe($expected);
});

it('exports a sorted table whole, once, and in order — CSV', function () {
    $component = Livewire::test(OcTable::class)->call('sortTable', 'name')->call('sortTable', 'name');
    [, $query, $columns] = $component->instance()->buildTableExport(ExportFormat::Csv);

    $path = tempnam(sys_get_temp_dir(), 'oc').'.csv';
    (new CsvExporter)->writeTo($path, $query, $columns);

    $lines = array_slice(array_filter(explode("\n", (string) file_get_contents($path))), 1);
    @unlink($path);

    $cities = array_map(fn (string $line): string => str_getcsv($line)[1], $lines);
    $expected = OcPerson::query()->orderBy('name', 'desc')->orderBy('id', 'desc')->pluck('city')->all();

    expect($cities)->toHaveCount(OC_ROWS)->toBe($expected);
});

it('exports a sorted table whole, once, and in order — Excel', function () {
    if (! ExcelExporter::isAvailable()) {
        $this->markTestSkipped('OpenSpout is not installed.');
    }

    $component = Livewire::test(OcTable::class)->call('sortTable', 'name');
    [, $query, $columns] = $component->instance()->buildTableExport(ExportFormat::Excel);

    $path = tempnam(sys_get_temp_dir(), 'oc').'.xlsx';
    (new ExcelExporter)->writeTo($path, $query, $columns);

    $reader = new Reader;
    $reader->open($path);
    $cities = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $cities[] = (string) $row->getCells()[1]->getValue();
        }
    }

    $reader->close();
    @unlink($path);

    $expected = OcPerson::query()->orderBy('name')->orderBy('id')->pluck('city')->all();

    expect(array_slice($cities, 1))->toHaveCount(OC_ROWS)->toBe($expected);
});

it('walks an all-matching selection once per row while the callback writes', function () {
    $component = Livewire::test(OcTable::class)
        ->call('sortTable', 'name')
        ->set('tableState.selection.mode', 'all');

    $expected = ocExpectedOrder();
    $seen = [];

    $component->instance()->eachSelectedRecord(function (OcPerson $person) use (&$seen): void {
        $seen[] = (string) $person->getKey();
        // A bulk action that changes the very column the table sorts by.
        DB::table('oc_people')->where('id', $person->getKey())->update(['name' => 'zzz']);
    }, 400);

    expect($seen)->toBe($expected);
});

it('chunks the table query in its order through Table::chunk()', function () {
    $table = Table::make()->model(OcPerson::class)->query(OcPerson::query()->orderBy('name')->orderBy('id'));
    $seen = [];

    $table->chunk(1000, function ($records) use (&$seen): void {
        foreach ($records as $record) {
            $seen[] = (string) $record->getKey();
        }
    });

    expect($seen)->toBe(ocExpectedOrder());
});
