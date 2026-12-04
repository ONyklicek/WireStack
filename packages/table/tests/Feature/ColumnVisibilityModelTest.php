<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use NyonCode\WireCore\Core\Support\Deprecation;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Services\TableIntrospector;
use NyonCode\WireTable\Table;

/*
 * The three ways a column can be out of sight, and what each one means:
 *
 *   fully hidden        hidden() / visible(false), no toggleable() — the column
 *                       does not exist for the request: no header, cells, picker
 *                       entry, export, search or sort, and nothing brings it back.
 *   hidden but showable toggleable(isToggledHiddenByDefault: true) — starts
 *                       unticked, the user can tick it in the picker.
 *   not permitted       permission() / authorize() / authorizeUsing() fails —
 *                       wins over both: never listed, never shown, never exported.
 */

class CvmRow extends Model
{
    protected $table = 'cvm_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class CvmComponent extends Component
{
    use WithTable;

    /** @var Closure(): array<int, Column> */
    public static Closure $columns;

    public function table(Table $table): Table
    {
        return $table
            ->model(CvmRow::class)
            ->paginated(false)
            ->columns([TextColumn::make('name')->searchable(), ...(self::$columns)()]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('cvm_rows', function (Blueprint $table) {
        $table->id();
        $table->string('name')->nullable();
        $table->string('secret')->nullable();
    });
    CvmRow::insert([
        ['id' => 1, 'name' => 'Alpha', 'secret' => 'zz-hidden-value'],
        ['id' => 2, 'name' => 'Beta', 'secret' => 'aa-hidden-value'],
    ]);
});

afterEach(fn () => Schema::dropIfExists('cvm_rows'));

function cvmSecret(string $visibility, bool $authorized): Column
{
    $column = TextColumn::make('secret')->searchable()->sortable();

    match ($visibility) {
        'fully hidden' => $column->hidden(),
        'hidden by default' => $column->toggleable(isToggledHiddenByDefault: true),
        'plain' => null,
    };

    if (! $authorized) {
        $column->authorizeUsing(fn () => false);
    }

    return $column;
}

function cvmMount(Closure $columns): Testable
{
    CvmComponent::$columns = $columns;

    return Livewire::test(CvmComponent::class);
}

/** @return list<string> */
function cvmExportedColumns(Testable $component): array
{
    return array_map(fn (Column $c) => $c->getName(), $component->instance()->buildTableExport(ExportFormat::Csv)[2]);
}

it('applies the visibility matrix to the picker, the cells, the export and toggleColumn', function (string $visibility, bool $authorized, bool $listed, bool $shownAtFirst, bool $shownAfterToggle) {
    $component = cvmMount(fn () => [cvmSecret($visibility, $authorized)]);

    $html = $component->html();

    expect(str_contains($html, "toggleColumn('secret')"))->toBe($listed)
        ->and(str_contains($html, 'zz-hidden-value'))->toBe($shownAtFirst)
        ->and(in_array('secret', cvmExportedColumns($component), true))->toBe($shownAtFirst);

    $component->call('toggleColumn', 'secret');

    expect(str_contains($component->html(), 'zz-hidden-value'))->toBe($shownAfterToggle)
        ->and(in_array('secret', cvmExportedColumns($component), true))->toBe($shownAfterToggle);
})->with([
    //                                   listed  shown  after toggleColumn
    'fully hidden, authorized' => ['fully hidden', true, false, false, false],
    'fully hidden, unauthorized' => ['fully hidden', false, false, false, false],
    'hidden by default, authorized' => ['hidden by default', true, true, false, true],
    'hidden by default, unauthorized' => ['hidden by default', false, false, false, false],
    'plain, authorized' => ['plain', true, true, true, false],
    'plain, unauthorized' => ['plain', false, false, false, false],
]);

it('neither searches nor sorts on a fully hidden column', function () {
    $component = cvmMount(fn () => [TextColumn::make('secret')->searchable()->sortable()->hidden()]);

    // Search is the oracle: a term only the hidden column holds matches nothing.
    $component->set('tableState.search', 'zz-hidden');
    expect($component->html())->not->toContain('Alpha');

    // Sorted by the hidden column, Beta (aa-…) would come first; the query
    // refuses the sort and the rows stay in their natural order.
    $html = $component->set('tableState.search', null)->call('sortTable', 'secret')->html();
    expect(strpos($html, 'Alpha'))->toBeLessThan(strpos($html, 'Beta'));
});

it('takes a toggleable(false) column out when it is hidden, which it used to ignore', function () {
    $component = cvmMount(fn () => [TextColumn::make('secret')->toggleable(false)->hidden()]);

    expect($component->html())->not->toContain('zz-hidden-value')
        ->and(cvmExportedColumns($component))->not->toContain('secret');
});

it('lets no saved state or picker call bring a fully hidden column back', function () {
    $component = cvmMount(fn () => [TextColumn::make('secret')->visible(fn () => false)]);

    $component->set('tableState.columns.hidden', [])->call('toggleColumn', 'secret');

    expect($component->html())->not->toContain('zz-hidden-value')
        ->and(cvmExportedColumns($component))->not->toContain('secret')
        ->and(array_keys(app(TableIntrospector::class)->columns($component->instance()->getTable())))
        ->not->toContain('secret');
});

it('keeps the documented toggleable()->hidden() starting hidden and showable, with a deprecation', function () {
    Deprecation::enable();
    Deprecation::reset();

    $messages = [];
    set_error_handler(function (int $errno, string $message) use (&$messages): bool {
        $messages[] = $message;

        return true;
    }, E_USER_DEPRECATED);

    try {
        $component = cvmMount(fn () => [TextColumn::make('secret')->toggleable()->hidden()]);
        $html = $component->html();
    } finally {
        restore_error_handler();
    }

    expect($messages)->not->toBeEmpty()
        ->and($messages[0])->toContain('toggleable(isToggledHiddenByDefault: true)')
        ->and($messages[0])->toContain('v3.0')
        ->and($html)->toContain("toggleColumn('secret')")
        ->and($html)->not->toContain('zz-hidden-value');

    Deprecation::disable();
    $component->call('toggleColumn', 'secret');
    Deprecation::enable();

    expect($component->html())->toContain('zz-hidden-value');
});

it('resets a showable column back to hidden, and a Closure decides the default', function () {
    $component = cvmMount(fn () => [TextColumn::make('secret')->toggleable(isToggledHiddenByDefault: fn () => true)]);

    $component->call('toggleColumn', 'secret');
    expect($component->html())->toContain('zz-hidden-value');

    $component->call('resetColumns');
    expect($component->html())->not->toContain('zz-hidden-value');
});

it('answers the column-level questions directly', function () {
    expect(TextColumn::make('a')->hidden()->isFullyHidden())->toBeTrue()
        ->and(TextColumn::make('a')->hidden()->canView())->toBeFalse()
        ->and(TextColumn::make('a')->toggleable(isToggledHiddenByDefault: true)->isFullyHidden())->toBeFalse()
        ->and(TextColumn::make('a')->toggleable(isToggledHiddenByDefault: true)->isToggledHiddenByDefault())->toBeTrue()
        ->and(TextColumn::make('a')->toggleable(false, true)->isToggledHiddenByDefault())->toBeFalse()
        ->and(TextColumn::make('a')->isToggledHiddenByDefault())->toBeFalse()
        ->and(TextColumn::make('a')->hidden()->visible()->hidden(false)->canView())->toBeTrue();
});
