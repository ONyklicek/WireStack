<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Support\RecordAction;
use NyonCode\WireTable\Table;

/**
 * A row's touch menu reuses its items' compiled markup across rows.
 *
 * A behaviour-only record action (a double-click "open") is offered to a finger
 * through the row menu. Its menu item is compiled once and kept on the action —
 * and the touch menu used to hand every row a fresh clone, so every row compiled
 * the `dropdown-item` view again.
 */
class TmsRow extends Model
{
    protected $table = 'tms_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class TmsHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table->model(TmsRow::class)
            ->columns([TextColumn::make('name')])
            ->recordAction(RecordAction::make(Action::make('open')->label('Open')->action(fn () => null))->onDoubleClick());
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('tms_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    foreach (range(1, 6) as $i) {
        TmsRow::create(['name' => "Row {$i}"]);
    }
});

afterEach(fn () => Schema::dropIfExists('tms_rows'));

it('compiles the touch item once for the page, and fills it per row', function () {
    $compiled = 0;
    Event::listen('composing: wire-core::actions.dropdown-item', function () use (&$compiled) {
        $compiled++;
    });

    $html = Livewire::test(TmsHost::class)->html();

    expect($compiled)->toBe(1);

    foreach (range(1, 6) as $id) {
        expect($html)->toContain("executeTableAction(&#039;{$id}&#039;, &#039;open&#039;)");
    }
});
