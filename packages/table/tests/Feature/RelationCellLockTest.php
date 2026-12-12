<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Services\CellEditPipeline;
use NyonCode\WireTable\Support\CellVersion;
use NyonCode\WireTable\Table;

/*
 * An inline cell over a relation (`customer.name` on an orders table) writes the
 * related row, not the order. The optimistic lock has to guard the row that is
 * written: a customer renamed elsewhere — on its own page, or from another
 * order's row — leaves the order's version where it was, and checking only that
 * let the cell overwrite the rename without a word.
 */

class RclCustomer extends Model
{
    protected $table = 'rcl_customers';

    protected $guarded = [];
}

class RclOrder extends Model
{
    protected $table = 'rcl_orders';

    protected $guarded = [];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(RclCustomer::class, 'customer_id');
    }
}

class RclOrdersTable extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(RclOrder::class)
            ->paginated(false)
            ->columns([
                TextInputColumn::make('reference'),
                TextInputColumn::make('customer.name'),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('rcl_customers', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->timestamps();
    });
    Schema::create('rcl_orders', function (Blueprint $t) {
        $t->id();
        $t->string('reference');
        $t->foreignId('customer_id');
        $t->timestamps();
    });

    Carbon::setTestNow('2026-01-01 10:00:00');
    $customer = RclCustomer::create(['name' => 'Acme']);
    RclOrder::create(['reference' => 'O-1', 'customer_id' => $customer->id]);
});

afterEach(function () {
    Carbon::setTestNow();
    Schema::dropIfExists('rcl_orders');
    Schema::dropIfExists('rcl_customers');
});

function rclTable(): RclOrdersTable
{
    $component = new RclOrdersTable;
    $component->mountWithTable();

    return $component;
}

/** The version a row's cell renders with — what the browser sends back. */
function rclRenderedVersion(RclOrdersTable $component, string $column): string
{
    $cell = $component->getTable()->getColumns();
    $cell = collect($cell)->first(fn (Column $c): bool => $c->getName() === $column);

    return (fn (Model $record): string => $this->recordVersion($record))->call($cell, RclOrder::with('customer')->firstOrFail());
}

it('refuses a relation cell when the related row was edited elsewhere', function () {
    $component = rclTable();
    $version = rclRenderedVersion($component, 'customer.name');

    // Someone renames the customer on its own page. The order is untouched.
    Carbon::setTestNow('2026-01-01 10:05:00');
    RclCustomer::query()->firstOrFail()->update(['name' => 'Acme Ltd']);

    $result = $component->updateTableCell('1', 'customer.name', 'Acme Inc', $version);

    expect($result['success'])->toBeFalse()
        ->and($result['conflict'] ?? false)->toBeTrue()
        ->and(RclCustomer::query()->value('name'))->toBe('Acme Ltd');
});

it('writes a relation cell nobody else touched', function () {
    $component = rclTable();

    $result = $component->updateTableCell('1', 'customer.name', 'Acme Inc', rclRenderedVersion($component, 'customer.name'));

    expect($result['success'])->toBeTrue()
        ->and(RclCustomer::query()->value('name'))->toBe('Acme Inc');
});

it('refuses a relation cell when the order itself moved, as before', function () {
    $component = rclTable();
    $version = rclRenderedVersion($component, 'customer.name');

    Carbon::setTestNow('2026-01-01 10:05:00');
    RclOrder::query()->firstOrFail()->update(['reference' => 'O-1b']);

    expect($component->updateTableCell('1', 'customer.name', 'Acme Inc', $version)['success'])->toBeFalse();
});

it('hands a relation cell version on to a sibling cell without a false conflict', function () {
    $component = rclTable();

    Carbon::setTestNow('2026-01-01 10:05:00');
    $relation = $component->updateTableCell('1', 'customer.name', 'Acme Inc', rclRenderedVersion($component, 'customer.name'));

    // The browser broadcasts the version a commit answers with to the other
    // cells of the row; the order column sends it back with its own edit.
    Carbon::setTestNow('2026-01-01 10:06:00');
    $sibling = $component->updateTableCell('1', 'reference', 'O-2', $relation['version']);

    expect($relation['success'])->toBeTrue()
        ->and($sibling['success'])->toBeTrue()
        ->and(RclOrder::query()->value('reference'))->toBe('O-2');
});

it('lets a relation cell through that holds only the order\'s version', function () {
    $component = rclTable();

    // The order column's answer is the order's version alone; a relation cell
    // that adopted it has nothing to compare its row with and is let through,
    // as a cell without a version always was.
    Carbon::setTestNow('2026-01-01 10:05:00');
    $sibling = $component->updateTableCell('1', 'reference', 'O-2', rclRenderedVersion($component, 'reference'));

    $relation = $component->updateTableCell('1', 'customer.name', 'Acme Inc', $sibling['version']);

    expect($relation['success'])->toBeTrue();
});

it('reads the related half of a version only for the relation it names', function () {
    $versions = app(CellVersion::class);

    expect($versions->split(TextInputColumn::make('customer.name'), '1.5~customer=7'))->toBe(['1.5', '7'])
        ->and($versions->split(TextInputColumn::make('warehouse.name'), '1.5~customer=7'))->toBe(['1.5', null])
        ->and($versions->split(TextInputColumn::make('reference'), '1.5'))->toBe(['1.5', null])
        ->and($versions->split(TextInputColumn::make('reference'), null))->toBe([null, null]);
});

it('refuses a relation cell whose related row is gone by the time it is locked', function () {
    $order = RclOrder::with('customer')->firstOrFail();
    $column = TextInputColumn::make('customer.name');
    $version = app(CellVersion::class)->stamp($column, $order);

    RclCustomer::query()->delete();

    $outcome = app(CellEditPipeline::class)->commit($column, 'customer.name', $order, 'Acme Inc', $version);

    expect($outcome->success)->toBeFalse()
        ->and($outcome->message)->toBe(__('wire-table::messages.record_not_found'));
});
