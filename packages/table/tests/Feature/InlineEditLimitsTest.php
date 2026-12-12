<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Validation\Rules\CharacterLength;
use NyonCode\WireTable\Actions\BulkEditAction;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * An editable cell holds to its own limits on the server.
 *
 * `TextInputColumn::maxLength()` / `minLength()` and, on a number input,
 * `min()` / `max()` reached only the `<input>`: an inline edit, a fill-handle
 * drag or a crafted call to the public endpoint stored whatever it was sent.
 * They now become the same rules a form field's limits do, built by the forms
 * owner, and every write path — the cell, the live check, the fill handle —
 * asks the column's validate() for them.
 */

class IelNote extends Model
{
    protected $table = 'iel_notes';

    protected $guarded = [];
}

class IelComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(IelNote::class)
            ->paginated(false)
            ->fillHandle()
            ->columns([
                TextInputColumn::make('title')->maxLength(255),
                TextInputColumn::make('code')->minLength(3)->maxLength(5)->validationMessages(['max' => 'Code is :max characters at most.']),
                TextInputColumn::make('qty')->integer()->min('0')->max('100'),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('iel_notes', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->string('code')->nullable();
        $table->integer('qty')->nullable();
        $table->timestamps();
    });

    IelNote::query()->insert([
        ['id' => 1, 'title' => 'One', 'code' => 'AAA', 'qty' => 1],
        ['id' => 2, 'title' => 'Two', 'code' => 'BBB', 'qty' => 2],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('iel_notes');
});

function ielComponent(): IelComponent
{
    $component = new IelComponent;
    $component->mountWithTable();

    return $component;
}

// ─── The cell ───────────────────────────────────────────────────────

it('refuses a cell edit past maxLength() with the cell error, and writes nothing', function () {
    $result = ielComponent()->updateTableCell('1', 'title', str_repeat('a', 400));

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toBe('The title field must not be greater than 255 characters.')
        ->and(IelNote::find(1)->title)->toBe('One');
});

it('saves a cell edit exactly at maxLength()', function () {
    $result = ielComponent()->updateTableCell('1', 'title', str_repeat('a', 255));

    expect($result['success'])->toBeTrue()
        ->and(IelNote::find(1)->title)->toBe(str_repeat('a', 255));
});

it('holds a cell to its minLength(), with the column own messages, and lets it be cleared', function () {
    $component = ielComponent();

    expect($component->updateTableCell('1', 'code', 'AB')['message'])->toBe('The code field must be at least 3 characters.')
        ->and($component->updateTableCell('1', 'code', 'ABCDEF')['message'])->toBe('Code is 5 characters at most.')
        ->and($component->updateTableCell('1', 'code', 'ABC')['success'])->toBeTrue()
        ->and($component->updateTableCell('1', 'code', '')['success'])->toBeTrue();
});

it('holds a number cell to its min() and max()', function () {
    $component = ielComponent();

    expect($component->updateTableCell('1', 'qty', '101')['success'])->toBeFalse()
        ->and($component->updateTableCell('1', 'qty', '-1')['success'])->toBeFalse()
        ->and($component->updateTableCell('1', 'qty', 'abc')['success'])->toBeFalse()
        ->and(IelNote::find(1)->qty)->toBe(1)
        ->and($component->updateTableCell('1', 'qty', '100')['success'])->toBeTrue()
        ->and(IelNote::find(1)->qty)->toBe(100);
});

it('answers the live check with the same limit', function () {
    $component = ielComponent();

    expect($component->validateTableCell('1', 'title', str_repeat('a', 256))['valid'])->toBeFalse()
        ->and($component->validateTableCell('1', 'title', str_repeat('a', 255))['valid'])->toBeTrue();
});

// ─── The fill handle ────────────────────────────────────────────────

it('refuses a fill past maxLength() on every row, and writes nothing', function () {
    $result = ielComponent()->fillTableCells([[
        'column' => 'title',
        'value' => str_repeat('a', 256),
        'records' => ['1' => null, '2' => null],
    ]]);

    expect($result['success'])->toBeFalse()
        ->and(IelNote::query()->orderBy('id')->pluck('title')->all())->toBe(['One', 'Two']);
});

it('fills a value exactly at maxLength()', function () {
    $result = ielComponent()->fillTableCells([[
        'column' => 'title',
        'value' => str_repeat('a', 255),
        'records' => ['1' => null, '2' => null],
    ]]);

    expect($result['success'])->toBeTrue()
        ->and(IelNote::query()->pluck('title')->unique()->all())->toBe([str_repeat('a', 255)]);
});

// ─── The rules themselves ───────────────────────────────────────────

it('lets a bound in rules() win, and counts characters next to a numeric rule', function () {
    $record = new IelNote;

    expect(TextInputColumn::make('code')->rules(['max:3'])->maxLength(10)->getRules($record))->toBe(['max:3'])
        ->and(TextInputColumn::make('code')->required()->minLength(2)->getRules($record))->toBe(['required', 'min:2'])
        ->and(TextInputColumn::make('code')->rules(['numeric'])->maxLength(5)->getRules($record)[1])->toBeInstanceOf(CharacterLength::class)
        ->and(TextInputColumn::make('code')->min('0')->max('9')->getRules($record))->toBe([])
        ->and(TextInputColumn::make('code')->type('date')->min('2026-01-01')->getRules($record))->toBe([]);
});

// ─── Bulk edit ──────────────────────────────────────────────────────

it("refuses a bulk edit past a form field's maxLength(), and writes nothing", function () {
    $action = BulkEditAction::make()->fields([TextInput::make('title')->maxLength(5)]);

    expect(fn () => $action->applyTo(IelNote::all(), ['__change_title' => true, 'title' => 'abcdef']))
        ->toThrow(ValidationException::class)
        ->and(IelNote::query()->orderBy('id')->pluck('title')->all())->toBe(['One', 'Two']);

    $action->applyTo(IelNote::all(), ['__change_title' => true, 'title' => 'abcde']);

    expect(IelNote::query()->pluck('title')->unique()->all())->toBe(['abcde']);
});
