<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Services\WriteGeneration;
use NyonCode\WireTable\Table;

/*
 * A table with cacheQuery() serves a paginated *slice*, and the slice is shaped
 * by state the SQL never sees (perPage and the page are applied inside the
 * cache callback) or that a caller-supplied key cannot know about (sort,
 * search, filters). Miss any of them in the key and the table freezes for the
 * whole TTL: the per-page select does nothing until you happen to change page,
 * which shifts the key and finally forces a real query.
 */
class PpPost extends Model
{
    protected $table = 'pp_posts';

    protected $guarded = [];
}

class PpComponent extends Component
{
    use WithTable;

    public ?string $cacheKey = null;

    public bool $cached = false;

    public bool $poll = false;

    public bool $paginate = true;

    public bool $editable = false;

    public bool $cursor = false;

    /** Test probe: the poll skip decision is protected on the trait. */
    public function pollWouldSkipRender(): bool
    {
        return $this->shouldSkipPollRender();
    }

    public function table(Table $table): Table
    {
        $t = $table
            ->model(PpPost::class)
            ->paginated($this->paginate)
            ->perPage(2)
            ->perPageOptions([2, 5, 10])
            ->columns([$this->editable
                ? TextInputColumn::make('title')->sortable()->searchable()
                : TextColumn::make('title')->sortable()->searchable()]);

        if ($this->cursor) {
            $t->cursorPagination();
        }

        if ($this->cached) {
            $t->cacheQuery(600, $this->cacheKey);
        }

        if ($this->poll) {
            $t->poll('2s')->pollChangeDetection();
        }

        return $t;
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    config()->set('cache.default', 'array');

    Schema::create('pp_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->timestamps();
    });

    for ($i = 1; $i <= 6; $i++) {
        PpPost::create(['id' => $i, 'title' => 'T'.$i]);
    }
});

afterEach(function () {
    Schema::dropIfExists('pp_posts');
});

it('applies a per-page change on the same request', function () {
    $c = Livewire::test(PpComponent::class);

    expect($c->instance()->getTableRecords()->count())->toBe(2);

    $c->set('tableState.pagination.perPage', 5);

    expect($c->instance()->getTableRecords()->count())->toBe(5);
});

it('applies a per-page change immediately on a cached table', function () {
    $c = Livewire::test(PpComponent::class, ['cached' => true]);

    expect($c->instance()->getTableRecords()->count())->toBe(2);

    $c->set('tableState.pagination.perPage', 5);

    expect($c->instance()->getTableRecords()->count())->toBe(5);
});

it('applies a per-page change immediately under a caller-supplied cache key', function () {
    $c = Livewire::test(PpComponent::class, ['cached' => true, 'cacheKey' => 'posts-report']);

    expect($c->instance()->getTableRecords()->count())->toBe(2);

    $c->set('tableState.pagination.perPage', 5);

    expect($c->instance()->getTableRecords()->count())->toBe(5);
});

it('keeps sort and search live under a caller-supplied cache key', function () {
    $c = Livewire::test(PpComponent::class, ['cached' => true, 'cacheKey' => 'posts-report']);

    expect($c->instance()->getTableRecords()->first()->title)->toBe('T1');

    $c->set('tableState.sort.column', 'title')->set('tableState.sort.direction', 'desc');
    expect($c->instance()->getTableRecords()->first()->title)->toBe('T6');

    $c->set('tableState.search', 'T6');
    expect($c->instance()->getTableRecords()->total())->toBe(1);
});

it('still caches: a second read of the same view does not re-query', function () {
    $c = Livewire::test(PpComponent::class, ['cached' => true, 'cacheKey' => 'posts-report']);

    expect($c->instance()->getTableRecords()->total())->toBe(6);

    // Row added behind the cache — the identical view must still serve the
    // cached payload, otherwise cacheQuery() would be doing nothing.
    PpPost::create(['id' => 7, 'title' => 'T7']);
    $c->call('$refresh');

    expect($c->instance()->getTableRecords()->total())->toBe(6);
});

it('caches an unpaginated table without a page in the key', function () {
    $c = Livewire::test(PpComponent::class, ['cached' => true, 'paginate' => false]);

    expect($c->instance()->getTableRecords())->toHaveCount(6);

    PpPost::create(['id' => 7, 'title' => 'T7']);
    $c->call('$refresh');

    expect($c->instance()->getTableRecords())->toHaveCount(6);
});

it('normalises the per-page value the select posts back to an int', function () {
    $c = Livewire::test(PpComponent::class);

    $c->set('tableState.pagination.perPage', '5');

    expect($c->instance()->tableState->get('pagination.perPage'))->toBe(5);
});

it('falls back to the configured page size when the client sends one that is not offered', function () {
    $c = Livewire::test(PpComponent::class);

    // A crafted payload asking for the whole table in one page.
    $c->set('tableState.pagination.perPage', 500000);
    expect($c->instance()->tableState->get('pagination.perPage'))->toBe(2);

    $c->set('tableState.pagination.perPage', 'all');
    expect($c->instance()->tableState->get('pagination.perPage'))->toBe(2);
});

it('does not let a poll in the same request swallow the render a per-page change needs', function () {
    $c = Livewire::test(PpComponent::class, ['poll' => true]);

    // Baseline checksum, so the next poll would otherwise report "unchanged".
    $c->call('refreshTable');
    expect($c->instance()->pollWouldSkipRender())->toBeTrue();

    // Livewire pools commits fired in the same tick: the user's select change
    // and a poll tick can land in one request.
    $c->set('tableState.pagination.perPage', 5);

    expect($c->instance()->pollWouldSkipRender())->toBeFalse()
        ->and($c->instance()->getTableRecords()->count())->toBe(5);
});

it('still skips the poll render when nothing changed at all', function () {
    $c = Livewire::test(PpComponent::class, ['poll' => true]);

    $c->call('refreshTable');

    expect($c->instance()->pollWouldSkipRender())->toBeTrue();
});

/*
 * Writing to a cached table.
 *
 * A cached slice cannot be found and deleted after a write: the namespace comes
 * from the SQL, so every filter, search term and sort a user ever opened has its
 * own entry and the writer knows none of them. So the key carries a generation
 * instead, and a write bumps it — the stale entries are not deleted, they stop
 * being addressed.
 *
 * Without this, cacheQuery() and writing were quietly incompatible: the edit
 * committed, the notification said so, and every user kept being served the
 * pre-write rows until the TTL ran out.
 */
it('serves fresh rows to everyone after an inline edit on a cached table', function () {
    $c = Livewire::test(PpComponent::class, ['cached' => true, 'editable' => true]);

    expect($c->instance()->getTableRecords()->first()->title)->toBe('T1');

    $c->call('updateTableCell', 1, 'title', 'Edited');

    // A second component is the point: it shares the cache store, not the
    // request. It is the "other user" the entry would otherwise be stale for.
    expect(Livewire::test(PpComponent::class, ['cached' => true, 'editable' => true])
        ->instance()->getTableRecords()->first()->title)->toBe('Edited');
});

it('serves fresh rows after an action writes to a cached table', function () {
    $c = Livewire::test(PpComponent::class, ['cached' => true]);

    expect($c->instance()->getTableRecords()->total())->toBe(6);

    PpPost::create(['id' => 7, 'title' => 'T7']);
    $c->call('invalidateTable');

    expect(Livewire::test(PpComponent::class, ['cached' => true])
        ->instance()->getTableRecords()->total())->toBe(7);
});

it('retires every cached view of the table, not only the one that was on screen', function () {
    // The write happens while a filter is applied; the unfiltered view was cached
    // under a different namespace entirely and must be retired too.
    $filtered = Livewire::test(PpComponent::class, ['cached' => true, 'editable' => true]);
    $filtered->set('tableState.search', 'T1');
    expect($filtered->instance()->getTableRecords()->total())->toBe(1);

    $all = Livewire::test(PpComponent::class, ['cached' => true, 'editable' => true]);
    expect($all->instance()->getTableRecords()->first()->title)->toBe('T1');

    $filtered->call('updateTableCell', 1, 'title', 'Renamed');

    expect(Livewire::test(PpComponent::class, ['cached' => true, 'editable' => true])
        ->instance()->getTableRecords()->first()->title)->toBe('Renamed');
});

it('does not resurrect pre-write rows when the counter is evicted', function () {
    // The counter is stored forever, but forever is not a promise a store under
    // memory pressure keeps — allkeys-lru evicts a key with no TTL like any
    // other. Falling back to a fixed number would hand every key back to a
    // namespace that may still hold slices cached before the first write, whose
    // own TTL has not run out: the counter is lost and stale rows come back.
    $c = Livewire::test(PpComponent::class, ['cached' => true, 'editable' => true]);
    expect($c->instance()->getTableRecords()->first()->title)->toBe('T1');

    $c->call('updateTableCell', 1, 'title', 'Renamed');

    // The store loses the counter, the cached slices survive.
    Cache::forget((fn () => $this->key(PpPost::class))->call(app(WriteGeneration::class)));

    expect(Livewire::test(PpComponent::class, ['cached' => true, 'editable' => true])
        ->instance()->getTableRecords()->first()->title)->toBe('Renamed');
});

it('records nothing for a table that neither caches nor polls', function () {
    // The write generation has exactly two readers — the cache key and poll
    // change detection — and moving it is a write to the shared cache store. A
    // table with neither has nobody to tell.
    $c = Livewire::test(PpComponent::class);

    // Compared against itself, not against 0: reading the counter seeds one when
    // the store has none, so "did not move" is the property, not "is zero".
    $before = app(WriteGeneration::class)->current(PpPost::class);

    $c->call('invalidateTable');

    expect(app(WriteGeneration::class)->current(PpPost::class))->toBe($before);
});

it('does not search a table that is not searchable, whatever the state says', function () {
    // A saved view from before the switch, or a client writing the entangled
    // state, would otherwise filter the rows with no box to see or clear it.
    config()->set('wire-table.defaults.searchable', false);
    $c = Livewire::test(PpComponent::class, ['paginate' => false]);

    $c->set('tableState.search', 'T3');

    expect($c->instance()->getTableRecords()->count())->toBe(6);
});

it('does not sort a table that is not sortable, whatever the state says', function () {
    config()->set('wire-table.defaults.sortable', false);
    $c = Livewire::test(PpComponent::class, ['paginate' => false]);

    $c->call('sortTable', 'title');
    expect($c->instance()->tableState->get('sort.column'))->toBe('');

    // Written around sortTable(), as a forged payload would.
    $c->set('tableState.sort.column', 'title');
    $c->set('tableState.sort.direction', 'desc');

    expect($c->instance()->getTableRecords()->pluck('title')->first())->toBe('T1');
});

it('still sorts and searches when the table allows it', function () {
    $c = Livewire::test(PpComponent::class, ['paginate' => false]);

    $c->call('sortTable', 'title');
    $c->call('sortTable', 'title');
    expect($c->instance()->getTableRecords()->pluck('title')->first())->toBe('T6');

    $c->set('tableState.search', 'T3');
    expect($c->instance()->getTableRecords()->count())->toBe(1);
});

it('caches each cursor page apart, by the cursor the table holds', function () {
    // The cursor lives in table state, not in the request; keying the cache by
    // a request parameter nobody sets served page one at every cursor.
    $c = Livewire::test(PpComponent::class, ['cached' => true, 'cursor' => true]);

    $first = $c->instance()->getTableRecords();
    expect(collect($first->items())->pluck('title')->all())->toBe(['T1', 'T2']);

    $c->call('setTableCursor', $first->nextCursor()->encode());

    expect(collect($c->instance()->getTableRecords()->items())->pluck('title')->all())->toBe(['T3', 'T4']);
});
