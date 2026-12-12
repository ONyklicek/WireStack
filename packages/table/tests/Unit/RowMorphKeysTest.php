<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/**
 * Every conditional child of a `<tr>` carries a `wire:key`.
 *
 * The row's cells are spliced from compiled skeletons and carry no keys, which
 * is fine: there is one per visible column, always, so the morph pairs them by
 * position and only their contents change. The row's *leading* children are
 * different — the teleported context menu is absent for a record with no visible
 * action, and the selection and expander cells come and go with the table's
 * configuration. When their number changes, positional pairing slides the whole
 * row by one.
 *
 * Today Livewire's `@if` block markers bracket those regions and keep the morph
 * honest — 26 markers and 702 B per row, measured on `/previews/sortable-columns`.
 * That is the safety net the row loop is currently built on, and it is the reason
 * removing a single seemingly-redundant `@if` once broke the column reorder (the
 * header moved, the body did not) while staying green on both render fuses and on
 * a byte-identical check; only `verify-gesture-lab.mjs` saw it.
 *
 * These keys replace that net with something explicit and ~35 B per row. They are
 * what makes it safe to take the markers out — so if one goes missing, this fails
 * here rather than as a body that will not reorder.
 */
class RmkRow extends Model
{
    protected $table = 'rmk_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class RmkHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(RmkRow::class)
            ->selectable()
            ->subRows('children')
            ->actions([Action::make('open')->label('Open')])
            ->recordAction(Action::make('open')->label('Open')->onContextMenu())
            ->headerActions([HeaderAction::make('create')->label('Create')])
            ->columns([TextColumn::make('name')]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('rmk_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    RmkRow::create(['name' => 'First']);
});

afterEach(fn () => Schema::dropIfExists('rmk_rows'));

it('keys every child of a row that may or may not be there', function () {
    $html = Livewire::test(RmkHost::class)->html();

    expect($html)
        // The teleported right-click menu: absent for a record with no action.
        ->toContain('wire:key="ctx-1"')
        // The selection cell.
        ->toContain('wire:key="sel-1"')
        // The sub-row expander cell.
        ->toContain('wire:key="exp-1"')
        // …and the row itself, which is what pairs one row against its own self.
        ->toContain('wire:key="row-1"');
});

it('keys them per record, so two rows never pair against each other', function () {
    RmkRow::create(['name' => 'Second']);

    $html = Livewire::test(RmkHost::class)->html();

    expect($html)->toContain('wire:key="ctx-1"')
        ->toContain('wire:key="ctx-2"')
        ->toContain('wire:key="sel-2"')
        ->toContain('wire:key="exp-2"');
});

it('keys a record-scoped action button, and leaves a record-less one alone', function () {
    // A row's action list varies per record — an action can be non-executable for
    // one row and not the next — so these have to pair by identity too. It is the
    // same net as the row's leading children, one level in.
    //
    // A header action renders the same set every time and stays unkeyed: a key
    // there would be noise on every surface that has no record.
    $html = Livewire::test(RmkHost::class)->html();

    expect($html)->toContain('wire:key="act-1-open"')
        // …and the same action rendered without a record carries no key at all,
        // which is what keeps every record-less surface unchanged.
        ->and(Action::make('open')->label('Open')->render())
        ->not->toContain('wire:key');
});

it('gives every row its own action key, though the rows share one compiled button', function () {
    // The button is compiled once per shape and spliced per row. The key used to
    // be read from the record inside that compiled markup, so every row of the
    // page carried the first row's key — five rows, five `act-1-open` — and the
    // morph paired each row's button against the first row's. Plain, modal and
    // url buttons are three different shapes; each must key per record.
    foreach (['Second', 'Third', 'Fourth', 'Fifth'] as $name) {
        RmkRow::create(['name' => $name]);
    }

    $html = Livewire::test(RmkKeyShapesHost::class)->html();

    foreach (['open', 'edit', 'view'] as $action) {
        preg_match_all('/wire:key="(act-\d+-'.$action.')"/', $html, $m);

        expect($m[1])->toBe(array_map(fn (int $i) => "act-{$i}-{$action}", range(1, 5)));
    }
});

class RmkKeyShapesHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(RmkRow::class)
            ->actions([
                Action::make('open')->label('Open'),
                Action::make('edit')->label('Edit')->form([])->action(fn () => null),
                Action::make('view')->label('View')->url(fn (RmkRow $r) => '/rows/'.$r->id),
            ])
            ->columns([TextColumn::make('name')]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}
