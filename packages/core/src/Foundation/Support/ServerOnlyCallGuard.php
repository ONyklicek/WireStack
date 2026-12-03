<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use Livewire\ComponentHook;
use Livewire\Exceptions\MethodNotFoundException;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use ReflectionClass;

/**
 * Refuses a wire call to a method marked {@see ServerOnly}.
 *
 * Runs on Livewire's `call` hook, before the method does. The refusal is the
 * same exception an unknown method raises, so a probe learns nothing it would
 * not learn by guessing a name.
 */
final class ServerOnlyCallGuard extends ComponentHook
{
    /** @var array<string, bool> class::method => marked; a fact of the class, so safe across requests */
    private static array $marked = [];

    /**
     * @param  mixed  $method
     * @param  mixed  $params
     * @param  mixed  $returnEarly
     * @param  mixed  $metadata
     * @param  mixed  $componentContext
     */
    public function call($method, $params, $returnEarly, $metadata, $componentContext): void
    {
        if (is_string($method) && self::isServerOnly($this->component, $method)) {
            throw new MethodNotFoundException($method);
        }
    }

    public static function isServerOnly(object $component, string $method): bool
    {
        $key = $component::class.'::'.$method;

        if (! array_key_exists($key, self::$marked)) {
            self::$marked[$key] = method_exists($component, $method)
                && self::markedAnywhere(new ReflectionClass($component), $method);
        }

        return self::$marked[$key];
    }

    /**
     * Marked on the method PHP calls, or on any declaration it overrides.
     *
     * An override does not inherit attributes, so a subclass that redefines a
     * marked method — or a class whose own method replaces a marked trait
     * method — would otherwise reopen it to the browser without saying so.
     *
     * @param  ReflectionClass<object>  $class
     */
    private static function markedAnywhere(ReflectionClass $class, string $method): bool
    {
        for ($current = $class; $current !== false; $current = $current->getParentClass()) {
            foreach ([$current, ...self::traitsOf($current)] as $owner) {
                if ($owner->hasMethod($method)
                    && $owner->getMethod($method)->getAttributes(ServerOnly::class) !== []) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @return list<ReflectionClass<object>>
     */
    private static function traitsOf(ReflectionClass $class): array
    {
        $traits = [];

        foreach ($class->getTraits() as $trait) {
            $traits[] = $trait;
            array_push($traits, ...self::traitsOf($trait));
        }

        return $traits;
    }
}
