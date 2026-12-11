<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Filters\SelectFilter;
use NyonCode\WireTable\Services\ResultSetStats;
use NyonCode\WireTable\Table;

/**
 * The filtered set's COUNT and the footer's totals, read in one statement.
 *
 * A render of a paginated table with totals asked the database three times for
 * aggregates over the same rows: the paginator's COUNT, the footer's batch, and
 * "every matching row"'s own COUNT. These pin that the render asks once, that
 * every number on the page is the number the separate statements gave, and that
 * a filter, a search or a write is never answered from what was read before it.
 */
class RssRow extends Model
{
    protected $table = 'rss_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class RssHost extends Component
{
    use WithTable;

    public bool $summaries = true;

    public bool $grouped = false;

    public function mount(bool $summaries = true, bool $grouped = false): void
    {
        $this->summaries = $summaries;
        $this->grouped = $grouped;
    }

    public function table(Table $table): Table
    {
        $amount = TextColumn::make('amount');

        if ($this->summaries) {
            $amount->summarizeSum()->summarizeAvg();
        }

        return $table->model(RssRow::class)
            ->modifyQueryUsing(fn ($query) => $this->grouped ? $query->select('rss_rows.*')->groupBy('rss_rows.id') : $query)
            ->columns([TextColumn::make('name')->searchable(), TextColumn::make('kind'), $amount])
            ->filters([SelectFilter::make('kind')->options(['a' => 'A', 'b' => 'B'])])
            ->selectable()
            ->actions([Action::make('double')->action(fn (RssRow $record) => $record->update(['amount' => $record->amount * 2]))])
            ->perPage(5);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('rss_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('kind');
        $t->integer('amount')->default(0);
    });

    foreach (range(1, 12) as $i) {
        RssRow::create(['name' => "Row {$i}", 'kind' => $i % 3 === 0 ? 'b' : 'a', 'amount' => $i * 10]);
    }
});

afterEach(function () {
    Schema::dropIfExists('rss_rows');
});

/** @return array<int, string> Every aggregate statement the callback ran. */
function rssAggregates(Closure $run): array
{
    $statements = [];
    DB::listen(function ($query) use (&$statements) {
        if (str_contains(strtolower($query->sql), 'count(') || str_contains($query->sql, 'SUM(')) {
            // Read without identifier quotes: MySQL and MariaDB quote with
            // backticks, the rest with double quotes, and Laravel 12 leaves the
            // alias bare.
            $statements[] = str_replace(['`', '"'], '', $query->sql);
        }
    });

    $run();

    return $statements;
}

it('reads the COUNT and the totals of a render in one statement', function () {
    $statements = rssAggregates(fn () => Livewire::test(RssHost::class)
        ->assertSee('780')                      // sum of 10…120
        ->assertSee('of')
        ->assertSee('12'));

    $counts = array_filter($statements, fn (string $sql): bool => str_contains($sql, 'count(*) as aggregate'));
    $folded = array_filter($statements, fn (string $sql): bool => str_contains($sql, 'COUNT(*) as wt_rows') && str_contains($sql, 'SUM('));

    expect($counts)->toBe([])
        ->and($folded)->toHaveCount(1);
});

it('draws the same page as the separate statements did', function () {
    $component = Livewire::test(RssHost::class);
    $html = $component->html();

    // The same numbers, read the old way.
    $query = RssRow::query();
    expect($html)->toContain((string) $query->sum('amount'))
        ->and($component->instance()->getTableRecords()->total())->toBe(12)
        ->and($component->instance()->getTableRecords()->lastPage())->toBe(3)
        ->and($component->instance()->getMatchingRecordsCount())->toBe(12);
});

it('answers every matching row from the count the render read', function () {
    $component = Livewire::test(RssHost::class)->call('selectAllMatchingRecords');

    $statements = rssAggregates(function () use ($component) {
        $component->instance()->getTableProperty()->render();
        $component->instance()->getSelectedRecordsCount();
    });

    expect(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'count(*) as aggregate')))->toBe([])
        ->and($component->instance()->getSelectedRecordsCount())->toBe(12);
});

it('never answers a filter from the set read before it', function () {
    $component = Livewire::test(RssHost::class)->assertSee('780');

    $component->set('tableState.filters.kind.value', 'b');

    // 30 + 60 + 90 + 120
    $component->assertSee('300');
    expect($component->instance()->getTableRecords()->total())->toBe(4)
        ->and($component->instance()->getMatchingRecordsCount())->toBe(4);
});

it('never answers a search from the set read before it', function () {
    $component = Livewire::test(RssHost::class)->set('tableState.search', 'Row 1');

    // Row 1, Row 10, Row 11, Row 12
    expect($component->instance()->getTableRecords()->total())->toBe(4);
    $component->assertSee('340');
});

it('reads the totals again after a write', function () {
    $component = Livewire::test(RssHost::class)->assertSee('780');

    $first = RssRow::query()->orderBy('id')->first();
    $component->call('executeTableAction', (string) $first->getKey(), 'double');

    $component->assertSee('790');
});

it('counts a grouped query the way the paginator always has', function () {
    $statements = rssAggregates(fn () => Livewire::test(RssHost::class, ['grouped' => true]));

    // GROUP BY makes COUNT(*) beside the totals the number of groups' rows, not
    // the number of rows: the paginator counts on its own, the totals run apart.
    expect(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'wt_rows')))->toBe([])
        ->and(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'count(*) as aggregate')))->not->toBe([]);
});

it('reads no totals with the count of a table that shows none', function () {
    $statements = rssAggregates(fn () => Livewire::test(RssHost::class, ['summaries' => false]));

    expect(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'wt_rows')))->toBe([])
        ->and(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'count(*) as aggregate')))->toHaveCount(1);
});

it('leaves the totals out of a count nothing draws', function () {
    // Outside a render — a method reading the page before anything is drawn —
    // the COUNT runs alone, and the footer, if one is drawn later, reads its own.
    $component = Livewire::test(RssHost::class);
    $host = $component->instance();
    (fn () => $this->forgetResultSetStats())->call($host);
    (fn () => $this->drawsTableTotals = false)->call($host);
    (fn () => $this->cachedRecords = null)->call($host);

    $statements = rssAggregates(fn () => $host->getTableRecords());

    expect($statements)->toHaveCount(1)
        ->and($statements[0])->toContain('count(*) as aggregate');
});

it('forgets what it read when the query changes', function () {
    $stats = app(ResultSetStats::class);
    $columns = [TextColumn::make('amount')->summarizeSum()];

    expect($stats->total(RssRow::query(), $columns, true))->toBe(12)
        ->and($stats->aggregates(RssRow::query(), $columns)['amount'][0])->toEqual(780)
        ->and($stats->total(RssRow::query()->where('kind', 'b')))->toBe(4)
        ->and($stats->aggregates(RssRow::query()->where('kind', 'b'), $columns)['amount'][0])->toEqual(300);
});

it('keys by the rows, not by their order', function () {
    $stats = app(ResultSetStats::class);
    $stats->total(RssRow::query()->orderBy('name'));

    $statements = rssAggregates(fn () => $stats->total(RssRow::query()->orderByDesc('id')));

    expect($statements)->toBe([]);
});

it('reads the count and the totals together whichever is asked first', function () {
    $stats = app(ResultSetStats::class);
    $columns = [TextColumn::make('amount')->summarizeSum()];

    $statements = rssAggregates(function () use ($stats, $columns) {
        $stats->aggregates(RssRow::query(), $columns);
        $stats->total(RssRow::query(), $columns, true);
    });

    expect($statements)->toHaveCount(1)
        ->and($statements[0])->toContain('wt_rows');
});

it('forgets everything when asked', function () {
    $stats = app(ResultSetStats::class);
    $stats->total(RssRow::query());
    $stats->forget();

    expect(rssAggregates(fn () => $stats->total(RssRow::query())))->toHaveCount(1);
});

it('counts in one statement only where COUNT(*) is the paginator count', function (Closure $shape, bool $one) {
    expect(ResultSetStats::countsInOneStatement($shape(RssRow::query())))->toBe($one);
})->with([
    'plain' => [fn ($q) => $q, true],
    'filtered' => [fn ($q) => $q->where('kind', 'a'), true],
    'grouped' => [fn ($q) => $q->groupBy('kind'), false],
    'having' => [fn ($q) => $q->groupBy('kind')->havingRaw('count(*) > 1'), false],
    'distinct' => [fn ($q) => $q->distinct(), false],
    'limited' => [fn ($q) => $q->limit(3), false],
    'offset' => [fn ($q) => $q->offset(3), false],
    'union' => [fn ($q) => $q->union(RssRow::query()->toBase()), false],
]);
