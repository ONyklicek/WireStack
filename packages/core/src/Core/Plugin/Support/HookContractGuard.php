<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Plugin\Support;

use NyonCode\WireCore\Exceptions\HookContractException;

/**
 * What happens when a typed hook listener returns something it should not.
 *
 * The answer depends on who is looking. While developing, a listener that
 * returned the wrong thing is a bug with a precise location, and an exception
 * is the fastest way to it. In production the same listener has already had no
 * effect for as long as it has been deployed, and turning that into an error
 * page would make a silent no-op loud in the worst place — so it is logged, and
 * the payload passes on unchanged, exactly as before.
 *
 * Which of the two is `wire-core.hooks.strict`; left null it follows
 * `app.debug`.
 */
final class HookContractGuard
{
    /**
     * @throws HookContractException In strict mode.
     */
    public function wrongReturn(string $hook, callable $listener, object $payload, mixed $result): void
    {
        $violation = HookContractException::wrongReturnType(
            $hook,
            CallableName::of($listener),
            $payload::class,
            get_debug_type($result),
        );

        if ($this->strict()) {
            throw $violation;
        }

        // Outside a booted application there is no log to write to; the payload
        // still passes on unchanged, which is all a caller there can rely on.
        if (app()->bound('log')) {
            app('log')->warning('[WireCore] '.$violation->getMessage(), [
                'hook' => $violation->hook,
                'listener' => $violation->listener,
                'expected' => $violation->expected,
                'returned' => $violation->actual,
            ]);
        }
    }

    /**
     * Whether a violation throws: the dedicated switch when it is set, the
     * application's debug flag when it is not.
     *
     * Asked of the container's `config` binding rather than of `config()`
     * alone — the helper exists as soon as Composer autoloads the framework,
     * and reading through it outside a booted app throws.
     */
    public function strict(): bool
    {
        if (! app()->bound('config')) {
            return false;
        }

        $strict = config('wire-core.hooks.strict');

        return (bool) ($strict ?? config('app.debug'));
    }
}
