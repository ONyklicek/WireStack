<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Tests\Support;

/**
 * A queued job as a release before the `initiator` property left it in the
 * queue: the same payload with that property missing. Unserializing it skips
 * the constructor, exactly as a worker does after an upgrade.
 */
final class LegacyJobPayload
{
    public static function without(object $job, string $property = 'initiator'): object
    {
        $payload = serialize($job);

        $stripped = preg_replace(
            '/s:'.strlen($property).':"'.preg_quote($property, '/').'";O:\d+:"[^"]+":\d+:\{[^}]*\}/',
            '',
            $payload,
            1,
            $count,
        );

        if ($count !== 1 || ! is_string($stripped)) {
            throw new \LogicException("The job carries no [{$property}] object to strip.");
        }

        // One property fewer in the object header.
        $class = $job::class;
        $header = 'O:'.strlen($class).':"'.$class.'":';
        $stripped = preg_replace_callback(
            '/^'.preg_quote($header, '/').'(\d+):/',
            fn (array $m): string => $header.((int) $m[1] - 1).':',
            $stripped,
        );

        return unserialize((string) $stripped);
    }
}
