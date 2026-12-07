<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

/**
 * A signature over component state the server decided and the browser carries.
 *
 * Some state has to live in a public Livewire property because the browser
 * binds into part of it — a modal frame's form data, a halt's open flag — while
 * the rest of it (which action, which record, which rules) is the server's
 * decision. Locking the property would lock out the bindings; leaving it
 * unguarded lets a request rewrite the decision. Sealing the server's part and
 * checking the seal before acting on it keeps both: the bindings stay writable,
 * and a rewritten decision is refused.
 *
 * The payload is normalised for the JSON round trip it makes through the
 * browser — a float that is a whole number comes back an int — so a seal over
 * untouched state still verifies.
 */
final class StateSeal
{
    /**
     * @param  array<array-key, mixed>  $payload
     * @param  string  $scope  What the seal is bound to — the component's id — so
     *                         one component's seal does not validate another's state.
     */
    public static function sign(array $payload, string $scope): string
    {
        $encoded = json_encode(self::normalise($payload), JSON_PARTIAL_OUTPUT_ON_ERROR);

        return hash_hmac('sha256', $scope.'|'.$encoded, (string) config('app.key'));
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public static function verify(mixed $seal, array $payload, string $scope): bool
    {
        return is_string($seal) && hash_equals(self::sign($payload, $scope), $seal);
    }

    private static function normalise(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::normalise(...), $value);
        }

        if (is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX) {
            return (int) $value;
        }

        return $value;
    }
}
