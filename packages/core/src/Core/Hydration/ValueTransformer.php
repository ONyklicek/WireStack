<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Hydration;

use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * Transforms values between different representations based on cast types.
 */
final class ValueTransformer
{
    /**
     * Casts for which an empty string carries no value and dehydrates to null.
     *
     * @var list<string>
     */
    private const EMPTY_IS_NULL = [
        'int', 'integer', 'float', 'double', 'real', 'decimal',
        'datetime', 'date', 'immutable_datetime', 'immutable_date', 'timestamp',
    ];

    /**
     * Transform a value using the specified cast type.
     */
    public function transform(mixed $value, string $cast): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($this->normalizeCast($cast)) {
            'string' => (string) $value,
            'int', 'integer' => (int) $value,
            'float', 'double', 'real' => (float) $value,
            'bool', 'boolean' => (bool) $value,
            'array' => is_string($value) ? json_decode($value, true) : (array) $value,
            'json' => is_string($value) ? json_decode($value, true) : $value,
            'datetime', 'date', 'immutable_datetime', 'immutable_date' => $value instanceof DateTimeInterface ? Carbon::instance($value)->toISOString() : (string) $value,
            'timestamp' => $value instanceof DateTimeInterface ? Carbon::instance($value)->getTimestamp() : (int) $value,
            'collection' => $value instanceof Collection ? $value->toArray() : (array) $value,
            default => $value,
        };
    }

    /**
     * Reverse transform a value back from its transformed representation.
     *
     * An empty string is what a cleared input sends; for a numeric or date
     * cast it means "no value", not `0` or "now". A date that does not parse
     * becomes null as well — this class shapes values, it does not validate
     * them, and throwing here turned a stray input into a server error.
     */
    public function reverseTransform(mixed $value, string $cast): mixed
    {
        if ($value === null) {
            return null;
        }

        $cast = $this->normalizeCast($cast);

        if ($value === '' && in_array($cast, self::EMPTY_IS_NULL, true)) {
            return null;
        }

        return match ($cast) {
            'string' => (string) $value,
            'int', 'integer' => (int) $value,
            'float', 'double', 'real' => (float) $value,
            'bool', 'boolean' => (bool) $value,
            // Leave the array intact: the dehydrated value is written back through
            // Model::setAttribute(), whose 'array'/'json' cast JSON-encodes it
            // exactly once. Pre-encoding here made the cast encode a second time,
            // persisting a double-encoded column that read back as a string. This
            // mirrors the datetime arm, which returns a Carbon and lets the cast
            // format it rather than pre-formatting a DB string.
            'array', 'json' => $value,
            'datetime', 'date', 'immutable_datetime', 'immutable_date' => $this->parseDate($value),
            'timestamp' => Carbon::createFromTimestamp((int) $value),
            'collection' => $value instanceof Collection ? $value : Collection::make(is_iterable($value) ? $value : []),
            default => $value,
        };
    }

    /**
     * Read a date value, or null when it does not parse.
     */
    private function parseDate(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }

        try {
            return Carbon::parse((string) $value);
        } catch (InvalidFormatException) {
            return null;
        }
    }

    /**
     * Strip Eloquent cast arguments, e.g. decimal:2 or datetime:Y-m-d.
     */
    private function normalizeCast(string $cast): string
    {
        return strtolower(strtok($cast, ':') ?: $cast);
    }
}
