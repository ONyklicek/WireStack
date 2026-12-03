<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Exceptions;

use InvalidArgumentException;
use NyonCode\WireCore\Foundation\Contracts\WireException;

/**
 * Thrown when a dot-notation relation path cannot be parsed.
 *
 * Relation paths are author-written (`author.company.name`,
 * `posts->count()`), so this is a mistake in the component definition, surfaced
 * at parse time rather than as an empty cell at render time.
 */
final class InvalidRelationPathException extends InvalidArgumentException implements WireException
{
    public static function empty(): self
    {
        return new self('RelationPath cannot be empty.');
    }

    public static function noSegments(): self
    {
        return new self('RelationPath must have at least one segment.');
    }

    /**
     * A segment of the path is not a relation the model can resolve — no such
     * method, a method that is not a relation, or one that throws.
     */
    public static function unresolvableSegment(string $path, string $segment, ?\Throwable $previous = null): self
    {
        return new self("Relation path [{$path}]: [{$segment}] is not a relation that can be resolved.", 0, $previous);
    }

    /**
     * An aggregate over a nested relation where only one of the model's own
     * relations can be aggregated — selecting or sorting by it.
     */
    public static function nestedAggregate(string $relationPath, string $function): self
    {
        return new self(
            "Aggregate [{$relationPath}->{$function}()] goes through a nested relation, which can be filtered on but not selected or sorted by. "
            .'Aggregate a relation of the model itself (a hasManyThrough, for instance) instead.',
        );
    }

    public static function malformedAggregate(string $path): self
    {
        return new self("Invalid aggregate syntax: {$path}");
    }
}
