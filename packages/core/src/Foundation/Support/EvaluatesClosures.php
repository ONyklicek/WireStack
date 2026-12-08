<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use Closure;
use NyonCode\WireCore\Foundation\Contracts\HasStateAccessors;
use ReflectionParameter;

/**
 * Trait EvaluatesClosures
 *
 * Provides a consistent way to evaluate values that may be Closures.
 * Used across all components (fields, actions, layouts) to support
 * dynamic values resolved at runtime.
 */
trait EvaluatesClosures
{
    /**
     * Evaluate a value, resolving Closures with optional named parameters.
     *
     * Components implementing {@see HasStateAccessors} additionally expose their
     * reactive state accessors (`$get` / `$set` / `$state`) to the Closure, so
     * dynamic callbacks can read sibling state without reaching for a global
     * Livewire facade. Explicit named arguments always win over the defaults.
     *
     * @param  array<string, mixed>  $namedArgs
     */
    protected function evaluate(mixed $value, array $namedArgs = []): mixed
    {
        if (! $value instanceof Closure) {
            return $value;
        }

        return app()->call($value, $this->evaluationArguments($namedArgs));
    }

    /**
     * Whether {@see evaluate()} can supply the given closure parameter.
     *
     * @param  array<string, mixed>  $namedArgs
     */
    protected function canEvaluateParameter(ReflectionParameter $parameter, array $namedArgs = []): bool
    {
        return ClosureParameters::resolvable($parameter, $this->evaluationArguments($namedArgs));
    }

    /**
     * The named arguments {@see evaluate()} hands a Closure.
     *
     * @param  array<string, mixed>  $namedArgs
     * @return array<string, mixed>
     */
    private function evaluationArguments(array $namedArgs): array
    {
        $defaults = ['component' => $this];

        if ($this instanceof HasStateAccessors) {
            $defaults = array_merge($defaults, $this->getStateAccessors());
        }

        return array_merge($defaults, $namedArgs);
    }
}
