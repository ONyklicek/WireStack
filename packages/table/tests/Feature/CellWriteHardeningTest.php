<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\ToggleColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Filters\TrashedFilter;
use NyonCode\WireTable\Services\EditableRecords;
use NyonCode\WireTable\Support\BooleanCellValue;
use NyonCode\WireTable\Table;

/*
 * Every inline write — a cell edit, its live validation, a fill — reaches the
 * server as a forged-able call, so each answers for itself: the table's lock on
 * an inactive record holds for a plain ->editable() column as for a dedicated
 * editor, a boolean cell stores a boolean, the record is found the way the
 * table lists it, and a failure reaches the user without the database's words.
 */
class CwhRow extends Model
{
    use SoftDeletes;

    protected $table = 'cwh_rows';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['active' => 'boolean'];
}

class CwhHost extends Component
{
    use WithTable;

    public static bool $join = false;

    public function table(Table $table): Table
    {
        $query = CwhRow::query();

        if (static::$join) {
            // A joined table with its own `id`: an unqualified key is ambiguous.
            $query->select('cwh_rows.*')->leftJoin('cwh_tags', 'cwh_tags.id', '=', 'cwh_rows.tag_id');
        }

        return $table
            ->query($query)
            ->fillHandle()
            ->rowInactive(fn (CwhRow $row): bool => $row->status === 'void')
            ->filters([TrashedFilter::make('trashed')])
            ->columns([
                TextColumn::make('name')->editable(),
                TextColumn::make('status'),
                ToggleColumn::make('active'),
                TextColumn::make('note')->editable()->authorizeInline('edit-note'),
                TextColumn::make('boom')->editable()->editableUsing(function (): void {
                    throw new RuntimeException('SQLSTATE[42000]: secret_table.secret_column');
                }),
                TextColumn::make('members.role')->pivot()->editable(),
            ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    Schema::create('cwh_tags', function (Blueprint $t) {
        $t->id();
        $t->string('label');
    });
    Schema::create('cwh_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('status');
        $t->boolean('active')->default(false);
        $t->string('note')->nullable();
        $t->string('boom')->nullable();
        $t->unsignedBigInteger('tag_id')->nullable();
        $t->softDeletes();
    });

    DB::table('cwh_tags')->insert([['id' => 1, 'label' => 't']]);
    CwhRow::insert([
        ['id' => 1, 'name' => 'live', 'status' => 'open', 'tag_id' => 1],
        ['id' => 2, 'name' => 'dead', 'status' => 'void', 'tag_id' => 1],
        ['id' => 3, 'name' => 'three', 'status' => 'open', 'tag_id' => 1],
        ['id' => 4, 'name' => 'four', 'status' => 'open', 'tag_id' => 1],
    ]);

    CwhHost::$join = false;
    Gate::define('edit-note', fn ($user = null): bool => false);
});

afterEach(function () {
    Schema::dropIfExists('cwh_rows');
    Schema::dropIfExists('cwh_tags');
});

// ─── The inactive lock, for every editable column ────────────────────────────

it('refuses a plain editable column on an inactive record', function () {
    Livewire::test(CwhHost::class)
        ->call('updateTableCell', '2', 'name', 'forged')
        ->assertReturned(fn (array $r): bool => $r['success'] === false);

    expect(CwhRow::find(2)->name)->toBe('dead');
});

it('refuses a fill of a plain editable column over an inactive record', function () {
    Livewire::test(CwhHost::class)
        ->call('fillTableCells', [['column' => 'name', 'value' => 'filled', 'records' => ['1' => null, '2' => null]]]);

    expect(CwhRow::find(1)->name)->toBe('filled')
        ->and(CwhRow::find(2)->name)->toBe('dead');
});

// ─── A boolean cell stores a boolean ─────────────────────────────────────────

it('rejects a toggle value that is not a boolean', function () {
    Livewire::test(CwhHost::class)
        ->call('updateTableCell', '1', 'active', 'pwned')
        ->assertReturned(fn (array $r): bool => $r['success'] === false);

    // Read as an int: PostgreSQL hands a boolean column back as a bool, the
    // others as 0/1 — what matters here is the value, not the driver's type.
    expect((int) DB::table('cwh_rows')->where('id', 1)->value('active'))->toBe(0);
});

it('stores what a toggle posts as a boolean', function (mixed $posted, int $stored) {
    Livewire::test(CwhHost::class)
        ->call('updateTableCell', '1', 'active', $posted)
        ->assertReturned(fn (array $r): bool => $r['success'] === true);

    expect((int) DB::table('cwh_rows')->where('id', 1)->value('active'))->toBe($stored);
})->with([
    'true' => [true, 1],
    '"1"' => ['1', 1],
    '"false"' => ['false', 0],
    '0' => [0, 0],
]);

// ─── Live validation is guarded like the write ───────────────────────────────

it('answers the live check for a column the write would refuse', function (string $column, string $key) {
    Livewire::test(CwhHost::class)
        ->call('validateTableCell', $key, $column, 'x')
        ->assertReturned(fn (array $r): bool => $r['valid'] === false);
})->with([
    'not editable' => ['status', '1'],
    'not this user\'s to edit' => ['note', '1'],
    'an inactive record' => ['name', '2'],
]);

it('still validates a cell the write would take', function () {
    Livewire::test(CwhHost::class)
        ->call('validateTableCell', '1', 'name', 'ok')
        ->assertReturned(fn (array $r): bool => $r['valid'] === true);
});

// ─── The record, found as the table lists it ─────────────────────────────────

it('finds the record over a joined query', function () {
    CwhHost::$join = true;

    Livewire::test(CwhHost::class)
        ->call('updateTableCell', '1', 'name', 'joined')
        ->assertReturned(fn (array $r): bool => $r['success'] === true);

    expect(CwhRow::find(1)->name)->toBe('joined');
});

it('fills over a joined query', function () {
    CwhHost::$join = true;

    Livewire::test(CwhHost::class)
        ->call('fillTableCells', [['column' => 'name', 'value' => 'filled', 'records' => ['1' => null, '3' => null]]]);

    expect(CwhRow::whereIn('id', [1, 3])->pluck('name')->all())->toBe(['filled', 'filled']);
});

it('edits a trashed row the table lists', function () {
    CwhRow::find(3)->delete();

    Livewire::test(CwhHost::class)
        ->call('updateTableCell', '3', 'name', 'restored-name')
        ->assertReturned(fn (array $r): bool => $r['success'] === true);

    expect(CwhRow::withTrashed()->find(3)->name)->toBe('restored-name');
});

it('refuses a pivot column it cannot reach the pivot of, instead of saving nothing', function () {
    Livewire::test(CwhHost::class)
        ->call('updateTableCell', '1', 'members.role', 'admin')
        ->assertReturned(fn (array $r): bool => $r['success'] === false);
});

// ─── Failures, in the user's words ───────────────────────────────────────────

it('does not hand the database\'s error to the browser', function () {
    Exceptions::fake();

    Livewire::test(CwhHost::class)
        ->call('updateTableCell', '1', 'boom', 'x')
        ->assertReturned(fn (array $r): bool => $r['success'] === false && ! str_contains((string) $r['message'], 'secret'));

    Livewire::test(CwhHost::class)
        ->call('fillTableCells', [['column' => 'boom', 'value' => 'x', 'records' => ['1' => null]]])
        ->assertReturned(fn (array $r): bool => $r['success'] === false && ! str_contains((string) $r['message'], 'secret'));

    Exceptions::assertReportedCount(2);
    Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'secret'));
});

// ─── A paste locks its rows in one query ─────────────────────────────────────

it('locks a paste\'s rows in one query, not one per cell', function () {
    $selects = 0;
    DB::listen(function ($query) use (&$selects): void {
        // Quotes stripped: MySQL and MariaDB quote with backticks, the others with ".
        $sql = str_replace(['"', '`'], '', $query->sql);

        if (str_starts_with($sql, 'select * from cwh_rows') && str_contains($sql, 'in (')) {
            $selects++;
        }
    });

    Livewire::test(CwhHost::class)->call('fillTableCells', [
        ['column' => 'name', 'value' => 'a', 'records' => ['1' => null]],
        ['column' => 'name', 'value' => 'b', 'records' => ['3' => null]],
        ['column' => 'name', 'value' => 'c', 'records' => ['4' => null]],
    ]);

    expect(CwhRow::whereIn('id', [1, 3, 4])->orderBy('id')->pluck('name')->all())->toBe(['a', 'b', 'c'])
        ->and($selects)->toBe(1);
});

it('rejects a toggle value that spells no boolean at all', function () {
    expect(BooleanCellValue::from(['x']))->toBeNull()
        ->and(BooleanCellValue::from(''))->toBeFalse()
        ->and(BooleanCellValue::from('on'))->toBeTrue();
});

it('locks nothing for no keys', function () {
    expect(app(EditableRecords::class)->lock(Table::make()->model(CwhRow::class), []))->toBe([]);
});
