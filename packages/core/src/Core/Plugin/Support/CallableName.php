<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Plugin\Support;

use Closure;
use ReflectionFunction;

/**
 * How a hook listener reads to a person: `Closure@file:line` or `Class::method`.
 *
 * The one spelling the manager uses wherever it has to name a listener — the
 * contract violation, the mis-hint debug line, the listing behind
 * `PluginManager::listeners()` — so a listener named in a log line is the same
 * string an agent sees when it asks what is registered.
 */
final class CallableName
{
    public static function of(callable $callable): string
    {
        if (is_string($callable)) {
            return $callable;
        }

        if (is_array($callable)) {
            [$target, $method] = $callable;

            return (is_object($target) ? $target::class : $target).'::'.$method;
        }

        if ($callable instanceof Closure) {
            return self::ofClosure($callable);
        }

        // What is left of a callable is an object with __invoke().
        return get_debug_type($callable).'::__invoke';
    }

    /**
     * A closure is either anonymous — named by where it was written — or a
     * first-class callable (`$this->handle(...)`), named by what it calls.
     */
    private static function ofClosure(Closure $closure): string
    {
        $reflection = new ReflectionFunction($closure);

        $name = $reflection->getName();

        if (! str_starts_with($name, '{closure')) {
            $class = $reflection->getClosureScopeClass()?->getName();

            return $class !== null ? $class.'::'.$name : $name;
        }

        $file = $reflection->getFileName();

        return 'Closure@'.($file === false ? 'internal' : $file.':'.$reflection->getStartLine());
    }
}
