<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Enumerable;
use Throwable;
use UnitEnum;

/**
 * A component's public state read as plain values, to tell whether a search
 * changed it.
 *
 * Arrays and scalars are read as they are; a model by its class, key, existence,
 * attributes and loaded relations; a collection by its items; an enum by its
 * case; a date by its instant and zone. So a search that edits a model in place
 * changes the fingerprint as surely as one that replaces it.
 *
 * Anything else — an object this cannot read by value, state nested deeper than
 * it follows — has no fingerprint ({@see of()} returns null), and the caller
 * treats that as changed. The cost of a wrong "unchanged" is a page that does not
 * show what a search wrote; the cost of a wrong "changed" is one render. So every
 * doubt is a change.
 */
final class SearchStateFingerprint
{
    private const MAX_DEPTH = 8;

    /**
     * @param  array<string, mixed>  $state
     */
    public static function of(array $state): ?string
    {
        $unreadable = false;

        try {
            $read = self::read($state, 0, $unreadable);
        } catch (Throwable) {
            return null;
        }

        return $unreadable ? null : serialize($read);
    }

    /** @param  bool  $unreadable  set when something could not be read by value */
    private static function read(mixed $value, int $depth, bool &$unreadable): mixed
    {
        if ($unreadable || $depth > self::MAX_DEPTH) {
            $unreadable = true;

            return null;
        }

        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if (is_array($value)) {
            $read = [];

            foreach ($value as $key => $item) {
                $read[$key] = self::read($item, $depth + 1, $unreadable);
            }

            return $read;
        }

        if ($value instanceof UnitEnum) {
            return ['enum', $value::class, $value->name];
        }

        if ($value instanceof DateTimeInterface) {
            return ['date', $value::class, $value->format('Y-m-d H:i:s.u e')];
        }

        if ($value instanceof Model) {
            return [
                'model',
                $value::class,
                $value->exists,
                self::read($value->getKey(), $depth + 1, $unreadable),
                self::read($value->getAttributes(), $depth + 1, $unreadable),
                self::read($value->getRelations(), $depth + 1, $unreadable),
            ];
        }

        if ($value instanceof Enumerable) {
            return ['collection', $value::class, self::read($value->all(), $depth + 1, $unreadable)];
        }

        $unreadable = true;

        return null;
    }
}
