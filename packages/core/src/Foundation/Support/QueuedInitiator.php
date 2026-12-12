<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Support;

use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use ReflectionProperty;

/**
 * The user a queued job works for, carried as a key and a guard name.
 *
 * A worker has no session, so whatever ran under `auth()` in the request —
 * an action's `authorize()`, a query scoped to the user's team, a policy —
 * answers for nobody once the work is queued: an authorized import silently
 * refuses, and a user-scoped export reads every user's rows. Capture this when
 * the job is dispatched and {@see actAs()} before it does anything.
 *
 * Scalars only, so it serializes with the job and carries no model.
 */
final class QueuedInitiator
{
    public function __construct(
        public readonly int|string|null $id = null,
        public readonly ?string $guard = null,
    ) {}

    /** Whoever is signed in on the guard in use right now; nobody is a valid answer. */
    public static function current(): self
    {
        $guard = Auth::getDefaultDriver();
        $id = Auth::guard($guard)->id();

        return new self(is_int($id) || is_string($id) ? $id : null, $guard);
    }

    /**
     * The initiator a queued job carries in its `initiator` property.
     *
     * A job queued by a release that had no such property is unserialized
     * without its constructor, so the property was never set and reading it
     * throws. Such a job was queued to run as nobody, and runs as nobody.
     */
    public static function carriedBy(object $job): self
    {
        $property = new ReflectionProperty($job, 'initiator');
        $initiator = $property->isInitialized($job) ? $property->getValue($job) : null;

        return $initiator instanceof self ? $initiator : new self;
    }

    /**
     * Sign the initiator in for this process, without a session.
     *
     * False when there was somebody and they cannot be signed in again — the
     * account is gone, or the guard keeps no users to look one up in. A job
     * must not then carry on as nobody, which is the very failure this exists
     * to prevent.
     */
    public function actAs(): bool
    {
        if ($this->id === null) {
            return true;
        }

        // Through the factory contract: a guard may be a token guard that
        // keeps no users to sign in, and the facade's docblock says otherwise.
        $guard = app(AuthFactory::class)->guard($this->guard);

        if (! $guard instanceof StatefulGuard || $guard->onceUsingId($this->id) === false) {
            return false;
        }

        Auth::shouldUse((string) $this->guard);

        return true;
    }

    /**
     * The initiator as a model, looked up without signing them in.
     *
     * For what runs outside {@see runAs()} — a job's `failed()` handler, which
     * the worker calls after the job has already signed them out — and still
     * has to say who the failure is for. Null for nobody, for an account that
     * is gone, and for a guard that keeps no users to look one up in.
     */
    public function user(): ?Model
    {
        if ($this->id === null) {
            return null;
        }

        $guard = app(AuthFactory::class)->guard($this->guard);
        $user = method_exists($guard, 'getProvider') ? $guard->getProvider()->retrieveById($this->id) : null;

        return $user instanceof Model ? $user : null;
    }

    /**
     * Run the work signed in as the initiator, and sign out however it ends.
     *
     * A worker process runs job after job; a user signed in for one and left
     * there would be who the next job — somebody else's — runs as. When the
     * initiator cannot be signed in again, the work does not run as nobody:
     * `$unavailable` decides what happens instead, usually by throwing.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @param  Closure(): T  $unavailable
     * @return T
     */
    public function runAs(Closure $work, Closure $unavailable): mixed
    {
        $previous = Auth::getDefaultDriver();

        try {
            return $this->actAs() ? $work() : $unavailable();
        } finally {
            Auth::forgetGuards();
            Auth::shouldUse($previous);
        }
    }
}
