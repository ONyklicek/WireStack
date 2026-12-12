<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Support\PageShape;
use NyonCode\WireTable\Table;

/*
 * A row action that moves the page is answered with the page.
 *
 * A row's button sits in the `data-region` island, and Livewire answers a call
 * from inside an island with that island alone. The table wrapper outside it
 * carries the page's selectable keys and the matching count (`data-page-keys`,
 * `data-matching`) and draws the "select all N matching" strip from them, so a
 * delete — or a write that takes a row out of the filter — redrew the rows and
 * left those as they were: select-all-matching offered a count that was gone.
 * When the action changes the page's keys or the count, the answer is the full
 * render; when it changes a row's contents only, the island answer stays.
 */
class RampRow extends Model
{
    protected $table = 'ramp_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class RampHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->query(RampRow::query()->where('archived', false))
            ->columns([TextColumn::make('name')])
            ->defaultSort('id')
            ->perPage(2)
            ->selectable()
            ->actions([
                Action::make('remove')->label('Remove')->action(fn (RampRow $record) => $record->delete()),
                Action::make('archive')->label('Archive')->action(fn (RampRow $record) => $record->update(['archived' => true])),
                Action::make('rename')->label('Rename')->action(fn (RampRow $record) => $record->update(['name' => $record->name.'!'])),
                Action::make('refuse')->label('Refuse')->visible(fn () => false)->action(fn (RampRow $record) => $record->delete()),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

class RampPlainHost extends RampHost
{
    public function table(Table $table): Table
    {
        return parent::table($table)->selectable(false);
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

    Schema::create('ramp_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->boolean('archived')->default(false);
    });

    foreach (['First', 'Second', 'Third'] as $name) {
        RampRow::create(['name' => $name]);
    }
});

afterEach(fn () => Schema::dropIfExists('ramp_rows'));

/**
 * One call as the browser sends it from a row button inside the data region.
 *
 * @param  array<string, mixed>  $snapshot
 * @param  list<string>  $params
 * @return array<string, mixed>
 */
function rampClick(array $snapshot, string $method, array $params): array
{
    $response = test()->withHeader('X-Livewire', 'true')->postJson(
        app('livewire')->getUpdateUri(),
        ['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [],
            'calls' => [[
                'method' => $method,
                'params' => $params,
                'path' => '',
                'id' => (string) random_int(1, 99999),
                'metadata' => ['island' => ['name' => 'data-region', 'mode' => 'morph']],
            ]],
        ]]],
    );

    $response->assertOk();

    return $response->json('components.0.effects');
}

/**
 * The wrapper's page-shape attributes, as the markup carries them.
 *
 * @return array{keys: string, matching: string}
 */
function rampWrapperShape(string $html): array
{
    preg_match('/<[^>]*\bdata-selection-root\b[^>]*>/', $html, $tag);

    expect($tag)->not->toBeEmpty();

    preg_match('/data-page-keys="([^"]*)"/', $tag[0], $keys);
    preg_match('/data-matching="([^"]*)"/', $tag[0], $matching);

    return ['keys' => html_entity_decode($keys[1]), 'matching' => $matching[1]];
}

it('answers a delete that shifts the page with the full render', function () {
    $effects = rampClick(Livewire::test(RampHost::class)->snapshot, 'executeTableAction', ['1', 'remove']);

    // The same wrapper a fresh render of the table draws now.
    $fresh = rampWrapperShape(Livewire::test(RampHost::class)->html());

    expect($effects['html'] ?? null)->toBeString()
        ->and(rampWrapperShape($effects['html']))->toBe($fresh)
        ->and($fresh)->toBe(['keys' => '["2","3"]', 'matching' => '2']);
});

it('answers a write that takes the row out of the filter with the full render', function () {
    $effects = rampClick(Livewire::test(RampHost::class)->snapshot, 'executeTableAction', ['2', 'archive']);

    expect($effects['html'] ?? null)->toBeString()
        ->and(rampWrapperShape($effects['html']))->toBe(rampWrapperShape(Livewire::test(RampHost::class)->html()))
        ->and(rampWrapperShape($effects['html']))->toBe(['keys' => '["1","3"]', 'matching' => '2']);
});

it('keeps the island answer when the action changed a row and not the page', function () {
    $effects = rampClick(Livewire::test(RampHost::class)->snapshot, 'executeTableAction', ['1', 'rename']);

    expect($effects['html'] ?? null)->toBeNull()
        ->and(implode('', $effects['islandFragments'] ?? []))->toContain('First!');
});

it('keeps the island answer when the action did not run', function () {
    $effects = rampClick(Livewire::test(RampHost::class)->snapshot, 'executeTableAction', ['1', 'refuse']);

    expect($effects['html'] ?? null)->toBeNull()
        ->and(RampRow::count())->toBe(3);
});

it('spares a table that draws nothing of the page outside the region', function () {
    // Not selectable: no page keys around the island, so the delete keeps the
    // island answer, and the page is not read before the action.
    $effects = rampClick(Livewire::test(RampPlainHost::class)->snapshot, 'executeTableAction', ['1', 'remove']);

    expect($effects['html'] ?? null)->toBeNull()
        ->and(implode('', $effects['islandFragments'] ?? []))->not->toContain('First');
});

it('changes with the keys and with the place of the page', function () {
    $items = [['id' => 1], ['id' => 2]];

    $shape = PageShape::of(['1', '2'], new LengthAwarePaginator($items, 5, 2, 1));

    expect(PageShape::of(['1', '2'], new LengthAwarePaginator($items, 5, 2, 1)))->toBe($shape)
        ->and(PageShape::of(['1', '3'], new LengthAwarePaginator($items, 5, 2, 1)))->not->toBe($shape)
        ->and(PageShape::of(['1', '2'], new LengthAwarePaginator($items, 4, 2, 1)))->not->toBe($shape)
        // Simple and cursor paging: whether there is more is part of the place.
        ->and(PageShape::of(['1'], new Paginator([['id' => 1], ['id' => 2]], 1)))
        ->not->toBe(PageShape::of(['1'], new Paginator([['id' => 1]], 1)))
        ->and(PageShape::of(['1'], new CursorPaginator([['id' => 1], ['id' => 2]], 1, null, ['parameters' => ['id']])))
        ->not->toBe(PageShape::of(['1'], new CursorPaginator([['id' => 1]], 1, new Cursor(['id' => 0]), ['parameters' => ['id']])))
        // Unpaginated: the count of the page, locked rows included.
        ->and(PageShape::of(['1'], collect([1, 2])))->not->toBe(PageShape::of(['1'], collect([1])))
        ->and(PageShape::of(['1'], (fn () => yield 1)()))->toBeString();
});
