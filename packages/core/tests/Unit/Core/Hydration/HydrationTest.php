<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use NyonCode\WireCore\Core\Hydration\CastResolver;
use NyonCode\WireCore\Core\Hydration\Dehydrator;
use NyonCode\WireCore\Core\Hydration\MutationPipeline;
use NyonCode\WireCore\Core\Hydration\ValueTransformer;

// =============================================================================
// ValueTransformer - transform()
// =============================================================================

it('transforms value to string cast', function () {
    $transformer = new ValueTransformer;

    expect($transformer->transform(123, 'string'))->toBe('123')
        ->and($transformer->transform(45.6, 'string'))->toBe('45.6');
});

it('transforms value to int cast', function () {
    $transformer = new ValueTransformer;

    expect($transformer->transform('42', 'int'))->toBe(42)
        ->and($transformer->transform(3.7, 'int'))->toBe(3);
});

it('transforms value to float cast', function () {
    $transformer = new ValueTransformer;

    expect($transformer->transform('3.14', 'float'))->toBe(3.14)
        ->and($transformer->transform(5, 'float'))->toBe(5.0);
});

it('transforms value to bool cast', function () {
    $transformer = new ValueTransformer;

    expect($transformer->transform(1, 'bool'))->toBeTrue()
        ->and($transformer->transform(0, 'bool'))->toBeFalse()
        ->and($transformer->transform('', 'bool'))->toBeFalse();
});

it('transforms Eloquent cast aliases', function () {
    $transformer = new ValueTransformer;

    expect($transformer->transform(1, 'boolean'))->toBeTrue()
        ->and($transformer->transform('42', 'integer'))->toBe(42)
        ->and($transformer->transform('3.14', 'double'))->toBe(3.14)
        ->and($transformer->transform('2024-06-15', 'datetime:Y-m-d'))->toBe('2024-06-15');
});

it('transforms value to array cast from json string', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->transform('{"foo":"bar"}', 'array');

    expect($result)->toBe(['foo' => 'bar']);
});

it('transforms value to array cast from non-string', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->transform(['a', 'b'], 'array');

    expect($result)->toBe(['a', 'b']);
});

it('transforms value to json cast from json string', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->transform('["x","y"]', 'json');

    expect($result)->toBe(['x', 'y']);
});

it('transforms Carbon value to datetime cast', function () {
    $transformer = new ValueTransformer;
    $carbon = Carbon::parse('2024-06-15 10:30:00');

    $result = $transformer->transform($carbon, 'datetime');

    expect($result)->toBe($carbon->toISOString());
});

it('transforms non-Carbon value to datetime cast as string', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->transform('2024-06-15', 'datetime');

    expect($result)->toBe('2024-06-15');
});

it('transforms Carbon value to date cast', function () {
    $transformer = new ValueTransformer;
    $carbon = Carbon::parse('2024-06-15');

    $result = $transformer->transform($carbon, 'date');

    expect($result)->toBe($carbon->toISOString());
});

it('transforms Carbon value to timestamp cast', function () {
    $transformer = new ValueTransformer;
    $carbon = Carbon::parse('2024-06-15 10:30:00');

    $result = $transformer->transform($carbon, 'timestamp');

    expect($result)->toBe($carbon->getTimestamp());
});

it('transforms non-Carbon value to timestamp cast as int', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->transform(1718450000, 'timestamp');

    expect($result)->toBe(1718450000);
});

it('transforms Collection value to collection cast', function () {
    $transformer = new ValueTransformer;
    $collection = Collection::make([1, 2, 3]);

    $result = $transformer->transform($collection, 'collection');

    expect($result)->toBe([1, 2, 3]);
});

it('transforms non-Collection value to collection cast as array', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->transform(['a', 'b'], 'collection');

    expect($result)->toBe(['a', 'b']);
});

it('transforms null to null for all cast types', function () {
    $transformer = new ValueTransformer;

    $casts = ['string', 'int', 'float', 'bool', 'array', 'json', 'datetime', 'date', 'timestamp', 'collection'];

    foreach ($casts as $cast) {
        expect($transformer->transform(null, $cast))->toBeNull("Failed for cast: {$cast}");
    }
});

// =============================================================================
// ValueTransformer - reverseTransform()
// =============================================================================

it('leaves an array value intact for an array cast (Eloquent encodes it once)', function () {
    // Pre-encoding to a JSON string here caused Model::setAttribute()'s 'array'
    // cast to encode a second time, persisting a double-encoded column.
    $transformer = new ValueTransformer;

    $result = $transformer->reverseTransform(['foo' => 'bar'], 'array');

    expect($result)->toBe(['foo' => 'bar']);
});

it('leaves an array value intact for a json cast (Eloquent encodes it once)', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->reverseTransform(['x', 'y'], 'json');

    expect($result)->toBe(['x', 'y']);
});

it('reverse transforms datetime string to Carbon instance', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->reverseTransform('2024-06-15 10:30:00', 'datetime');

    expect($result)->toBeInstanceOf(Carbon::class)
        ->and($result->toDateTimeString())->toBe('2024-06-15 10:30:00');
});

it('reverse transforms date string to Carbon instance', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->reverseTransform('2024-06-15', 'date');

    expect($result)->toBeInstanceOf(Carbon::class)
        ->and($result->toDateString())->toBe('2024-06-15');
});

it('reverse transforms timestamp to Carbon instance', function () {
    $transformer = new ValueTransformer;
    $timestamp = 1718450000;

    $result = $transformer->reverseTransform($timestamp, 'timestamp');

    expect($result)->toBeInstanceOf(Carbon::class)
        ->and($result->getTimestamp())->toBe($timestamp);
});

it('reverse transforms array to Collection with collection cast', function () {
    $transformer = new ValueTransformer;

    $result = $transformer->reverseTransform([1, 2, 3], 'collection');

    expect($result)->toBeInstanceOf(Collection::class)
        ->and($result->all())->toBe([1, 2, 3]);
});

it('reverse transforms an empty form input to null for numeric and date casts', function (string $cast) {
    expect((new ValueTransformer)->reverseTransform('', $cast))->toBeNull();
})->with(['int', 'integer', 'float', 'decimal:2', 'datetime', 'date', 'immutable_datetime', 'timestamp']);

it('reverse transforms an unparseable date to null instead of throwing', function () {
    expect((new ValueTransformer)->reverseTransform('not a date', 'datetime'))->toBeNull();
});

it('reverse transforms a DateTimeInterface for a datetime cast without stringifying it', function () {
    $result = (new ValueTransformer)->reverseTransform(new DateTimeImmutable('2024-06-15 10:30:00'), 'datetime');

    expect($result)->toBeInstanceOf(Carbon::class)
        ->and($result->toDateTimeString())->toBe('2024-06-15 10:30:00');
});

it('keeps a Collection passed to a collection cast', function () {
    $result = (new ValueTransformer)->reverseTransform(collect([1, 2]), 'collection');

    expect($result)->toBeInstanceOf(Collection::class)
        ->and($result->all())->toBe([1, 2]);
});

it('keeps a numeric zero for an int cast', function () {
    expect((new ValueTransformer)->reverseTransform('0', 'int'))->toBe(0);
});

// =============================================================================
// CastResolver
// =============================================================================

it('resolves a single cast for a model attribute', function () {
    $model = new class extends Model
    {
        protected $casts = ['is_active' => 'boolean', 'metadata' => 'array', 'amount' => 'float'];
    };

    $resolver = new CastResolver;

    expect($resolver->resolve(get_class($model), 'is_active'))->toBe('boolean')
        ->and($resolver->resolve(get_class($model), 'metadata'))->toBe('array')
        ->and($resolver->resolve(get_class($model), 'amount'))->toBe('float');
});

it('returns null for non-existent attribute cast', function () {
    $model = new class extends Model
    {
        protected $casts = ['is_active' => 'boolean'];
    };

    $resolver = new CastResolver;

    expect($resolver->resolve(get_class($model), 'non_existent'))->toBeNull();
});

it('resolves all casts for a model', function () {
    $model = new class extends Model
    {
        protected $casts = ['is_active' => 'boolean', 'metadata' => 'array', 'amount' => 'float'];
    };

    $resolver = new CastResolver;
    $casts = $resolver->resolveAll(get_class($model));

    expect($casts)->toHaveKey('is_active', 'boolean')
        ->toHaveKey('metadata', 'array')
        ->toHaveKey('amount', 'float');
});

it('resolves protected casts method definitions when getCasts omits them', function () {
    $model = new class extends Model
    {
        public function getCasts()
        {
            return [];
        }

        /**
         * @return array<string, string>
         */
        protected function casts(): array
        {
            return ['is_active' => 'boolean'];
        }
    };

    $resolver = new CastResolver;

    expect($resolver->resolve(get_class($model), 'is_active'))->toBe('boolean');
});

it('checks if a model has a cast for an attribute', function () {
    $model = new class extends Model
    {
        protected $casts = ['is_active' => 'boolean', 'metadata' => 'array'];
    };

    $resolver = new CastResolver;

    expect($resolver->hasCast(get_class($model), 'is_active'))->toBeTrue()
        ->and($resolver->hasCast(get_class($model), 'metadata'))->toBeTrue()
        ->and($resolver->hasCast(get_class($model), 'unknown'))->toBeFalse();
});

it('resolves array-form casts from the casts method as Eloquent does', function () {
    $model = new class extends Model
    {
        /**
         * @return array<string, mixed>
         */
        protected function casts(): array
        {
            return [
                'tags' => [AsCollection::class, Collection::class],
                'flags' => [AsArrayObject::class],
                'is_active' => 'boolean',
            ];
        }
    };

    $resolver = new CastResolver;

    expect($resolver->resolve(get_class($model), 'tags'))
        ->toBe(AsCollection::class.':'.Collection::class)
        ->and($resolver->resolve(get_class($model), 'flags'))->toBe(AsArrayObject::class)
        ->and($resolver->resolve(get_class($model), 'is_active'))->toBe('boolean');
});

it('dehydrates a model whose casts method uses the array form', function () {
    $model = new class extends Model
    {
        /**
         * @return array<string, mixed>
         */
        protected function casts(): array
        {
            return ['tags' => [AsCollection::class, Collection::class]];
        }
    };

    (new Dehydrator(new ValueTransformer, new CastResolver))->dehydrate(['name' => 'Amelia', 'tags' => ['a']], $model);

    expect($model->getAttributes()['name'])->toBe('Amelia');
});

it('instantiates a model once per class however many attributes it resolves', function () {
    $model = new class extends Model
    {
        public static int $built = 0;

        protected $casts = ['is_active' => 'boolean'];

        public function __construct(array $attributes = [])
        {
            self::$built++;
            parent::__construct($attributes);
        }
    };

    $class = get_class($model);
    $class::$built = 0;
    $resolver = new CastResolver;

    $resolver->resolve($class, 'is_active');
    $resolver->resolve($class, 'name');
    $resolver->hasCast($class, 'other');

    expect($class::$built)->toBe(1);
});

// =============================================================================
// MutationPipeline
// =============================================================================

it('applies a single before mutation', function () {
    $pipeline = new MutationPipeline;
    $pipeline->before(fn (mixed $value, string $attribute) => strtoupper($value));

    $result = $pipeline->applyBefore('hello', 'name');

    expect($result)->toBe('HELLO');
});

it('applies a single after mutation', function () {
    $pipeline = new MutationPipeline;
    $pipeline->after(fn (mixed $value, string $attribute) => trim($value));

    $result = $pipeline->applyAfter('  hello  ', 'name');

    expect($result)->toBe('hello');
});

it('applies multiple before mutations in order', function () {
    $pipeline = new MutationPipeline;
    $pipeline->before(
        fn (mixed $value, string $attribute) => $value.'_first',
        fn (mixed $value, string $attribute) => $value.'_second',
    );

    $result = $pipeline->applyBefore('start', 'field');

    expect($result)->toBe('start_first_second');
});

it('applies multiple after mutations in order', function () {
    $pipeline = new MutationPipeline;
    $pipeline->after(
        fn (mixed $value, string $attribute) => $value * 2,
        fn (mixed $value, string $attribute) => $value + 1,
    );

    $result = $pipeline->applyAfter(5, 'amount');

    expect($result)->toBe(11);
});

it('supports method chaining for before and after', function () {
    $pipeline = new MutationPipeline;

    $result = $pipeline
        ->before(fn (mixed $value, string $attribute) => $value.'_before')
        ->after(fn (mixed $value, string $attribute) => $value.'_after');

    expect($result)->toBeInstanceOf(MutationPipeline::class);
    expect($pipeline->applyBefore('x', 'attr'))->toBe('x_before');
    expect($pipeline->applyAfter('y', 'attr'))->toBe('y_after');
});

it('passes attribute name correctly to before mutations', function () {
    $pipeline = new MutationPipeline;
    $pipeline->before(fn (mixed $value, string $attribute) => "{$attribute}:{$value}");

    $result = $pipeline->applyBefore('test', 'my_field');

    expect($result)->toBe('my_field:test');
});

it('passes attribute name correctly to after mutations', function () {
    $pipeline = new MutationPipeline;
    $pipeline->after(fn (mixed $value, string $attribute) => "{$attribute}={$value}");

    $result = $pipeline->applyAfter('42', 'score');

    expect($result)->toBe('score=42');
});

it('returns value unchanged when no before mutations registered', function () {
    $pipeline = new MutationPipeline;

    $result = $pipeline->applyBefore('unchanged', 'field');

    expect($result)->toBe('unchanged');
});

it('returns value unchanged when no after mutations registered', function () {
    $pipeline = new MutationPipeline;

    $result = $pipeline->applyAfter('unchanged', 'field');

    expect($result)->toBe('unchanged');
});

it('keeps before and after mutations independent', function () {
    $pipeline = new MutationPipeline;
    $pipeline->before(fn (mixed $value, string $attribute) => $value.'_before');
    $pipeline->after(fn (mixed $value, string $attribute) => $value.'_after');

    expect($pipeline->applyBefore('x', 'f'))->toBe('x_before');
    expect($pipeline->applyAfter('x', 'f'))->toBe('x_after');
});

// =============================================================================
// Dehydrator (state → model)
//
// The write direction of the engine, and until 2026-09-02 the only part of
// Hydration/ with no test of its own: it was reached through the forms save
// path and nowhere else. That is what let a whole public method sit here
// unreachable — see the class docblock.
// =============================================================================

it('applies a state array to a model, through the attribute casts', function () {
    $model = new class extends Model
    {
        protected $casts = ['is_active' => 'boolean', 'amount' => 'float'];
    };

    $dehydrator = new Dehydrator(new ValueTransformer, new CastResolver);
    $dehydrator->dehydrate(['name' => 'Amelia', 'is_active' => '1', 'amount' => '12.5'], $model);

    // Read the RAW attributes, not getAttribute(): Eloquent applies a scalar
    // cast when reading, so `getAttribute('amount') === 12.5` is true whether or
    // not this class converted anything — a test asserting that would pass with
    // the conversion deleted. What the conversion decides is the value that goes
    // to the database: a float, not the string the form sent.
    $raw = $model->getAttributes();

    expect($raw['name'])->toBe('Amelia')
        ->and($raw['is_active'])->toBeTrue()
        ->and($raw['amount'])->toBe(12.5)
        ->and($model->getAttribute('amount'))->toBe(12.5);
});

it('sets and never saves', function () {
    // The property the whole class is shaped around: a caller applies state,
    // runs its own hooks, and decides whether the write happens at all.
    $model = new class extends Model
    {
        public bool $saved = false;

        public function save(array $options = []): bool
        {
            return $this->saved = true;
        }
    };

    (new Dehydrator(new ValueTransformer, new CastResolver))->dehydrate(['name' => 'Amelia'], $model);

    expect($model->saved)->toBeFalse()
        ->and($model->isDirty('name'))->toBeTrue();
});

it('leaves a key it has no cast for exactly as it arrived', function () {
    $model = new class extends Model {};

    (new Dehydrator(new ValueTransformer, new CastResolver))->dehydrate(['tags' => ['a', 'b']], $model);

    expect($model->getAttribute('tags'))->toBe(['a', 'b']);
});

it('treats a dotted key as an attribute name, not a relation path', function () {
    // Deliberate, and the reason a branch was removed here: writing back through
    // a relation is BelongsToSelect's job, with a documented matrix. This class
    // used to walk the path, set the attribute on the related model and leave it
    // unsaved — a silent lost write for anyone who reached it.
    $model = new class extends Model {};

    (new Dehydrator(new ValueTransformer, new CastResolver))->dehydrate(['company.name' => 'Globex'], $model);

    expect($model->getAttribute('company.name'))->toBe('Globex');
});
