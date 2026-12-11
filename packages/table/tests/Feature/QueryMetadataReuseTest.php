<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Core\Metadata\MetadataRegistry;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Services\TableQueryService;
use NyonCode\WireTable\Table;

/*
 * What a model's metadata is, and what its relations join to, is a fact about
 * its class. It was rebuilt for every query — every render, poll, count and
 * export — and every relation a column names was called again to learn it.
 */
class QmrOwner extends Model
{
    protected $table = 'qmr_owners';

    protected $guarded = [];

    public $timestamps = false;
}

class QmrRow extends Model
{
    public static int $probes = 0;

    protected $table = 'qmr_rows';

    protected $guarded = [];

    public $timestamps = false;

    public function owner(): BelongsTo
    {
        static::$probes++;

        return $this->belongsTo(QmrOwner::class, 'owner_id');
    }
}

beforeEach(function () {
    Schema::create('qmr_owners', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });
    Schema::create('qmr_rows', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('owner_id');
    });

    QmrRow::$probes = 0;
});

afterEach(function () {
    Schema::dropIfExists('qmr_rows');
    Schema::dropIfExists('qmr_owners');
});

it('learns a model and its relations once, into the shared registry', function () {
    $table = Table::make()->model(QmrRow::class)->columns([TextColumn::make('owner.name')->sortable()]);

    (new TableQueryService)->buildQuery(QmrRow::query(), $table, sortColumn: 'owner.name');
    $learned = QmrRow::$probes;

    (new TableQueryService)->buildQuery(QmrRow::query(), $table, sortColumn: 'owner.name');

    expect(app(MetadataRegistry::class)->hasModel(QmrRow::class))->toBeTrue()
        ->and(app(MetadataRegistry::class)->getRelation(QmrRow::class, 'owner'))->not->toBeNull()
        ->and($learned)->toBeGreaterThan(0)
        // Not learned again: the one call is the sort building its subquery from
        // the relation, as whereHas() does on every query.
        ->and(QmrRow::$probes - $learned)->toBe(1);
});

it('still joins the relation on a later query', function () {
    $table = Table::make()->model(QmrRow::class)->columns([TextColumn::make('owner.name')->sortable()]);

    (new TableQueryService)->buildQuery(QmrRow::query(), $table, sortColumn: 'owner.name');
    $sql = (new TableQueryService)->buildQuery(QmrRow::query(), $table, sortColumn: 'owner.name')->toSql();

    expect($sql)->toContain('qmr_owners');
});
