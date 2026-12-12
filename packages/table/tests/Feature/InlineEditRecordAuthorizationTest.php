<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\CheckboxColumn;
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Columns\ToggleColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * `authorizeInline($ability)` is asked with the record being written, on the
 * server, for every editable column type — so a policy's `update(User, Model)`
 * can say yes to one row and no to the next. And a cell hidden for one record
 * by `visibleForRecord()` cannot be written for that record by a forged call.
 */
class IeaLine extends Model
{
    protected $table = 'iea_lines';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['paid' => 'boolean', 'flagged' => 'boolean'];
}

class IeaLinePolicy
{
    public function update(User $user, IeaLine $line): bool
    {
        return $line->owner_id === $user->getKey();
    }
}

class IeaUser extends User
{
    protected $guarded = [];
}

class IeaHost extends Component
{
    use WithTable;

    /** @var list<string> Values the text input's beforeSave() was handed. */
    public static array $dehydrated = [];

    public function table(Table $table): Table
    {
        return $table
            ->model(IeaLine::class)
            ->paginated(false)
            ->fillHandle()
            ->columns([
                TextInputColumn::make('name')->authorizeInline('update')
                    ->beforeSave(function (mixed $state): mixed {
                        self::$dehydrated[] = $state;

                        return $state;
                    }),
                TextColumn::make('note')->editable()->authorizeInline('update'),
                SelectColumn::make('status')->options(['open' => 'Open', 'done' => 'Done'])->authorizeInline('update'),
                ToggleColumn::make('paid')->authorizeInline('update'),
                CheckboxColumn::make('flagged')->authorizeInline('update'),
                TextInputColumn::make('salary')->visibleForRecord(fn (IeaLine $line) => $line->owner_id === 1),
            ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    Schema::create('iea_lines', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('owner_id');
        $table->string('name');
        $table->string('note');
        $table->string('status');
        $table->boolean('paid')->default(false);
        $table->boolean('flagged')->default(false);
        $table->string('salary');
    });

    IeaLine::insert([
        ['id' => 1, 'owner_id' => 1, 'name' => 'Mine', 'note' => 'n', 'status' => 'open', 'paid' => false, 'flagged' => false, 'salary' => '100'],
        ['id' => 2, 'owner_id' => 2, 'name' => 'Theirs', 'note' => 'n', 'status' => 'open', 'paid' => false, 'flagged' => false, 'salary' => '200'],
    ]);

    Gate::policy(IeaLine::class, IeaLinePolicy::class);

    IeaHost::$dehydrated = [];

    $this->actingAs(new IeaUser(['id' => 1]));
});

afterEach(function () {
    Schema::dropIfExists('iea_lines');
});

$columns = [
    'a text input' => ['name', 'Changed'],
    'a plain editable column' => ['note', 'Changed'],
    'a select' => ['status', 'done'],
    'a toggle' => ['paid', true],
    'a checkbox' => ['flagged', true],
];

it('lets a record-scoped inline ability through on the record it allows', function (string $column, mixed $value) {
    $result = Livewire::test(IeaHost::class)->instance()->updateTableCell(1, $column, $value);

    expect($result['success'])->toBeTrue()
        ->and(IeaLine::find(1)->{$column})->toBe($value);
})->with($columns);

it('refuses a record-scoped inline ability on the record it refuses', function (string $column, mixed $value) {
    $before = IeaLine::find(2)->{$column};

    $result = Livewire::test(IeaHost::class)->instance()->updateTableCell(2, $column, $value);

    expect($result['success'])->toBeFalse()
        ->and(IeaLine::find(2)->{$column})->toBe($before);
})->with($columns);

it('answers the live validation the way the write does', function () {
    $component = Livewire::test(IeaHost::class)->instance();

    expect($component->validateTableCell(1, 'name', 'Ok')['valid'])->toBeTrue()
        ->and($component->validateTableCell(2, 'name', 'No')['valid'])->toBeFalse();
});

it('draws each editor read-only on the record the ability refuses', function () {
    $columns = collect(Livewire::test(IeaHost::class)->instance()->getTable()->getColumns())->keyBy(fn ($c) => $c->getName());

    expect($columns['name']->canEdit(IeaLine::find(1)))->toBeTrue()
        ->and($columns['name']->canEdit(IeaLine::find(2)))->toBeFalse()
        ->and($columns['status']->canEdit(IeaLine::find(2)))->toBeFalse()
        ->and($columns['paid']->isDisabled(IeaLine::find(1)))->toBeFalse()
        ->and($columns['paid']->isDisabled(IeaLine::find(2)))->toBeTrue()
        ->and($columns['flagged']->isDisabled(IeaLine::find(2)))->toBeTrue();
});

it('refuses a forged write to a cell hidden for that record', function () {
    $component = Livewire::test(IeaHost::class)->instance();

    expect($component->updateTableCell(2, 'salary', '999')['success'])->toBeFalse()
        ->and(IeaLine::find(2)->salary)->toBe('200')
        ->and($component->updateTableCell(1, 'salary', '150')['success'])->toBeTrue();
});

it('fills only the records the inline ability allows, and reports the rest', function () {
    $result = Livewire::test(IeaHost::class)->instance()->fillTableCells([[
        'column' => 'name',
        'value' => 'Filled',
        'records' => ['2' => null, '1' => null],
    ]]);

    expect(IeaLine::find(1)->name)->toBe('Filled')
        ->and(IeaLine::find(2)->name)->toBe('Theirs')
        ->and(array_keys($result['results']['name']))->toBe([2, 1])
        ->and($result['results']['name']['2']['success'])->toBeFalse()
        ->and($result['results']['name']['1']['success'])->toBeTrue();
});

it('runs no column hook for a fill the inline ability refuses on every record', function () {
    $result = Livewire::test(IeaHost::class)->instance()->fillTableCells([[
        'column' => 'name',
        'value' => 'Filled',
        'records' => ['2' => null],
    ]]);

    expect($result['results']['name']['2']['success'])->toBeFalse()
        ->and(IeaHost::$dehydrated)->toBe([])
        ->and(IeaLine::find(2)->name)->toBe('Theirs');
});

it('refuses a fill over a record the cell is hidden for', function () {
    Livewire::test(IeaHost::class)->instance()->fillTableCells([[
        'column' => 'salary',
        'value' => '999',
        'records' => ['1' => null, '2' => null],
    ]]);

    expect(IeaLine::find(1)->salary)->toBe('999')
        ->and(IeaLine::find(2)->salary)->toBe('200');
});

it('reports a record a fill names that does not exist', function () {
    $result = Livewire::test(IeaHost::class)->instance()->fillTableCells([[
        'column' => 'name',
        'value' => 'Filled',
        'records' => ['99' => null, '1' => null],
    ]]);

    expect($result['results']['name']['99']['message'])->toBe(__('wire-table::messages.record_not_found'))
        ->and(IeaLine::find(1)->name)->toBe('Filled');
});

it('reports a missing record before a guarded fill writes the others', function () {
    $result = Livewire::test(IeaHost::class)->instance()->fillTableCells([[
        'column' => 'salary',
        'value' => '999',
        'records' => ['99' => null, '1' => null],
    ]]);

    expect($result['results']['salary']['99']['message'])->toBe(__('wire-table::messages.record_not_found'))
        ->and(IeaLine::find(1)->salary)->toBe('999');
});
