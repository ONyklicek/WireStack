<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Plugin\Support;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use NyonCode\WireCore\Exceptions\HookListenerException;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireCore\Foundation\Enums\HookErrorPolicy;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Calls one hook listener: the single place every dispatcher runs a callback.
 *
 * `runHook()`, `runTypedHook()` and `runRenderHook()` differ in what they do
 * with a listener's answer, not in how they ask for it, so how they ask lives
 * here once — what a throw does ({@see HookErrorPolicy}) and how long the call
 * took (`wire-core.hooks.slow_listener_ms`).
 *
 * **An isolated failure answers null**, and that is the whole contract with the
 * dispatchers: null is already "no say" in all three — the array dispatcher
 * keeps its payload, the typed one keeps its object without calling it a
 * contract breach, a render hook adds nothing. So a dispatcher needs no branch
 * of its own to step over a listener that failed.
 *
 * **Cost when nothing is configured:** one null check before the call and one
 * after it. A `try` costs nothing in PHP until something is thrown, and the
 * policy is not looked up until then either — which is also why it is read
 * live rather than cached: it is only ever needed on the path that is already
 * slow.
 *
 * Holds no per-request state. What it keeps — the threshold, read once, and the
 * names declared isolated, declared at boot — is the same for every request a
 * long-lived worker serves.
 */
final class ListenerInvoker
{
    /** @var array<string, true> Hook names declared isolated in code. */
    private array $isolated = [];

    /**
     * @param  float|null  $slowListenerMs  Log a listener slower than this; null measures nothing.
     */
    public function __construct(private readonly ?float $slowListenerMs = null) {}

    /**
     * Built from `wire-core.hooks.slow_listener_ms`, or measuring nothing
     * outside a booted application.
     */
    public static function fromConfig(): self
    {
        if (! app()->bound('config')) {
            return new self;
        }

        $threshold = config('wire-core.hooks.slow_listener_ms');

        return new self(is_numeric($threshold) ? (float) $threshold : null);
    }

    /**
     * Declare hooks whose listeners are isolated.
     */
    public function isolate(string ...$names): void
    {
        foreach ($names as $name) {
            $this->isolated[$name] = true;
        }
    }

    /**
     * Isolated when code declared it or `wire-core.hooks.isolate` lists it;
     * propagating otherwise. Either source is enough, and neither can force
     * a hook the other isolated back to propagating.
     */
    public function policyFor(string $name): HookErrorPolicy
    {
        if (isset($this->isolated[$name])) {
            return HookErrorPolicy::Isolate;
        }

        $configured = app()->bound('config') ? (array) config('wire-core.hooks.isolate', []) : [];

        foreach ($configured as $entry) {
            if ($entry instanceof Hook || is_string($entry)) {
                if (Hook::name($entry) === $name) {
                    return HookErrorPolicy::Isolate;
                }
            }
        }

        return HookErrorPolicy::Propagate;
    }

    /**
     * Call a listener with its argument.
     *
     * `$then` turns the raw answer into what the dispatcher keeps, inside the
     * same guard and the same measurement — a render hook passes its renderer,
     * because a view that throws while rendering is the listener's failure as
     * much as a callback that throws while building it.
     *
     * @param  (Closure(mixed): mixed)|null  $then
     * @return mixed The listener's answer — or null when it threw and the hook isolates it.
     */
    public function call(string $hook, callable $callback, ?string $owner, mixed $argument, ?Closure $then = null): mixed
    {
        $started = $this->slowListenerMs === null ? null : hrtime(true);

        try {
            $result = $callback($argument);

            return $then === null ? $result : $then($result);
        } catch (Throwable $e) {
            return $this->failed($hook, $callback, $owner, $e);
        } finally {
            if ($started !== null) {
                $this->measured($hook, $callback, $owner, $started);
            }
        }
    }

    /**
     * Rethrow, unless the hook isolates its listeners and nobody is watching.
     *
     * Strict mode (`wire-core.hooks.strict`, null following `app.debug`) wins
     * over isolation: while developing, a listener that throws is a bug with a
     * stack trace, and stepping over it would hide exactly that. Isolation is
     * for where an exception would otherwise be an error page.
     *
     * @throws Throwable The original exception, when it is not isolated.
     */
    private function failed(string $hook, callable $callback, ?string $owner, Throwable $e): null
    {
        if ($this->isAnswer($e)
            || $this->policyFor($hook) === HookErrorPolicy::Propagate
            || (new HookContractGuard)->strict()
            || ! app()->bound(ExceptionHandler::class)) {
            // The last of those: a failure nobody can be told about is one
            // swallowed, and that is worse than one that surfaces.
            throw $e;
        }

        app(ExceptionHandler::class)->report(HookListenerException::isolated($hook, CallableName::of($callback), $owner, $e));

        return null;
    }

    /**
     * Exceptions a listener throws to answer rather than because it broke —
     * a refused validation, a denied ability, an abort(). Stepping over one
     * would let through exactly what the listener refused, so they reach the
     * caller under every policy.
     */
    private function isAnswer(Throwable $e): bool
    {
        return $e instanceof ValidationException
            || $e instanceof AuthorizationException
            || $e instanceof AuthenticationException
            || $e instanceof HttpResponseException
            || $e instanceof HttpExceptionInterface;
    }

    private function measured(string $hook, callable $callback, ?string $owner, int|float $started): void
    {
        $ms = (hrtime(true) - $started) / 1_000_000;

        if ($ms <= $this->slowListenerMs || ! app()->bound('log')) {
            return;
        }

        $listener = CallableName::of($callback);

        app('log')->warning(sprintf("[WireCore] Slow hook listener %s of hook '%s' took %.1f ms.", $listener, $hook, $ms), [
            'hook' => $hook,
            'listener' => $listener,
            'owner' => $owner,
            'ms' => round($ms, 1),
            'threshold_ms' => $this->slowListenerMs,
        ]);
    }
}
