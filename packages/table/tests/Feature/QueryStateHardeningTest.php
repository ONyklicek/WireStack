<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Tests\Support\ServerSideCall;

ServerSideCall::register();

/*
 * Search, sort and the column filters arrive as state the browser writes, and
 * the state can name any column the table declares. A column the user may not
 * view must not answer any of them — otherwise "which rows match 'a' in the
 * salary column" is the salary, one guess at a time — and a sort the header
 * does not offer is not one the query runs. The direction reaches a sortUsing()
 * callback as asc or desc, never as whatever was posted.
 */
class QshRow extends Model
{
    protected $table = 'qsh_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class QshHost extends Component
{
    use WithTable;

    /** @var list<string> */
    public static array $sortedWith = [];

    public static bool $hiddenSearchRan = false;

    public function table(Table $table): Table
    {
        return $table
            ->model(QshRow::class)
            ->searchable()
            ->columns([
                TextColumn::make('name')->searchable()->filterable()
                    ->sortUsing(function (Builder $query, string $direction): Builder {
                        static::$sortedWith[] = $direction;

                        return $query->orderBy('name', $direction);
                    }),
                TextColumn::make('salary')->searchable()->sortable()->filterable()
                    ->authorizeUsing(fn (): bool => false),
                TextColumn::make('bonus')
                    ->searchUsing(function (Builder $query): void {
                        static::$hiddenSearchRan = true;
                    })
                    ->authorizeUsing(fn (): bool => false),
                TextColumn::make('code'),
            ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    Schema::create('qsh_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('salary');
        $t->string('bonus');
        $t->string('code');
    });

    QshRow::insert([
        ['id' => 1, 'name' => 'Ann', 'salary' => '9000', 'bonus' => 'b', 'code' => 'z'],
        ['id' => 2, 'name' => 'Bob', 'salary' => '1000', 'bonus' => 'b', 'code' => 'a'],
    ]);

    QshHost::$sortedWith = [];
    QshHost::$hiddenSearchRan = false;
});

afterEach(function () {
    Schema::dropIfExists('qsh_rows');
});

/** @return list<int> */
function qshKeys(Testable $test): array
{
    return collect($test->instance()->getTableRecords()->items())->map(fn ($r) => (int) $r->id)->values()->all();
}

it('does not search a column the user may not view', function () {
    $test = Livewire::test(QshHost::class)->set('tableState.search', '9000');

    expect(qshKeys($test))->toBe([])
        ->and(QshHost::$hiddenSearchRan)->toBeFalse();
});

it('still searches the columns the user may view', function () {
    expect(qshKeys(Livewire::test(QshHost::class)->set('tableState.search', 'Bob')))->toBe([2]);
});

it('does not sort by a column the user may not view', function () {
    // Sorted by salary the order would be 2, 1; ignored it stays by key.
    $test = Livewire::test(QshHost::class)
        ->set('tableState.sort.column', 'salary')
        ->set('tableState.sort.direction', 'asc');

    expect(qshKeys($test))->toBe([1, 2]);
});

it('does not sort by a column that is not sortable', function () {
    $test = Livewire::test(QshHost::class)
        ->set('tableState.sort.column', 'code')
        ->set('tableState.sort.direction', 'asc');

    expect(qshKeys($test))->toBe([1, 2]);
});

it('does not filter by a column the user may not view', function () {
    $test = Livewire::test(QshHost::class)->set('tableState.columnFilters.salary', '9000');

    expect(qshKeys($test))->toBe([1, 2]);
});

it('hands a sort callback asc or desc, never what was posted', function () {
    $test = Livewire::test(QshHost::class)
        ->set('tableState.sort.column', 'name')
        ->set('tableState.sort.direction', 'desc; drop table qsh_rows');

    qshKeys($test);

    expect(QshHost::$sortedWith)->not->toBeEmpty()
        ->and(array_unique(QshHost::$sortedWith))->toBe(['asc']);

    QshHost::$sortedWith = [];
    qshKeys(Livewire::test(QshHost::class)->set('tableState.sort.column', 'name')->set('tableState.sort.direction', 'DESC'));

    expect(array_unique(QshHost::$sortedWith))->toBe(['desc']);
});
