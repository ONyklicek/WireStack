<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\MetricColumn;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/**
 * A rollup column sorts by the alias its subquery is selected under.
 *
 * `->counts('lines')->sortable()` is the documented pattern, and sorting by it
 * threw: the planner qualified every plain sort with the base table, so the
 * alias reached SQL as `sba_orders.lines_count`, a column that does not exist.
 */
class SbaOrder extends Model
{
    protected $table = 'sba_orders';

    protected $guarded = [];

    public $timestamps = false;

    public function lines(): HasMany
    {
        return $this->hasMany(SbaLine::class, 'order_id');
    }
}

class SbaLine extends Model
{
    protected $table = 'sba_lines';

    protected $guarded = [];

    public $timestamps = false;
}

class SbaHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table->model(SbaOrder::class)->columns([
            TextColumn::make('name'),
            MetricColumn::make('lines_count')->counts('lines')->sortable(),
            MetricColumn::make('lines_sum_amount')->sums('lines', 'amount')->sortable(),
        ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('sba_orders', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });
    Schema::create('sba_lines', function (Blueprint $t) {
        $t->id();
        $t->foreignId('order_id');
        $t->integer('amount');
    });

    // Two lines, none, three, one — and a tie on two lines, broken by key.
    foreach (['A' => [5, 5], 'B' => [], 'C' => [1, 1, 1], 'D' => [100], 'E' => [2, 2]] as $name => $amounts) {
        $order = SbaOrder::create(['name' => $name]);
        foreach ($amounts as $amount) {
            SbaLine::create(['order_id' => $order->id, 'amount' => $amount]);
        }
    }
});

afterEach(function () {
    Schema::dropIfExists('sba_lines');
    Schema::dropIfExists('sba_orders');
});

function sbaNames(string $html): array
{
    preg_match_all('/data-row-key="(\d+)"/', $html, $m);

    return array_map(fn ($id) => SbaOrder::find($id)->name, $m[1]);
}

it('sorts by a count column, ties broken by key', function () {
    $test = Livewire::test(SbaHost::class)->call('sortTable', 'lines_count');

    expect(sbaNames($test->html()))->toBe(['B', 'D', 'A', 'E', 'C']);

    $test->call('sortTable', 'lines_count');

    // The key tie-break follows the direction.
    expect(sbaNames($test->html()))->toBe(['C', 'E', 'A', 'D', 'B']);
});

it('sorts by a sum column', function () {
    $test = Livewire::test(SbaHost::class)->call('sortTable', 'lines_sum_amount');

    // B has no lines: SUM is NULL, which sorts first ascending on SQLite and
    // MySQL, and last on PostgreSQL. Where it lands is the engine's call.
    $expected = DB::connection()->getDriverName() === 'pgsql'
        ? ['C', 'E', 'A', 'D', 'B']
        : ['B', 'C', 'E', 'A', 'D'];

    expect(sbaNames($test->html()))->toBe($expected);
});

it('orders by the bare alias on every engine', function () {
    $component = Livewire::test(SbaHost::class)->call('sortTable', 'lines_count')->instance();
    $query = (fn () => $this->buildTableQuery())->call($component)->toBase();

    // Each grammar named, so the assertion does not depend on which engine
    // the suite happens to run on.
    $sqlite = (new SQLiteGrammar(DB::connection()))->compileSelect($query);

    expect($sqlite)->toContain('order by "lines_count" asc')
        ->and((new MySqlGrammar(DB::connection()))->compileSelect($query))->toContain('order by `lines_count` asc')
        ->and((new PostgresGrammar(DB::connection()))->compileSelect($query))->toContain('order by "lines_count" asc')
        ->and($sqlite)->not->toContain('"sba_orders"."lines_count"');
});
