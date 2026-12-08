<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use Illuminate\Support\Reflector;
use ReflectionClass;
use ReflectionParameter;

/**
 * Answers whether `app()->call()` — the call behind
 * {@see EvaluatesClosures::evaluate()} — can supply a closure parameter, by the
 * same rules it uses: a named argument, a named class argument, a class the
 * container can build, or a parameter that may be left out.
 */
final class ClosureParameters
{
    /**
     * @param  array<string, mixed>  $arguments  the named arguments the call is given
     */
    public static function resolvable(ReflectionParameter $parameter, array $arguments): bool
    {
        if (array_key_exists($parameter->getName(), $arguments)) {
            return true;
        }

        $class = Reflector::getParameterClassName($parameter);

        if ($class !== null && (array_key_exists($class, $arguments) || self::buildable($class))) {
            return true;
        }

        return $parameter->isOptional();
    }

    private static function buildable(string $class): bool
    {
        if (app()->bound($class)) {
            return true;
        }

        return class_exists($class) && (new ReflectionClass($class))->isInstantiable();
    }
}
