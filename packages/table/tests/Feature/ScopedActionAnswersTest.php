<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Tests\Support\PartialEquivalence;

/**
 * A row action, a row's modal submit and a bulk action, answered with the rows
 * they acted on.
 *
 * With row partials on, an action that changes the records it names and
 * nothing else answers with those rows, what they move (cards, group
 * subtotals, the totals) and the modal it closed — and every answer here ends
 * the same way: the page the browser holds afterwards is the page a full
 * render of the new state draws ({@see PartialEquivalence}). Where an action
 * moved anything else — a row arrived or left, the order or the total moved,
 * the action changed a filter or a property of the page — the answer is the
 * full render, as without the flag.
 */
class SaaRow extends Model
{
    protected $table = 'saa_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class SaaHost extends Component
{
    use WithTable;

    public bool $partials = true;

    public bool $summaries = true;

    public bool $stacked = false;

    public bool $grouped = false;

    public bool $subRows = false;

    public string $note = '';

    public function mount(bool $partials = true, bool $summaries = true, bool $stacked = false, bool $grouped = false, bool $subRows = false): void
    {
        $this->partials = $partials;
        $this->summaries = $summaries;
        $this->stacked = $stacked;
        $this->grouped = $grouped;
        $this->subRows = $subRows;
    }

    public function table(Table $table): Table
    {
        $amount = TextColumn::make('amount')->sortable();

        if ($this->summaries) {
            $amount->summarizeSum();
        }

        $table->model(SaaRow::class)
            ->columns([TextColumn::make('name')->searchable(), TextColumn::make('kind'), $amount])
            ->selectable()
            ->actions([
                Action::make('bump')->action(fn (SaaRow $record) => $record->increment('amount')),
                Action::make('rename')
                    ->form(fn () => [TextInput::make('name')->required()])
                    ->action(fn (SaaRow $record, array $data) => $record->update(['name' => $data['name']])),
                Action::make('drop')->action(fn (SaaRow $record) => $record->delete()),
                Action::make('jump')->action(fn (SaaRow $record) => $record->update(['amount' => 9999])),
                Action::make('regroup')->action(fn (SaaRow $record) => $record->update(['kind' => $record->kind === 'a' ? 'b' : 'a'])),
                Action::make('search')->action(fn (SaaRow $record, $component) => $component->tableState->set('search', 'Row 1')),
                Action::make('note')->action(fn (SaaRow $record, $component) => $component->note = 'noted'),
                Action::make('nothing')->action(fn () => null),
                Action::make('chain')->action(fn (SaaRow $record, $component) => $component->executeTableAction('3', 'bump')),
            ])
            ->bulkActions([
                BulkAction::make('bumpAll')->action(fn ($records) => $records->each->increment('amount')),
                BulkAction::make('confirmBump')->requiresConfirmation()->action(fn ($records) => $records->each->increment('amount')),
                BulkAction::make('bumpAndClear')->deselectRecordsAfterCompletion()->action(fn ($records) => $records->each->increment('amount')),
            ])
            ->headerActions([
                HeaderAction::make('bumpFirst')->action(fn () => SaaRow::query()->orderBy('id')->first()->increment('amount')),
                HeaderAction::make('confirmFirst')->requiresConfirmation()->action(fn () => SaaRow::query()->orderBy('id')->first()->increment('amount')),
            ])
            ->perPage(5)
            ->defaultSort('id')
            ->rowPartials($this->partials);

        if ($this->grouped) {
            $table->groupBy('kind');
        }

        // Only a row worth 1000 or more opens: the page draws the expander
        // column while any of its rows does.
        if ($this->subRows) {
            $table->subRowView('saa-sub')->subRowsVisible(fn (SaaRow $record) => $record->amount >= 1000);
        }

        return $this->stacked ? $table->stackedOnMobile() : $table;
    }

    public function render()
    {
        return view('saa-host', ['table' => $this->getTableProperty(), 'note' => $this->note]);
    }
}

/** A host drawing the table through a view of its own, without the modal island. */
class SaaBareHost extends SaaHost
{
    public function getTableView(): string
    {
        return 'saa-bare';
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

    // The host draws a property of its own beside the table, as a page would.
    $views = sys_get_temp_dir().'/saa-views';
    @mkdir($views);
    file_put_contents($views.'/saa-host.blade.php', '<div><p data-note>{{ $note }}</p>{!! $table !!}</div>');
    file_put_contents($views.'/saa-sub.blade.php', '<div>sub</div>');
    file_put_contents($views.'/saa-bare.blade.php', '<div data-bare></div>');
    app('view')->addLocation($views);

    Schema::create('saa_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('kind');
        $t->integer('amount')->default(0);
    });

    foreach (range(1, 12) as $i) {
        SaaRow::create(['name' => "Row {$i}", 'kind' => $i <= 2 ? 'a' : 'b', 'amount' => $i * 10]);
    }
});

afterEach(function () {
    Schema::dropIfExists('saa_rows');
});

/** A row's button sits in the data region, and aims its call there. */
function saaRowCall(string $method, array $params): array
{
    return [$method, $params, ['island' => ['name' => 'data-region', 'mode' => 'morph']]];
}

it('answers a row action with its row and the totals', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [saaRowCall('executeTableAction', ['2', 'bump'])]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->partialNames())->toBe(['row-2', 'summary'])
        ->and($page->islandNames())->toBe([])
        ->and($page->effects['wirePartials']['row-2'])->toContain('>21<')
        // 780 + 1
        ->and($page->effects['wirePartials']['summary'])->toContain('781');

    $page->assertMatchesFullRender();
});

it('answers a row action with its row alone on a table without totals', function () {
    $page = PartialEquivalence::mount(SaaHost::class, ['summaries' => false])
        ->send(calls: [saaRowCall('executeTableAction', ['3', 'bump'])]);

    expect($page->partialNames())->toBe(['row-3']);

    $page->assertMatchesFullRender();
});

it('answers a row action with its card and both footers on a stacked table', function () {
    $page = PartialEquivalence::mount(SaaHost::class, ['stacked' => true])
        ->send(calls: [saaRowCall('executeTableAction', ['1', 'bump'])]);

    expect($page->partialNames())->toEqualCanonicalizing(['row-1', 'card-1', 'summary', 'summary-mobile']);

    $page->assertMatchesFullRender();
});

it('answers a row action on a grouped table with the row and its group subtotal', function () {
    $page = PartialEquivalence::mount(SaaHost::class, ['grouped' => true])
        ->send(calls: [saaRowCall('executeTableAction', ['1', 'bump'])]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->partialNames())->toContain('row-1');

    $page->assertMatchesFullRender();
});

it('answers a modal submit with the row, the totals and the closed modal', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [['openActionModal', ['4', 'rename'], ['island' => ['name' => 'action-modals', 'mode' => 'morph']]]]);

    expect($page->islandNames())->toBe(['action-modals']);

    $page->send(['tableState.modal.actions.0.data.name' => 'Renamed'], [['submitActionModal']]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->partialNames())->toBe(['row-4', 'summary'])
        ->and($page->islandNames())->toBe(['action-modals'])
        ->and($page->effects['wirePartials']['row-4'])->toContain('Renamed')
        ->and(SaaRow::find(4)->name)->toBe('Renamed');

    $page->assertMatchesFullRender();
});

it('renders a modal submit the form refuses, as it always did', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [['openActionModal', ['4', 'rename'], ['island' => ['name' => 'action-modals', 'mode' => 'morph']]]]);

    $page->send(['tableState.modal.actions.0.data.name' => ''], [['submitActionModal']]);

    expect($page->answeredWithPartials())->toBeFalse()
        ->and(SaaRow::find(4)->name)->toBe('Row 4');
});

it('answers a bulk action with the selected rows and the totals', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(['tableState.selection.records' => ['1', '3']], [['executeBulkAction', ['bumpAll']]]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->partialNames())->toEqualCanonicalizing(['row-1', 'row-3', 'summary'])
        ->and($page->effects['wirePartials']['summary'])->toContain('782');

    $page->assertMatchesFullRender();
});

it('answers a bulk action that clears the selection with those rows', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(['tableState.selection.records' => ['2', '5']], [['executeBulkAction', ['bumpAndClear']]]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->snapshot['data']['tableState'][0]['selection'][0]['records'][0])->toBe([]);

    $page->assertMatchesFullRender();
});

it('answers a confirmed bulk action with the rows and the closed modal', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(['tableState.selection.records' => ['1', '2']], [['openBulkActionModal', ['confirmBump']]]);

    $page->send(calls: [['submitActionModal']]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->partialNames())->toEqualCanonicalizing(['row-1', 'row-2', 'summary'])
        ->and($page->islandNames())->toBe(['action-modals']);

    $page->assertMatchesFullRender();
});

it('answers a bulk action over every matching row with this page and the totals', function () {
    // Twelve rows, five a page: the seven beyond it change too, and the totals
    // are what shows it.
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(['tableState.selection.mode' => 'all', 'tableState.selection.records' => ['3']], [['executeBulkAction', ['bumpAll']]]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->partialNames())->toEqualCanonicalizing(['row-1', 'row-2', 'row-4', 'row-5', 'summary'])
        // 780 + 11
        ->and($page->effects['wirePartials']['summary'])->toContain('791');

    $page->assertMatchesFullRender();
});

it('renders when the action moved the page', function (string $action) {
    // Sent as the context menu and the keyboard send it: aimed at nothing.
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [['executeTableAction', ['2', $action]]]);

    expect($page->answeredWithPartials())->toBeFalse()
        ->and($page->effects)->toHaveKey('html');

    $page->assertMatchesFullRender();
})->with([
    'a row left the page, and the total moved' => 'drop',
    'a state the page draws changed' => 'search',
    'a property the page draws changed' => 'note',
]);

it('answers a moved page with the data region when the button aimed there, as without the flag', function () {
    $scoped = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [saaRowCall('executeTableAction', ['2', 'drop'])]);

    SaaRow::query()->delete();
    foreach (range(1, 12) as $i) {
        SaaRow::create(['name' => "Row {$i}", 'kind' => $i <= 2 ? 'a' : 'b', 'amount' => $i * 10]);
    }

    $plain = PartialEquivalence::mount(SaaHost::class, ['partials' => false])
        ->send(calls: [saaRowCall('executeTableAction', ['2', 'drop'])]);

    expect($scoped->answeredWithPartials())->toBeFalse()
        ->and($scoped->islandNames())->toBe(['data-region'])
        ->and($plain->islandNames())->toBe(['data-region']);
});

it('renders when the action moved a row under the sort', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [['sortTable', ['amount']]]);

    $page->send(calls: [['executeTableAction', ['2', 'jump']]]);

    expect($page->effects)->toHaveKey('html');

    $page->assertMatchesFullRender();
});

it('renders when the action moved a row to another group', function () {
    $page = PartialEquivalence::mount(SaaHost::class, ['grouped' => true])
        ->send(calls: [['executeTableAction', ['2', 'regroup']]]);

    expect($page->effects)->toHaveKey('html');

    $page->assertMatchesFullRender();
});

it('renders a header action, which names no rows', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [['executeHeaderAction', ['bumpFirst']]]);

    expect($page->effects)->toHaveKey('html');

    $page->assertMatchesFullRender();
});

it('renders a row action on a table without row partials, as it always did', function () {
    $page = PartialEquivalence::mount(SaaHost::class, ['partials' => false])
        ->send(calls: [saaRowCall('executeTableAction', ['2', 'bump'])]);

    expect($page->answeredWithPartials())->toBeFalse();

    $page->assertMatchesFullRender();
});

it('renders when the request also changed what the table shows', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(['tableState.search' => 'Row'], [saaRowCall('executeTableAction', ['2', 'bump'])]);

    expect($page->answeredWithPartials())->toBeFalse();

    $page->assertMatchesFullRender();
});

it('answers an action that wrote nothing with its row', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [saaRowCall('executeTableAction', ['2', 'nothing'])]);

    expect($page->answeredWithPartials())->toBeTrue();

    $page->assertMatchesFullRender();
});

it('answers an action that runs another one as the outer action', function () {
    // `chain` runs `bump` on row 3 from its own callback: one action, whose
    // answer is the row it named — row 3 moved too, and shows on the next render.
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [saaRowCall('executeTableAction', ['2', 'chain'])]);

    expect($page->answeredWithPartials())->toBeTrue()
        ->and($page->partialNames())->toContain('row-2')
        ->and(SaaRow::find(3)->amount)->toBe(31);
});

it('renders an action that never ran, as it always did', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [['executeTableAction', ['2', 'missing']]]);

    expect($page->answeredWithPartials())->toBeFalse()
        ->and($page->effects)->toHaveKey('html');

    $page->assertMatchesFullRender();
});

it('renders a header action submitted from its modal', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [['openHeaderActionModal', ['confirmFirst']]]);

    $page->send(calls: [['submitActionModal']]);

    expect($page->answeredWithPartials())->toBeFalse()
        ->and($page->effects)->toHaveKey('html')
        ->and(SaaRow::find(1)->amount)->toBe(11);

    $page->assertMatchesFullRender();
});

it('renders an action that rode in one request with a page change', function () {
    $page = PartialEquivalence::mount(SaaHost::class)
        ->send(calls: [['gotoPage', [2]], ['executeTableAction', ['7', 'bump']]]);

    expect($page->answeredWithPartials())->toBeFalse()
        ->and($page->effects)->toHaveKey('html');

    $page->assertMatchesFullRender();
});

it('sends no modal island the page never rendered', function () {
    $host = Livewire\Livewire::test(SaaHost::class)->instance();

    expect((fn () => $this->hasRenderedIsland('no-such-island'))->call($host))->toBeFalse()
        ->and((fn () => $this->hasRenderedIsland('action-modals'))->call($host))->toBeTrue();
});

it('renders when the action decided whether the page draws an expander column', function () {
    // No row on the page opens until row 2 is worth 9999: the column, its
    // header and its footer cell arrive with it.
    $page = PartialEquivalence::mount(SaaHost::class, ['subRows' => true])
        ->send(calls: [saaRowCall('executeTableAction', ['2', 'jump'])]);

    expect($page->answeredWithPartials())->toBeFalse()
        ->and($page->islandNames())->toBe(['data-region'])
        ->and(SaaRow::find(2)->amount)->toBe(9999);
});

it('renders a modal submit on a page that never drew the modal island', function () {
    $page = PartialEquivalence::mount(SaaBareHost::class)
        ->send(calls: [['openActionModal', ['4', 'rename']]]);

    $page->send(['tableState.modal.actions.0.data.name' => 'Renamed'], [['submitActionModal']]);

    expect($page->answeredWithPartials())->toBeFalse()
        ->and($page->effects)->toHaveKey('html')
        ->and(SaaRow::find(4)->name)->toBe('Renamed');
});

it('renders a bulk action over rows off this page on a table without totals', function () {
    // Nothing on page one moved, and there is no footer to send.
    $page = PartialEquivalence::mount(SaaHost::class, ['summaries' => false])
        ->send(['tableState.selection.records' => ['8', '9']], [['executeBulkAction', ['bumpAll']]]);

    expect($page->answeredWithPartials())->toBeFalse()
        ->and($page->effects)->toHaveKey('html')
        ->and(SaaRow::find(8)->amount)->toBe(81);

    $page->assertMatchesFullRender();
});
