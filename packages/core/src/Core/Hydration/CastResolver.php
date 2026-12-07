<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Hydration;

use Closure;
use Illuminate\Database\Eloquent\Model;
use ReflectionClass;

/**
 * Resolves Laravel cast definitions from Eloquent models.
 */
final class CastResolver
{
    /**
     * Cast maps already resolved by this instance, keyed by model class.
     *
     * A save resolves one attribute at a time; without this every attribute
     * instantiated the model and reflected on it again.
     *
     * @var array<class-string<Model>, array<string, string>>
     */
    private array $resolved = [];

    /**
     * Get the cast type for a specific attribute on a model.
     *
     * @param  class-string<Model>  $modelClass
     */
    public function resolve(string $modelClass, string $attribute): ?string
    {
        $casts = $this->resolveAll($modelClass);

        return $casts[$attribute] ?? null;
    }

    /**
     * Get all cast definitions for a model.
     *
     * @param  class-string<Model>  $modelClass
     * @return array<string, string>
     */
    public function resolveAll(string $modelClass): array
    {
        if (isset($this->resolved[$modelClass])) {
            return $this->resolved[$modelClass];
        }

        /** @var Model $model */
        $model = new $modelClass;

        return $this->resolved[$modelClass] = array_merge($model->getCasts(), $this->resolveMethodCasts($model));
    }

    /**
     * Resolve Laravel 11+ style cast definitions on Laravel versions where
     * Eloquent does not merge the casts() method into getCasts().
     *
     * @return array<string, string>
     */
    private function resolveMethodCasts(Model $model): array
    {
        // Eloquent's casts() method only exists on Laravel 11+. Detect it via
        // reflection (which also sees the protected method) so this stays a real
        // runtime guard on Laravel 10, where the method is absent.
        if (! (new ReflectionClass($model))->hasMethod('casts')) {
            return [];
        }

        // Normalise through Eloquent's own reader so the array form
        // (`[AsCollection::class, Collection::class]`) and Stringable cast
        // objects come back as the same strings getCasts() would give.
        $resolver = Closure::bind(
            static fn (Model $model): array => $model->ensureCastsAreStringValues($model->casts()),
            null,
            $model::class,
        );

        return $resolver($model);
    }

    /**
     * Determine if a model attribute has a cast defined.
     *
     * @param  class-string<Model>  $modelClass
     */
    public function hasCast(string $modelClass, string $attribute): bool
    {
        return $this->resolve($modelClass, $attribute) !== null;
    }
}
