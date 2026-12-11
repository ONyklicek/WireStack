<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use BackedEnum;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesAndRestoresModelIdentifiers;
use NyonCode\WireCore\Foundation\Attributes\QueuedState;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The public properties a component was mounted with, carried to a worker.
 *
 * A queued job rebuilds its host from the class alone, so a table whose query
 * reads `$this->order` or `$this->warehouseId` — set by `mount()` from the
 * route — was rebuilt with the property's default and acted on, or exported,
 * another set of rows. This captures the properties needed to rebuild it and
 * puts them back on the rebuilt host before it is asked anything.
 *
 * **An allowlist, never the component's whole state.** What travels lands in
 * the queue backend and, should the job fail, in `failed_jobs`: a token, a
 * half-typed form or personal data held in a public property must not. So
 * only two kinds of property travel — the component's own public properties
 * named like a parameter of its `mount()` (what the route handed it), and those
 * marked {@see QueuedState}. Properties its traits declare never do: the
 * framework's own state travels its own way, or not at all.
 *
 * Values that cannot cross a queue are left behind rather than guessed at:
 * scalars, backed enums and arrays of them travel as they are; a model or an
 * Eloquent collection travels as its identifier and is read fresh on the
 * worker, the way `SerializesModels` carries a job's own properties.
 */
final class QueuedHostState
{
    use SerializesAndRestoresModelIdentifiers;

    /**
     * @return array<string, mixed>
     */
    public function capture(object $host): array
    {
        $state = [];

        foreach ($this->ownPublicProperties($host) as $property) {
            if (! $property->isInitialized($host)) {
                continue;
            }

            $value = $property->getValue($host);

            if ($value instanceof Model || $value instanceof EloquentCollection) {
                $state[$property->getName()] = $this->getSerializedPropertyValue($value);
            } elseif ($this->travels($value)) {
                $state[$property->getName()] = $value;
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function restore(object $host, array $state): void
    {
        $own = [];

        foreach ($this->ownPublicProperties($host) as $property) {
            $own[$property->getName()] = $property;
        }

        foreach ($state as $name => $value) {
            // Only a property the host still declares as its own: a payload is
            // data, and must not name a property to write.
            if (isset($own[$name])) {
                $own[$name]->setValue($host, $this->getRestoredPropertyValue($value));
            }
        }
    }

    /**
     * @return list<ReflectionProperty>
     */
    private function ownPublicProperties(object $host): array
    {
        $fromTraits = [];

        for ($class = new ReflectionClass($host); $class !== false; $class = $class->getParentClass()) {
            $this->collectTraitProperties($class->getTraits(), $fromTraits);
        }

        $mounted = [];

        if (method_exists($host, 'mount')) {
            foreach ((new ReflectionMethod($host, 'mount'))->getParameters() as $parameter) {
                $mounted[$parameter->getName()] = true;
            }
        }

        $own = [];

        foreach ((new ReflectionClass($host))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || $property->isReadOnly() || isset($fromTraits[$property->getName()])) {
                continue;
            }

            // Allowlisted only: filled by mount(), or marked to travel.
            if (! isset($mounted[$property->getName()]) && $property->getAttributes(QueuedState::class) === []) {
                continue;
            }

            $own[] = $property;
        }

        return $own;
    }

    /**
     * @param  array<string, ReflectionClass<object>>  $traits
     * @param  array<string, true>  $names
     */
    private function collectTraitProperties(array $traits, array &$names): void
    {
        foreach ($traits as $trait) {
            foreach ($trait->getProperties() as $property) {
                $names[$property->getName()] = true;
            }

            $this->collectTraitProperties($trait->getTraits(), $names);
        }
    }

    private function travels(mixed $value): bool
    {
        if ($value === null || is_scalar($value) || $value instanceof BackedEnum) {
            return true;
        }

        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! $this->travels($item)) {
                return false;
            }
        }

        return true;
    }
}
