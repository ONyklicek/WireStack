<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/**
 * A request the table answers with nothing stays nothing when it was aimed at
 * the data region.
 *
 * An editable cell sits inside the data-region island, so the browser aims its
 * calls there — and Livewire renders the island a call was aimed at, whatever
 * the call decided. A cell validated without saving, and a write the table
 * refused, both skip the render ("nothing was written, so nothing the table
 * shows moved"), and both still came back with the whole data region: on a
 * 25-row editable grid 170 views and 665 KB for one refused value.
 */
class SrsRow extends Model
{
    protected $table = 'srs_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class SrsHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table->model(SrsRow::class)->columns([
            TextColumn::make('name')->sortable(),
            TextInputColumn::make('code')->rules(['nullable', 'max:3']),
            TextInputColumn::make('locked')->readonly(),
        ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

    Schema::create('srs_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('code')->nullable();
        $t->string('locked')->nullable();
    });

    SrsRow::create(['id' => 1, 'name' => 'First', 'code' => 'AB', 'locked' => 'x']);
    SrsRow::create(['id' => 2, 'name' => 'Second', 'code' => 'CD', 'locked' => 'y']);
});

afterEach(fn () => Schema::dropIfExists('srs_rows'));

/**
 * The calls a cell sends from inside the data region.
 *
 * @param  list<array{0: string, 1: array<int, mixed>}>  $calls
 * @return array<string, mixed>
 */
function srsCalls(array $calls): array
{
    $snapshot = Livewire::test(SrsHost::class)->snapshot;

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

it('answers a cell validated without saving with its verdict only', function () {
    $effects = srsCalls([['validateTableCell', ['1', 'code', 'TOO-LONG']]]);

    expect($effects['returns'][0]['valid'])->toBeFalse()
        ->and($effects)->not->toHaveKey('islandFragments')
        ->and($effects)->not->toHaveKey('html');
});

it('answers a refused write with the refusal only', function (string $column, string $value) {
    $effects = srsCalls([['updateTableCell', ['1', $column, $value, null]]]);

    expect($effects['returns'][0]['success'] ?? null)->toBeFalse()
        ->and($effects)->not->toHaveKey('islandFragments')
        ->and(SrsRow::find(1)->{$column})->toBe($column === 'code' ? 'AB' : 'x');
})->with([
    'invalid' => ['code', 'TOO-LONG'],
    'read-only' => ['locked', 'z'],
]);

it('still renders the region for a write that landed', function () {
    $effects = srsCalls([['updateTableCell', ['1', 'code', 'XY', null]]]);

    expect(implode('', $effects['islandFragments'] ?? []))->toContain('XY');
});

it('still renders the region when another call in the request needs it', function () {
    $effects = srsCalls([
        ['validateTableCell', ['1', 'code', 'TOO-LONG']],
        ['sortTable', ['name']],
    ]);

    expect(implode('', $effects['islandFragments'] ?? []))->toContain('Second');
});

it('still renders the region when the page changes after the skip', function () {
    // The blur that validates is queued before the click on the next page.
    $effects = srsCalls([
        ['validateTableCell', ['1', 'code', 'TOO-LONG']],
        ['gotoPage', [1, 'page']],
    ]);

    expect(implode('', $effects['islandFragments'] ?? []))->toContain('First');
});
