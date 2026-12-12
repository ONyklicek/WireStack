<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * `defaultSort()` is the developer's order, and the table keeps it.
 *
 * It was dropped without a word unless it named a declared, sortable column:
 * `defaultSort('created_at', 'desc')` on a list that shows no created_at
 * column, or names a column it does not offer to sort by, listed the rows in
 * whatever order the database chose. The code around it already says the
 * default "answers to no such check" — the user's sort is held to the header,
 * the developer's is not.
 */
class DsRow extends Model
{
    protected $table = 'ds_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class DsHost extends Component
{
    use WithTable;

    public static ?string $sort = null;

    public static string $direction = 'asc';

    public static bool $sortable = true;

    public function table(Table $table): Table
    {
        return $table
            ->model(DsRow::class)
            ->sortable(static::$sortable)
            ->defaultSort(static::$sort, static::$direction)
            ->columns([
                TextColumn::make('name'),                  // shown, not sortable
                TextColumn::make('city')->sortable(),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('ds_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('city');
        $t->unsignedInteger('rank');
    });

    // Inserted in an order no sort below produces by accident.
    DsRow::insert([
        ['name' => 'Cyd', 'city' => 'Brno', 'rank' => 2],
        ['name' => 'Ada', 'city' => 'Zlin', 'rank' => 3],
        ['name' => 'Bob', 'city' => 'Aš', 'rank' => 1],
    ]);

    DsHost::$sort = null;
    DsHost::$direction = 'asc';
    DsHost::$sortable = true;
});

afterEach(fn () => Schema::dropIfExists('ds_rows'));

/** @return list<string> */
function dsNames(): array
{
    return Livewire::test(DsHost::class)->instance()->getTableRecords()->pluck('name')->all();
}

it('orders by an attribute the table shows no column for', function () {
    DsHost::$sort = 'rank';
    DsHost::$direction = 'desc';

    expect(dsNames())->toBe(['Ada', 'Cyd', 'Bob']);
});

it('orders by a declared column it does not offer the user to sort by', function () {
    DsHost::$sort = 'name';

    expect(dsNames())->toBe(['Ada', 'Bob', 'Cyd']);
});

it('keeps the default on a table that is not sortable at all', function () {
    DsHost::$sortable = false;
    DsHost::$sort = 'rank';

    expect(dsNames())->toBe(['Bob', 'Cyd', 'Ada']);
});

it('still holds the user to the header: a column it does not offer gives way to the default', function () {
    DsHost::$sort = 'rank';

    $names = Livewire::test(DsHost::class)
        ->set('tableState.sort.column', 'name')        // shown, not sortable
        ->instance()->getTableRecords()->pluck('name')->all();

    expect($names)->toBe(['Bob', 'Cyd', 'Ada']);       // by rank, not by name
});

it('orders by a sortable column as it always did', function () {
    DsHost::$sort = 'city';

    expect(dsNames())->toBe(['Bob', 'Cyd', 'Ada']);    // Aš, Brno, Zlin
});
