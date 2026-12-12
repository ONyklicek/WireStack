<?php

declare(strict_types=1);

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Forms\Runtime\RelationshipSaveHandler;
use NyonCode\WireForms\Forms\Runtime\StaleModelException;

/*
 * Saving a relationship repeater reads the rows it updates in one query, not
 * one each: every row the relation holds is read once, up front, and locked
 * for the rest of the save — whatever code of the application's own runs
 * between two saves (a listener, an observer, an event class, a save()
 * override, a mutator, a setter or custom cast of a filled attribute). A key
 * the relation does not hold, loosely equal or not, is refused.
 */

beforeEach(function () {
    Schema::dropIfExists('rsr_lines');
    Schema::dropIfExists('rsr_orders');
    Schema::create('rsr_orders', function (Blueprint $table) {
        $table->id();
    });
    Schema::create('rsr_lines', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('rsr_order_id');
        $table->string('label');
        $table->integer('qty')->default(0);
        $table->timestamps();
    });
});

afterEach(function () {
    Event::forget('eloquent.*');
    RsrObservedLine::flushEventListeners();
});

/** @return array{0: RsrOrder, 1: array<int, array<string, mixed>>} */
function rsrOrder(string $lineClass = RsrLine::class, int $lines = 4): array
{
    RsrOrder::$lineClass = $lineClass;
    $order = RsrOrder::query()->create();

    $items = [];
    for ($i = 1; $i <= $lines; $i++) {
        $line = $order->lines()->create(['label' => 'L'.$i, 'qty' => $i]);
        $items[] = ['id' => $line->id, 'label' => 'L'.$i, 'qty' => $i];
    }

    return [$order, $items];
}

/**
 * @param  array<int, array<string, mixed>>  $items
 * @return array<int, string> the SQL the save ran
 */
function rsrSave(RsrOrder $order, array $items, ?Repeater $repeater = null): array
{
    $repeater ??= Repeater::make('lines')->relationship('lines');

    DB::flushQueryLog();
    DB::enableQueryLog();
    (new RelationshipSaveHandler)->save($order, [$repeater], ['lines' => $items]);
    DB::disableQueryLog();

    return array_column(DB::getQueryLog(), 'query');
}

/** @param  array<int, string>  $sql */
function rsrRowReads(array $sql): int
{
    return count(array_filter($sql, fn (string $q): bool => str_starts_with($q, 'select * from "rsr_lines"')));
}

it('reads the rows it updates in one query', function () {
    [$order, $items] = rsrOrder();
    $items[1]['qty'] = 20;
    $items[3]['label'] = 'Changed';

    $sql = rsrSave($order, $items);

    expect(rsrRowReads($sql))->toBe(1)
        ->and(count(array_filter($sql, fn ($q) => str_starts_with($q, 'update'))))->toBe(2)
        ->and(RsrLine::query()->orderBy('id')->pluck('qty')->all())->toBe([1, 20, 3, 4])
        ->and(RsrLine::query()->orderBy('id')->pluck('label')->all())->toBe(['L1', 'L2', 'L3', 'Changed']);
});

it('creates, keeps and deletes exactly as before', function () {
    [$order, $items] = rsrOrder();
    unset($items[0]);
    $items[] = ['label' => 'New', 'qty' => 9];
    $items = array_values($items);

    $sql = rsrSave($order, $items);

    expect(rsrRowReads($sql))->toBe(1) // the one locked read serves the updates and the delete
        ->and(RsrLine::query()->orderBy('id')->pluck('label')->all())->toBe(['L2', 'L3', 'L4', 'New']);
});

it('writes a row the items name twice from the one read', function () {
    [$order, $items] = rsrOrder(lines: 2);
    $items[] = ['id' => (string) $items[0]['id'], 'label' => 'Second write', 'qty' => 7];

    $sql = rsrSave($order, $items);

    expect(rsrRowReads($sql))->toBe(1)
        ->and(RsrLine::query()->find($items[0]['id'])->label)->toBe('Second write');
});

it('refuses a key only loosely equal to one the relation holds', function () {
    [$order, $items] = rsrOrder(lines: 2);
    // '01' is not a key the relation holds: refused, and nothing is written.
    $items[0]['id'] = '0'.$items[0]['id'];
    $items[0]['label'] = 'Written';

    expect(fn () => rsrSave($order, $items))->toThrow(StaleModelException::class)
        ->and(RsrLine::query()->orderBy('id')->pluck('label')->all())->toBe(['L1', 'L2']);
});

it('reads the rows once when the model has a listener', function () {
    [$order, $items] = rsrOrder(lines: 3);
    $events = [];
    Event::listen('eloquent.*', function (string $name, array $payload) use (&$events): void {
        if ($payload[0] instanceof RsrLine) {
            $events[] = strtok($name, ':').'#'.$payload[0]->getKey();
        }
    });

    $sql = rsrSave($order, $items);

    expect(rsrRowReads($sql))->toBe(1)
        ->and($events)->toBe([
            'eloquent.retrieved#1', 'eloquent.retrieved#2', 'eloquent.retrieved#3',
            'eloquent.saving#1', 'eloquent.saved#1',
            'eloquent.saving#2', 'eloquent.saved#2',
            'eloquent.saving#3', 'eloquent.saved#3',
        ]);
});

it('leaves what a listener wrote to a later row the form did not change', function () {
    [$order, $items] = rsrOrder(RsrObservedLine::class, lines: 2);
    // Saving the first row moves the second one's qty in the database.
    RsrObservedLine::saved(function (RsrObservedLine $line): void {
        if ($line->label === 'L1') {
            RsrObservedLine::query()->whereKey($line->id + 1)->update(['qty' => 99]);
        }
    });

    $sql = rsrSave($order, $items);

    // Read before the listener ran, the second row is not dirty — the form left
    // its 2 as it was — so the listener's 99 stands.
    expect(rsrRowReads($sql))->toBe(1)
        ->and(RsrObservedLine::query()->orderBy('id')->pluck('qty')->all())->toBe([1, 99]);
});

it('reads the rows once under a mutator', function () {
    [$order, $items] = rsrOrder(lines: 3);
    $repeater = Repeater::make('lines')->relationship('lines')
        ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => $data);

    expect(rsrRowReads(rsrSave($order, $items, $repeater)))->toBe(1);
});

it('reads the rows once when the model saves itself', function () {
    [$order, $items] = rsrOrder(RsrSelfSavingLine::class, lines: 3);

    expect(rsrRowReads(rsrSave($order, $items)))->toBe(1);
});

it('reads the rows once when the model dispatches event classes', function () {
    [$order, $items] = rsrOrder(RsrEventLine::class, lines: 3);

    expect(rsrRowReads(rsrSave($order, $items)))->toBe(1);
});

class RsrOrder extends Model
{
    protected $table = 'rsr_orders';

    protected $guarded = [];

    public $timestamps = false;

    /** @var class-string<Model> */
    public static string $lineClass = RsrLine::class;

    public function lines(): HasMany
    {
        return $this->hasMany(self::$lineClass, 'rsr_order_id');
    }
}

class RsrLine extends Model
{
    protected $table = 'rsr_lines';

    protected $guarded = [];
}

class RsrObservedLine extends Model
{
    protected $table = 'rsr_lines';

    protected $guarded = [];
}

class RsrSelfSavingLine extends Model
{
    protected $table = 'rsr_lines';

    protected $guarded = [];

    public function save(array $options = []): bool
    {
        return parent::save($options);
    }
}

class RsrLineSaved
{
    public function __construct(public RsrEventLine $line) {}
}

class RsrEventLine extends Model
{
    protected $table = 'rsr_lines';

    protected $guarded = [];

    /** @var array<string, class-string> */
    protected $dispatchesEvents = ['saved' => RsrLineSaved::class];
}

it('refuses a key that is neither an integer nor a string', function () {
    [$order, $items] = rsrOrder(lines: 2);
    $items[0]['id'] = (float) $items[0]['id'];
    $items[0]['label'] = 'Float key';

    expect(fn () => rsrSave($order, $items))->toThrow(StaleModelException::class)
        ->and(RsrLine::query()->orderBy('id')->pluck('label')->all())->toBe(['L1', 'L2']);
});

/** Saving L1 moves the next row's qty to 99 in the database, from a setter. */
function rsrMoveNextRow(int|string|null $id, mixed $label): void
{
    if ($label === 'L1' && $id !== null) {
        RsrLine::query()->whereKey((int) $id + 1)->update(['qty' => 99]);
    }
}

class RsrSetterLine extends Model
{
    protected $table = 'rsr_lines';

    protected $guarded = [];

    public function setLabelAttribute(mixed $value): void
    {
        rsrMoveNextRow($this->getKey(), $value);
        $this->attributes['label'] = $value;
    }
}

class RsrAttributeSetterLine extends Model
{
    protected $table = 'rsr_lines';

    protected $guarded = [];

    protected function label(): Attribute
    {
        return Attribute::make(set: function (mixed $value): mixed {
            rsrMoveNextRow($this->getKey(), $value);

            return $value;
        });
    }
}

class RsrMovingLabel implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        rsrMoveNextRow($model->getKey(), $value);

        return $value;
    }
}

class RsrCastLine extends Model
{
    protected $table = 'rsr_lines';

    protected $guarded = [];

    protected $casts = ['label' => RsrMovingLabel::class];
}

it('leaves what a setter wrote to a later row the form did not change', function (string $lineClass) {
    [$order, $items] = rsrOrder($lineClass, lines: 2);

    $sql = rsrSave($order, $items);

    // Read before the setter ran, the second row is not dirty — the form left
    // its 2 as it was — so the setter's 99 stands.
    expect(RsrLine::query()->orderBy('id')->pluck('qty')->all())->toBe([1, 99])
        ->and(rsrRowReads($sql))->toBe(1);
})->with([
    'a set mutator' => RsrSetterLine::class,
    'an Attribute setter' => RsrAttributeSetterLine::class,
    'a custom cast' => RsrCastLine::class,
]);

enum RsrLabel: string
{
    case L1 = 'L1';
    case L2 = 'L2';
    case L3 = 'L3';
}

class RsrPlainCastLine extends Model
{
    protected $table = 'rsr_lines';

    protected $guarded = [];

    protected $casts = ['qty' => 'integer', 'label' => RsrLabel::class, 'created_at' => 'datetime:Y-m-d'];

    /** A setter of a column the form does not fill. */
    public function setUpdatedNoteAttribute(mixed $value): void
    {
        $this->attributes['updated_note'] = $value;
    }
}

it('keeps the one read for built-in and enum casts, and setters of columns the form does not fill', function () {
    [$order, $items] = rsrOrder(RsrPlainCastLine::class, lines: 3);

    expect(rsrRowReads(rsrSave($order, $items)))->toBe(1);
});
