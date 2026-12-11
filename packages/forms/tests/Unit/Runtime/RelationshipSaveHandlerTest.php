<?php

declare(strict_types=1);

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Forms\Runtime\RelationshipBaseline;
use NyonCode\WireForms\Forms\Runtime\RelationshipSaveHandler;
use NyonCode\WireForms\Forms\Runtime\StaleModelException;

beforeEach(function () {
    Schema::dropIfExists('rsh_children');
    Schema::dropIfExists('rsh_parents');

    Schema::create('rsh_parents', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    Schema::create('rsh_children', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('rsh_parent_id');
        $table->string('label');
        $table->integer('sort_order')->default(0);
        $table->json('meta')->nullable();
        $table->string('secret')->nullable();
        $table->timestamps();
    });
});

afterEach(function () {
    Schema::dropIfExists('rsh_children');
    Schema::dropIfExists('rsh_parents');
});

// ─── Tests ────────────────────────────────────────────────────────────

test('saves new children via repeater relationship', function () {
    $parent = createRshParent();
    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], [
        'children' => [
            ['label' => 'Child A', 'sort_order' => 1],
            ['label' => 'Child B', 'sort_order' => 2],
        ],
    ]);

    $children = $parent->children()->get();
    expect($children)->toHaveCount(2)
        ->and($children[0]->label)->toBe('Child A')
        ->and($children[1]->label)->toBe('Child B');
});

test('updates existing children', function () {
    $parent = createRshParent();
    $child = $parent->children()->create(['label' => 'Old', 'sort_order' => 0]);

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], [
        'children' => [
            ['id' => $child->id, 'label' => 'Updated', 'sort_order' => 5],
        ],
    ]);

    $child->refresh();
    expect($child->label)->toBe('Updated')
        ->and($child->sort_order)->toBe(5);
});

test('deletes removed children', function () {
    $parent = createRshParent();
    $child1 = $parent->children()->create(['label' => 'Keep', 'sort_order' => 0]);
    $child2 = $parent->children()->create(['label' => 'Remove', 'sort_order' => 1]);

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], [
        'children' => [
            ['id' => $child1->id, 'label' => 'Keep', 'sort_order' => 0],
        ],
    ]);

    expect($parent->children()->count())->toBe(1);
});

test('editing an existing relation row applies casts (no cast bypass / corruption)', function () {
    // Regression: the update branch used a query-builder ->update() that bypasses
    // casts/mutators/events, so an 'array'-cast column bound to a PHP array wrote
    // corrupt data (Array to string conversion). Both create AND edit must persist
    // it as JSON via the model.
    //
    // Note what this test does NOT prove: the query grammar json_encodes an array
    // binding on its own, so an 'array' cast comes out identical either way. The
    // two tests below are the ones that tell the paths apart.
    $parent = createRshParent();
    $child = $parent->children()->create(['label' => 'C', 'sort_order' => 0, 'meta' => ['first']]);

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], [
        'children' => [
            ['id' => $child->id, 'label' => 'C', 'sort_order' => 0, 'meta' => ['a', 'b']],
        ],
    ]);

    $reloaded = RshChildModel::find($child->id);
    expect($reloaded->meta)->toBe(['a', 'b']);            // array cast survived the edit
    expect($reloaded->getRawOriginal('meta'))->toBeString(); // stored as JSON, not "Array"
});

test('editing an existing relation row runs casts that only the model applies', function () {
    // The sibling test above uses an 'array' cast, which a query-builder update()
    // survives by accident: the query grammar json_encodes an array binding on its
    // own. A cast whose set() transforms the value is the one that tells the two
    // paths apart — and it is the shape ('encrypted', an enum, any CastsAttributes)
    // the update branch loads the model for.
    $parent = createRshParent();
    $child = $parent->children()->create(['label' => 'C', 'sort_order' => 0, 'secret' => 'old']);

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], [
        'children' => [
            ['id' => $child->id, 'label' => 'C', 'sort_order' => 0, 'secret' => 'shh'],
        ],
    ]);

    expect(DB::table('rsh_children')->where('id', $child->id)->value('secret'))->toBe('SHH');
});

test('editing an existing relation row fires model updating and updated events', function () {
    // The delete branch has this test; the update branch did not, so a query-builder
    // ->update() — which fires nothing — passed the whole suite.
    $parent = createRshParent();
    $child = $parent->children()->create(['label' => 'Before', 'sort_order' => 0]);

    $updated = [];
    RshChildModel::updating(function (RshChildModel $model) use (&$updated) {
        $updated[] = $model->getKey();
    });

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], [
        'children' => [
            ['id' => $child->id, 'label' => 'After', 'sort_order' => 0],
        ],
    ]);

    expect($updated)->toBe([$child->id])
        ->and(RshChildModel::find($child->id)->label)->toBe('After');
});

test('handles mixed create update and delete', function () {
    $parent = createRshParent();
    $existing = $parent->children()->create(['label' => 'Existing', 'sort_order' => 0]);
    $parent->children()->create(['label' => 'ToDelete', 'sort_order' => 1]);

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], [
        'children' => [
            ['id' => $existing->id, 'label' => 'Updated', 'sort_order' => 0],
            ['label' => 'New Child', 'sort_order' => 2],
        ],
    ]);

    $children = $parent->children()->orderBy('sort_order')->get();

    expect($children)->toHaveCount(2)
        ->and($children[0]->label)->toBe('Updated')
        ->and($children[1]->label)->toBe('New Child');
});

test('applies mutate callback before save', function () {
    $parent = createRshParent();

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')
        ->relationship('children')
        ->mutateRelationshipDataBeforeSaveUsing(fn (array $data) => array_merge($data, ['sort_order' => 99]));

    $handler->save($parent, [$repeater], [
        'children' => [
            ['label' => 'Mutated'],
        ],
    ]);

    expect($parent->children()->first()->sort_order)->toBe(99);
});

test('skips repeater without relationship', function () {
    $parent = createRshParent();

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('items'); // no ->relationship()

    $handler->save($parent, [$repeater], [
        'items' => [['label' => 'foo']],
    ]);

    expect($parent->children()->count())->toBe(0);
});

test('skips non-existent relationship method', function () {
    $parent = createRshParent();

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('nonexistent')->relationship('nonexistent');

    $handler->save($parent, [$repeater], [
        'nonexistent' => [['label' => 'foo']],
    ]);

    expect(true)->toBeTrue();
});

test('handles empty items array by deleting all children', function () {
    $parent = createRshParent();
    $parent->children()->create(['label' => 'Will be deleted', 'sort_order' => 0]);

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], [
        'children' => [],
    ]);

    expect($parent->children()->count())->toBe(0);
});

test('handles missing data key gracefully', function () {
    $parent = createRshParent();
    $parent->children()->create(['label' => 'Should remain', 'sort_order' => 0]);

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], []);

    expect($parent->children()->count())->toBe(0);
});

test('delete fires model deleting and deleted events', function () {
    $parent = createRshParent();
    $child1 = $parent->children()->create(['label' => 'Keep', 'sort_order' => 0]);
    $parent->children()->create(['label' => 'Delete', 'sort_order' => 1]);

    $deletedIds = [];
    RshChildModel::deleting(function (RshChildModel $model) use (&$deletedIds) {
        $deletedIds[] = $model->getKey();
    });

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    $handler->save($parent, [$repeater], [
        'children' => [
            ['id' => $child1->id, 'label' => 'Keep', 'sort_order' => 0],
        ],
    ]);

    expect($deletedIds)->toHaveCount(1);
});

test('soft-deleted children are soft-deleted not hard-deleted', function () {
    Schema::dropIfExists('rsh_soft_children');
    Schema::create('rsh_soft_children', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('rsh_soft_parent_id');
        $table->string('label');
        $table->integer('sort_order')->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    $parent = RshSoftParentModel::create(['name' => 'Soft Parent']);
    $toRemove = $parent->softChildren()->create(['label' => 'Remove', 'sort_order' => 0]);

    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('softChildren')->relationship('softChildren');

    $handler->save($parent, [$repeater], ['softChildren' => []]);

    // Record still exists in DB (soft-deleted, not hard-deleted)
    expect(RshSoftChildModel::withTrashed()->find($toRemove->id))->not->toBeNull()
        ->and(RshSoftChildModel::withTrashed()->find($toRemove->id)->trashed())->toBeTrue();

    Schema::dropIfExists('rsh_soft_children');
});

test('a client-supplied key that matches no child is refused, never written (regression)', function () {
    $parent = createRshParent();
    $handler = new RelationshipSaveHandler;
    $repeater = Repeater::make('children')->relationship('children');

    // A client-supplied id that does NOT match any existing child is neither
    // written as a new row's primary key nor turned into a new row: it names a
    // row that was deleted since, or one that is not this parent's.
    expect(fn () => $handler->save($parent, [$repeater], [
        'children' => [
            ['id' => 999, 'label' => 'Forged', 'sort_order' => 1],
        ],
    ]))->toThrow(StaleModelException::class, 'has no "children" row with id "999"');

    expect($parent->children()->count())->toBe(0);
});

test('a value that is no key is refused, never read as a new row', function (mixed $key) {
    $parent = createRshParent();

    expect(fn () => (new RelationshipSaveHandler)->save($parent, [Repeater::make('children')->relationship('children')], [
        'children' => [['id' => $key, 'label' => 'Forged', 'sort_order' => 1]],
    ]))->toThrow(StaleModelException::class);

    expect($parent->children()->count())->toBe(0);
})->with(['false' => [false], 'blank' => [' '], 'array' => [[]], 'float' => [1.5]]);

test('a row key reads as existing, new or no key at all', function (mixed $value, mixed $expected) {
    expect(RelationshipBaseline::rowKey($value))->toBe($expected);
})->with([
    [null, null], ['', null], [0, 0], [7, 7], ['0', '0'], ['9b1d', '9b1d'],
    [' ', false], [false, false], [[], false], [1.5, false],
]);

test('a refused row carries the record, the relation and the key column', function () {
    $parent = createRshParent();

    try {
        (new RelationshipSaveHandler)->save($parent, [Repeater::make('children')->relationship('children')], [
            'children' => [['id' => 999, 'label' => 'Gone']],
        ]);
        expect()->fail('Expected StaleModelException');
    } catch (StaleModelException $e) {
        expect($e->model->is($parent))->toBeTrue()
            ->and($e->relation)->toBe('children')
            ->and($e->lockColumn)->toBe('id');
    }
});

test('with a baseline, a belongsToMany detaches only what the form was filled with', function () {
    Schema::create('rsh_tags', function (Blueprint $t) {
        $t->id();
        $t->string('label');
    });
    Schema::create('rsh_parent_tag', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('parent_id');
        $t->unsignedBigInteger('tag_id');
        $t->string('note')->nullable();
        $t->integer('position')->default(0);
    });

    [$a, $b, $c] = [RshTag::create(['label' => 'a']), RshTag::create(['label' => 'b']), RshTag::create(['label' => 'c'])];
    $parent = RshBtmParent::create(['name' => 'P']);
    $parent->tags()->attach([$a->id, $b->id]);

    // The form showed a and b. Someone else links c meanwhile; this user drops b.
    $parent->tags()->attach($c->id);

    (new RelationshipSaveHandler)->save(
        $parent,
        [Repeater::make('tags')->relationship('tags')],
        ['tags' => [['id' => $a->id, 'note' => 'kept']]],
        ['tags' => [$a->id => null, $b->id => null]],
    );

    expect($parent->tags()->orderBy('rsh_tags.id')->pluck('rsh_tags.id')->all())->toBe([$a->id, $c->id])
        ->and($parent->tags()->find($a->id)->pivot->note)->toBe('kept');

    Schema::dropIfExists('rsh_parent_tag');
    Schema::dropIfExists('rsh_tags');
});

// ─── Helpers ──────────────────────────────────────────────────────────

// ─── Persisting the order ─────────────────────────────────────────────

test('orderColumn writes each row its position, so a drag survives the reload', function () {
    // Without it, reordering is true of the browser's array and nothing else: a
    // HasMany comes back in whatever order the database returns.
    $parent = createRshParent();
    $first = $parent->children()->create(['label' => 'A', 'sort_order' => 0]);
    $second = $parent->children()->create(['label' => 'B', 'sort_order' => 1]);

    $repeater = Repeater::make('children')->relationship('children')->orderColumn('sort_order');

    // The rows arrive in the order the user dragged them into.
    (new RelationshipSaveHandler)->save($parent, [$repeater], [
        'children' => [
            ['id' => $second->id, 'label' => 'B'],
            ['id' => $first->id, 'label' => 'A'],
        ],
    ]);

    expect($second->fresh()->sort_order)->toBe(0)
        ->and($first->fresh()->sort_order)->toBe(1);
});

test('orderColumn numbers created rows too, from zero', function () {
    $parent = createRshParent();

    $repeater = Repeater::make('children')->relationship('children')->orderColumn('sort_order');

    (new RelationshipSaveHandler)->save($parent, [$repeater], [
        'children' => [['label' => 'A'], ['label' => 'B'], ['label' => 'C']],
    ]);

    expect($parent->children()->orderBy('sort_order')->pluck('label')->all())
        ->toBe(['A', 'B', 'C'])
        ->and($parent->children()->orderBy('sort_order')->pluck('sort_order')->all())
        ->toBe([0, 1, 2]);
});

test('the position outlives a mutator that rewrites the row', function () {
    // Numbered after the mutator runs, so a mutator cannot overwrite it — and it
    // still reaches both the create and the update branch.
    $parent = createRshParent();

    $repeater = Repeater::make('children')
        ->relationship('children')
        ->orderColumn('sort_order')
        ->mutateRelationshipDataBeforeSaveUsing(fn (array $d) => ['label' => strtoupper($d['label']), 'sort_order' => 99]);

    (new RelationshipSaveHandler)->save($parent, [$repeater], [
        'children' => [['label' => 'a'], ['label' => 'b']],
    ]);

    expect($parent->children()->orderBy('sort_order')->pluck('sort_order')->all())->toBe([0, 1]);
});

test('a repeater without orderColumn writes no position at all', function () {
    $parent = createRshParent();
    $child = $parent->children()->create(['label' => 'A', 'sort_order' => 7]);

    (new RelationshipSaveHandler)->save($parent, [Repeater::make('children')->relationship('children')], [
        'children' => [['id' => $child->id, 'label' => 'A']],
    ]);

    // Untouched: opting in is what turns the column on.
    expect($child->fresh()->sort_order)->toBe(7);
});

function createRshParent(): Model
{
    return RshParentModel::create(['name' => 'Parent 1']);
}

test('syncs a belongsToMany repeater: applies the mutator and skips malformed rows', function () {
    Schema::create('rsh_tags', function (Blueprint $t) {
        $t->id();
        $t->string('label');
    });
    Schema::create('rsh_parent_tag', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('parent_id');
        $t->unsignedBigInteger('tag_id');
        $t->string('note')->nullable();
    });

    $tag = RshTag::create(['label' => 'x']);
    $parent = RshBtmParent::create(['name' => 'P']);

    // A spy mutator records every row it is handed. The order of the guards is
    // the contract: a non-array row is skipped BEFORE the mutator (so the spy
    // never sees it), while a row missing the related key is mutated first and
    // skipped AFTER.
    $seen = [];
    $repeater = Repeater::make('tags')
        ->relationship('tags')
        ->mutateRelationshipDataBeforeSaveUsing(function (array $d) use (&$seen) {
            $seen[] = $d;

            return array_merge($d, ['note' => 'mutated']);
        });

    (new RelationshipSaveHandler)->save($parent, [$repeater], [
        'tags' => [
            ['id' => $tag->id],           // valid: mutated, then synced
            'not-an-array',               // skipped before the mutator
            ['note' => 'no related key'], // mutated, then skipped (no related id)
        ],
    ]);

    // The mutator saw the two array rows, never the string, proving the
    // non-array guard runs first.
    expect($seen)->toHaveCount(2)
        ->and($seen[0])->toBe(['id' => $tag->id]);

    // Only the row that kept a related id was written to the pivot, carrying the
    // mutator's note.
    $pivot = DB::table('rsh_parent_tag')->get();
    expect($pivot)->toHaveCount(1)
        ->and((int) $pivot->first()->tag_id)->toBe($tag->id)
        ->and($pivot->first()->note)->toBe('mutated');

    Schema::dropIfExists('rsh_parent_tag');
    Schema::dropIfExists('rsh_tags');
});

test('orderColumn on a belongsToMany repeater is a pivot column, numbered past skipped rows', function () {
    Schema::create('rsh_tags', function (Blueprint $t) {
        $t->id();
        $t->string('label');
    });
    Schema::create('rsh_parent_tag', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('parent_id');
        $t->unsignedBigInteger('tag_id');
        $t->string('note')->nullable();
        $t->integer('position')->default(0);
    });

    $one = RshTag::create(['label' => 'one']);
    $two = RshTag::create(['label' => 'two']);
    $parent = RshBtmParent::create(['name' => 'P']);

    $repeater = Repeater::make('tags')->relationship('tags')->orderColumn('position');

    (new RelationshipSaveHandler)->save($parent, [$repeater], [
        'tags' => [
            ['id' => $two->id],
            ['note' => 'no related key'],  // not synced, and must not eat a position
            ['id' => $one->id],
        ],
    ]);

    $pivot = DB::table('rsh_parent_tag')->orderBy('position')->get();

    expect($pivot)->toHaveCount(2)
        ->and((int) $pivot[0]->tag_id)->toBe($two->id)
        ->and((int) $pivot[0]->position)->toBe(0)
        ->and((int) $pivot[1]->tag_id)->toBe($one->id)
        // 1, not 2: the skipped row leaves no hole in the stored order.
        ->and((int) $pivot[1]->position)->toBe(1);

    Schema::dropIfExists('rsh_parent_tag');
    Schema::dropIfExists('rsh_tags');
});

class RshParentModel extends Model
{
    protected $table = 'rsh_parents';

    protected $guarded = [];

    public function children(): HasMany
    {
        return $this->hasMany(RshChildModel::class, 'rsh_parent_id');
    }
}

class RshChildModel extends Model
{
    protected $table = 'rsh_children';

    protected $guarded = [];

    protected $casts = ['meta' => 'array', 'secret' => RshUpperCast::class];
}

/**
 * A cast whose set() actually transforms the value. Unlike an 'array' cast — which
 * the query grammar happens to json_encode on an update() anyway — this one only
 * runs when the value passes through the model.
 *
 * @implements CastsAttributes<string, string>
 */
class RshUpperCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return is_string($value) ? strtoupper($value) : $value;
    }
}

class RshTag extends Model
{
    protected $table = 'rsh_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class RshBtmParent extends Model
{
    protected $table = 'rsh_parents';

    protected $guarded = [];

    /** @return BelongsToMany<RshTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RshTag::class, 'rsh_parent_tag', 'parent_id', 'tag_id')->withPivot('note', 'position');
    }
}

class RshSoftChildModel extends Model
{
    use SoftDeletes;

    protected $table = 'rsh_soft_children';

    protected $guarded = [];
}

class RshSoftParentModel extends Model
{
    protected $table = 'rsh_parents';

    protected $guarded = [];

    public function softChildren(): HasMany
    {
        return $this->hasMany(RshSoftChildModel::class, 'rsh_soft_parent_id');
    }
}
