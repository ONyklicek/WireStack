<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Filters\SelectFilter;
use NyonCode\WireTable\Table;

/*
 * "All matching" is defined by the filters. Every path that changes them —
 * not only a control writing the state — has to drop the selection back to
 * explicit keys, or a bulk action meant for 3 rows runs on the 300 a cleared
 * filter now matches.
 */
class SsrRow extends Model
{
    protected $table = 'ssr_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class SsrHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(SsrRow::class)
            ->selectable()
            ->searchable()
            ->filters([SelectFilter::make('status')->options(['open' => 'Open', 'done' => 'Done'])])
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('status')->filterable(),
            ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    Schema::create('ssr_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('status');
    });

    SsrRow::insert([
        ['id' => 1, 'name' => 'a', 'status' => 'open'],
        ['id' => 2, 'name' => 'b', 'status' => 'done'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('ssr_rows');
});

function ssrAllSelected(): Testable
{
    return Livewire::test(SsrHost::class)
        ->set('tableState.filters.status', 'open')
        ->set('tableState.columnFilters.status', 'open')
        ->set('tableState.selection.mode', 'all')
        ->assertSet('tableState.selection.mode', 'all');
}

it('drops an all-matching selection when the filters change from a method', function (string $method, array $args) {
    ssrAllSelected()
        ->call($method, ...$args)
        ->assertSet('tableState.selection.mode', 'keys')
        ->assertSet('tableState.selection.records', []);
})->with([
    'reset all' => ['resetTableFilters', []],
    'remove a panel filter' => ['removeTableFilter', ['status']],
    'remove a column filter' => ['removeColumnFilter', ['status']],
    'filter by a cell' => ['filterByCellValue', ['2', 'status']],
]);

it('keeps an explicit selection when the filters change', function () {
    Livewire::test(SsrHost::class)
        ->set('tableState.selection.records', ['1'])
        ->call('resetTableFilters')
        ->assertSet('tableState.selection.mode', 'keys')
        ->assertSet('tableState.selection.records', ['1']);
});
