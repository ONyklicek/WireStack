<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\CheckboxColumn;
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Columns\ToggleColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Support\TableGestures;
use NyonCode\WireTable\Table;

/**
 * A `rowPartials()` write answers with its row even when it was aimed at the
 * data region.
 *
 * Every editable cell sits inside the data-region island and aims its calls
 * there. Livewire renders the island a call was aimed at whatever the call
 * decided, so a write answered by row partials used to come back with the row
 * AND the whole region — unless the browser had first taken the island off the
 * call, which only the cell's own script knew to do. The server now declines the
 * island itself once the row is queued, and keeps it where the row cannot answer:
 * a write that took the record off the page.
 */
class RpiRow extends Model
{
    protected $table = 'rpi_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class RpiHost extends Component
{
    use WithTable;

    public bool $partials = true;

    public bool $groupedByEditable = false;

    public bool $grid = false;

    public function mount(bool $partials = true, bool $groupedByEditable = false, bool $grid = false): void
    {
        $this->partials = $partials;
        $this->groupedByEditable = $groupedByEditable;
        $this->grid = $grid;
    }

    public function table(Table $table): Table
    {
        $table->model(RpiRow::class)
            // The page holds open rows only, so a write closing one takes it off.
            ->modifyQueryUsing(fn ($query) => $query->where('status', '!=', 'closed'))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextInputColumn::make('name')->rules(['required', 'max:12']),
                TextInputColumn::make('amount')->numeric()->sortable()->summarizeSum(),
                SelectColumn::make('status')->options(['open' => 'Open', 'held' => 'Held', 'closed' => 'Closed']),
                ToggleColumn::make('flag'),
                CheckboxColumn::make('checked'),
            ])
            ->rowPartials($this->partials);

        if ($this->groupedByEditable) {
            $table->groupBy('name');
        }

        if ($this->grid) {
            $table->striped()->gestures(fn (TableGestures $gestures) => $gestures->keyboard());
        }

        return $table;
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

    Schema::create('rpi_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->integer('amount')->default(0);
        $t->string('status')->default('open');
        $t->boolean('flag')->default(false);
        $t->boolean('checked')->default(false);
    });

    foreach (range(1, 4) as $i) {
        RpiRow::create(['name' => 'Row '.$i, 'amount' => $i * 10]);
    }
});

afterEach(fn () => Schema::dropIfExists('rpi_rows'));

/**
 * The calls a cell sends from inside the data region, as the browser sends them.
 *
 * @param  list<array{0: string, 1: array<int, mixed>}>  $calls
 * @param  array<string, mixed>  $mount
 * @return array<string, mixed>
 */
function rpiCalls(array $calls, array $mount = []): array
{
    $snapshot = Livewire::test(RpiHost::class, $mount)->snapshot;

    $response = test()->withHeader('X-Livewire', 'true')->postJson(
        app('livewire')->getUpdateUri(),
        ['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [],
            'calls' => array_map(fn (array $call) => [
                'method' => $call[0],
                'params' => $call[1],
                'path' => '',
                'id' => (string) random_int(1, 99999),
                'metadata' => ['island' => ['name' => 'data-region', 'mode' => 'morph']],
            ], $calls),
        ]]],
    );

    $response->assertOk();

    return $response->json('components.0.effects');
}

it('answers a cell save aimed at the region with the row and the totals alone', function (string $column, mixed $value) {
    $effects = rpiCalls([['updateTableCell', ['2', $column, $value, null]]]);

    expect($effects['returns'][0]['success'])->toBeTrue()
        ->and($effects)->not->toHaveKey('islandFragments')
        ->and($effects)->not->toHaveKey('html')
        ->and(array_keys($effects['wirePartials']))->toEqualCanonicalizing(['row-2', 'summary']);
})->with([
    'text' => ['name', 'Edited'],
    'number' => ['amount', '99'],
    'select' => ['status', 'held'],
    'toggle' => ['flag', true],
    'checkbox' => ['checked', true],
]);

it('still answers with the region on a table that did not ask', function () {
    $effects = rpiCalls([['updateTableCell', ['2', 'name', 'Edited', null]]], ['partials' => false]);

    expect(implode('', $effects['islandFragments'] ?? []))->toContain('Edited')
        ->and($effects)->not->toHaveKey('wirePartials');
});

it('answers several saves in one request with each row', function () {
    $effects = rpiCalls([
        ['updateTableCell', ['1', 'name', 'One', null]],
        ['updateTableCell', ['3', 'name', 'Three', null]],
    ]);

    expect($effects)->not->toHaveKey('islandFragments')
        ->and($effects)->not->toHaveKey('html')
        ->and($effects['wirePartials'])->toHaveKeys(['row-1', 'row-3', 'summary'])
        ->and($effects['wirePartials']['row-1'])->toContain('One')
        ->and($effects['wirePartials']['row-3'])->toContain('Three');
});

it('renders the region when a save shares the request with a sort', function () {
    // The sort changes what the region shows, so the row cannot be the answer.
    $effects = rpiCalls([
        ['updateTableCell', ['1', 'name', 'One', null]],
        ['sortTable', ['amount']],
    ]);

    expect(implode('', $effects['islandFragments'] ?? []))->toContain('One');
});

it('renders the region when the save takes the record off the page', function () {
    // Closed rows are not on this table, so there is no row left to answer with:
    // the region renders as it would without row partials, and the row leaves.
    $effects = rpiCalls([['updateTableCell', ['2', 'status', 'closed', null]]]);
    $region = implode('', $effects['islandFragments'] ?? []);

    expect($effects['returns'][0]['success'])->toBeTrue()
        ->and($effects)->not->toHaveKey('wirePartials')
        ->and($effects)->not->toHaveKey('html')
        ->and($region)->toContain('Row 1')
        ->and($region)->not->toContain('Row 2');
});

it('answers a save that moves the row under the sort with the row, in place', function () {
    // Sorted by amount, row 1 is first; 999 would put it last. The answer is still
    // the row, which the browser morphs into the anchor where it already stands.
    $snapshot = Livewire::test(RpiHost::class)->call('sortTable', 'amount')->snapshot;

    $response = test()->withHeader('X-Livewire', 'true')->postJson(
        app('livewire')->getUpdateUri(),
        ['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [],
            'calls' => [[
                'method' => 'updateTableCell',
                'params' => ['1', 'amount', '999', null],
                'path' => '',
                'id' => '1',
                'metadata' => ['island' => ['name' => 'data-region', 'mode' => 'morph']],
            ]],
        ]]],
    );

    $effects = $response->assertOk()->json('components.0.effects');

    expect($effects)->not->toHaveKey('islandFragments')
        ->and($effects['wirePartials'])->toHaveKeys(['row-1', 'summary'])
        ->and($effects['wirePartials']['summary'])->toContain('1089');
});

it('answers a refused save with the refusal only', function () {
    $effects = rpiCalls([['updateTableCell', ['2', 'name', 'Far too long a name', null]]]);

    expect($effects['returns'][0]['success'])->toBeFalse()
        ->and($effects['returns'][0]['errors'] ?? [])->not->toBeEmpty()
        ->and($effects)->not->toHaveKey('islandFragments')
        ->and($effects)->not->toHaveKey('wirePartials')
        ->and($effects)->not->toHaveKey('html');
});

it('renders the region, not the component, when the save regroups the record', function () {
    $effects = rpiCalls([['updateTableCell', ['2', 'name', 'Row 1', null]]], ['groupedByEditable' => true]);

    expect($effects)->not->toHaveKey('wirePartials')
        ->and($effects)->not->toHaveKey('html')
        ->and($effects['islandFragments'] ?? [])->not->toBeEmpty();
});

it('keeps the place a moved row is drawn at: its stripe and the grid\'s tab stop', function () {
    // Sorted by amount, row 1 is drawn first. 999 sorts it last, but the browser
    // morphs the answer into the row's anchor at the top: the row must be drawn
    // as the first row still — unstriped, and the grid's one tab stop. The row
    // says where it is drawn, and the cell sends that with its write.
    $sorted = Livewire::test(RpiHost::class, ['grid' => true])->call('sortTable', 'amount');
    $snapshot = $sorted->snapshot;

    expect($sorted->html())->toContain('wire:partial="row-1" data-row-index="0"');

    $effects = test()->withHeader('X-Livewire', 'true')->postJson(
        app('livewire')->getUpdateUri(),
        ['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [],
            'calls' => [[
                'method' => 'updateTableCell',
                'params' => ['1', 'amount', '999', null, 0],
                'path' => '',
                'id' => '1',
                'metadata' => ['island' => ['name' => 'data-region', 'mode' => 'morph']],
            ]],
        ]]],
    )->assertOk()->json('components.0.effects');

    $row = $effects['wirePartials']['row-1'];

    expect($row)->toContain('tabindex="0"')
        ->and($row)->toContain(":tabindex=\"rowTabindex('1', 0)\"")
        ->and($row)->toContain('aria-rowindex="2"')
        ->and($row)->toContain('data-row-index="0"')
        ->and($row)->not->toContain('bg-gray-50/50');
});
