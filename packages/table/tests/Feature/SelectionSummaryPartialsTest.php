<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Tests\Support\PartialEquivalence;

/**
 * A selection tick answered with the footer alone.
 *
 * The browser commits a selection only on a table that shows totals, because
 * the footer is the one thing the server draws from it: the scope toggle grows a
 * "selection" option, and the selection's own totals move. Everything else — the
 * checkbox, the tint, the bulk bar — is drawn in the browser. The commit used to
 * be answered with the whole component, every row of it, to move one footer.
 *
 * Every test here ends the same way: the page the browser holds after the answer
 * is the page a full render of the new state draws ({@see PartialEquivalence}).
 */
class SspRow extends Model
{
    protected $table = 'ssp_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class SspHost extends Component
{
    use WithTable;

    public bool $partials = true;

    public bool $summaries = true;

    public bool $stacked = false;

    public bool $locked = false;

    public function mount(bool $partials = true, bool $summaries = true, bool $stacked = false, bool $locked = false): void
    {
        $this->partials = $partials;
        $this->summaries = $summaries;
        $this->stacked = $stacked;
        $this->locked = $locked;
    }

    public function table(Table $table): Table
    {
        $amount = TextColumn::make('amount');

        if ($this->summaries) {
            $amount->summarizeSum()->summarizeCount();
        }

        $table->model(SspRow::class)
            ->columns([TextColumn::make('name')->searchable(), $amount])
            ->selectable()
            ->bulkActions([BulkAction::make('mark')->action(fn () => null)])
            ->perPage(10)
            ->rowPartials($this->partials);

        if ($this->locked) {
            $table->rowInactive(fn ($record): bool => $record->name === 'Row 2', fn ($state) => $state->selectable(false));
        }

        return $this->stacked ? $table->stackedOnMobile() : $table;
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

    Schema::create('ssp_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->integer('amount')->default(0);
    });

    foreach (range(1, 14) as $i) {
        SspRow::create(['name' => 'Row '.$i, 'amount' => $i * 10]);
    }
});

afterEach(fn () => Schema::dropIfExists('ssp_rows'));

it('answers a tick with the footer and leaves the page a full render would', function () {
    $page = PartialEquivalence::mount(SspHost::class)
        ->send(['tableState.selection.records' => ['1']]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->partialNames())->toBe(['summary'])
        // The scope toggle grows its selection option with the first tick.
        ->and($page->effects['wirePartials']['summary'])->toContain('summary-scope-selection');

    $page->assertMatchesFullRender();
});

it('moves the selection totals with every tick while the footer shows them', function () {
    $page = PartialEquivalence::mount(SspHost::class)
        ->send(['tableState.selection.records' => ['1']]);

    // The scope is a call; the ticks after it are commits.
    $page->send(calls: [['setSummaryScope', ['selection']]]);

    $page->send(['tableState.selection.records' => ['1', '3']]);

    expect($page->answeredWithPartials())->toBeTrue()
        // 10 + 30, the two selected rows — not the 1 050 of the whole set.
        ->and($page->effects['wirePartials']['summary'])->toContain('>40<');

    $page->assertMatchesFullRender();

    // Back to nothing selected: the footer falls back to the whole set and the
    // selection option leaves the toggle.
    $page->send(['tableState.selection.records' => []]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->effects['wirePartials']['summary'])->not->toContain('summary-scope-selection');

    $page->assertMatchesFullRender();
});

it('answers select-all-matching and select-only-page with the footer', function () {
    $page = PartialEquivalence::mount(SspHost::class)
        ->send(['tableState.selection.records' => ['1']]);
    $page->send(calls: [['setSummaryScope', ['selection']]]);

    // Every row the filter matches, minus one exclusion: 1050 - 20.
    $page->send(['tableState.selection.mode' => 'all', 'tableState.selection.records' => ['2']]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->effects['wirePartials']['summary'])->toContain('1030');

    $page->assertMatchesFullRender();

    $page->send(['tableState.selection.mode' => 'keys', 'tableState.selection.records' => ['1', '2']]);

    expect($page->answeredWithPartials())->toBeTrue();

    $page->assertMatchesFullRender();
});

it('answers with both footers where the table renders both', function () {
    $page = PartialEquivalence::mount(SspHost::class, ['stacked' => true])
        ->send(['tableState.selection.records' => ['1']]);

    expect($page->partialNames())->toBe(['summary', 'summary-mobile']);

    $page->assertMatchesFullRender();
});

it('renders in full when the same request wrote anything else', function () {
    // A search typed while a tick's commit was pending rides the same request.
    // The footer covers the tick and not the search.
    $page = PartialEquivalence::mount(SspHost::class)
        ->send(['tableState.selection.records' => ['1'], 'tableState.search' => 'Row 1']);

    expect($page->effects)->toHaveKey('html')
        ->and($page->effects['wirePartials'] ?? null)->toBeNull();

    $page->assertMatchesFullRender();
});

it('renders in full when the same request called something that queued nothing', function () {
    // A bulk action clicked before the tick's commit went out: the commit is
    // covered, the call is not, and the call's answer needs the view. It used to
    // come back with neither the view nor the footer.
    $page = PartialEquivalence::mount(SspHost::class)
        ->send(['tableState.selection.records' => ['1']], [['$commit'], ['setSummaryScope', ['selection']]]);

    expect($page->effects)->toHaveKey('html')
        ->and($page->effects['wirePartials'] ?? null)->toBeNull()
        ->and($page->page)->toContain('summary-scope-selection');

    $page->assertMatchesFullRender();
});

it('takes a locked row back out and says so through the snapshot', function () {
    // The entangle hands the corrected list back to the browser from the
    // snapshot, which an answer without html still carries.
    $page = PartialEquivalence::mount(SspHost::class, ['locked' => true])
        ->send(['tableState.selection.records' => ['1', '2']]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->snapshot['data']['tableState'][0]['selection'][0]['records'][0])->toBe(['1']);

    $page->assertMatchesFullRender();
});

it('leaves a table without row partials to the full render', function () {
    $page = PartialEquivalence::mount(SspHost::class, ['partials' => false])
        ->send(['tableState.selection.records' => ['1']]);

    expect($page->effects)->toHaveKey('html')
        ->and($page->effects['wirePartials'] ?? null)->toBeNull();
});

it('leaves a table without totals to the full render', function () {
    // Nothing it draws moves with the selection, and its ticks never commit;
    // the select-all-matching escalation that does is not this change's.
    $page = PartialEquivalence::mount(SspHost::class, ['summaries' => false])
        ->send(['tableState.selection.mode' => 'all', 'tableState.selection.records' => []]);

    expect($page->effects)->toHaveKey('html')
        ->and($page->effects['wirePartials'] ?? null)->toBeNull();
});
