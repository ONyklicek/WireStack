<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use NyonCode\WireCore\Foundation\Support\ContextualCallback;
use Throwable;

/**
 * Trait HasAuthorization
 *
 * Shared authorization logic for components (actions, columns, filters, fields, widgets).
 * Uses only Laravel Gate — compatible with spatie/laravel-permission and
 * nyoncode/laravel-permission-extended (both register into Gate automatically).
 */
trait HasAuthorization
{
    protected ?string $permission = null;

    protected ?string $gateAbility = null;

    protected ?Closure $authorizeCallback = null;

    /**
     * The last record-less verdict and what it was reached for — see
     * {@see isAuthorizedRemembered()}.
     *
     * @var array{user: Authenticatable, permission: ?string, ability: ?string, callback: ?Closure, allowed: bool}|null
     */
    private ?array $rememberedAuthorization = null;

    /**
     * Set a permission string for authorization.
     *
     * Checked via Gate::allows() — works with Laravel Gate,
     * spatie/laravel-permission, and nyoncode/laravel-permission-extended
     * (including wildcard permissions like 'admin.*').
     */
    public function permission(?string $permission): static
    {
        $this->permission = $permission;

        return $this;
    }

    public function getPermission(): ?string
    {
        return $this->permission;
    }

    /**
     * Authorize using a Laravel Gate ability.
     *
     * Example: ->authorize('viewSalary')
     */
    public function authorize(?string $ability): static
    {
        $this->gateAbility = $ability;

        return $this;
    }

    /**
     * Authorize using a custom callback.
     *
     * The callback receives the authenticated user and, where the surface has
     * one, the row's record — so authorization can be scoped per record:
     *
     *   ->authorizeUsing(fn (User $user) => $user->hasRole('admin'))
     *   ->authorizeUsing(fn (User $user, $record) => $user->id === $record?->owner_id)
     *
     * The record is present for row actions; it is null for record-less
     * surfaces (structural column/filter visibility, fields, widgets).
     *
     * A bulk action asks a callback that requires the record once per selected
     * record, and draws its button without asking it; a callback that takes
     * only the user is asked before any record too, so it still hides the
     * button from a user it refuses.
     */
    public function authorizeUsing(?Closure $callback): static
    {
        $this->authorizeCallback = $callback;

        return $this;
    }

    /**
     * {@see isAuthorized()} without a context, asked once per user.
     *
     * For a surface that asks the same record-less question many times in one
     * render — a column is asked once per cell, and its answer cannot depend on
     * the row because no row is passed. The verdict is kept for the user and the
     * configuration it was reached for, so another user, or a changed
     * permission, ability or callback, asks again.
     */
    public function isAuthorizedRemembered(): bool
    {
        if (! $this->permission && ! $this->gateAbility && ! $this->authorizeCallback) {
            return true;
        }

        try {
            /** @var Authenticatable|null $user */
            $user = auth()->guard()->user();
        } catch (Throwable) {
            return $this->isAuthorized();
        }

        if (! $user) {
            return $this->isAuthorized();
        }

        $remembered = $this->rememberedAuthorization;

        if ($remembered !== null
            && $remembered['user'] === $user
            && $remembered['permission'] === $this->permission
            && $remembered['ability'] === $this->gateAbility
            && $remembered['callback'] === $this->authorizeCallback) {
            return $remembered['allowed'];
        }

        $allowed = $this->isAuthorized();

        $this->rememberedAuthorization = [
            'user' => $user,
            'permission' => $this->permission,
            'ability' => $this->gateAbility,
            'callback' => $this->authorizeCallback,
            'allowed' => $allowed,
        ];

        return $allowed;
    }

    /**
     * Check if the current user is authorized.
     *
     * Priority:
     * 1. If nothing configured — allowed
     * 2. No authenticated user — denied
     * 3. Custom callback (highest priority)
     * 4. Gate ability check
     * 5. Permission string via Gate (fallback)
     */
    public function isAuthorized(mixed $context = null): bool
    {
        if (! $this->declaresAuthorization()) {
            return true;
        }

        try {
            /** @var Authenticatable|null $user */
            $user = auth()->guard()->user();
        } catch (Throwable) {
            // Fail closed, deliberately. If the guard cannot be resolved at all
            // (no auth context — console, queue, a misconfigured guard) then
            // nothing here can be authorized, and denying is the only safe
            // answer. Rethrowing would turn an unauthenticated context into a
            // crash on a permission-gated component that should simply hide.
            return false;
        }

        if (! $user) {
            return false;
        }

        // Custom authorize callback (highest priority). The context — the row's
        // record where the caller has one (actions), null for record-less
        // surfaces (structural column/filter visibility, fields, widgets) — is
        // forwarded so callbacks can gate per record: fn ($user, $record) => …
        // A surface whose context is a set of records (a bulk action) leaves a
        // callback that requires the record to the per-record call, rather than
        // handing it null — a `fn ($user, Order $record)` would throw on it.
        if ($this->authorizeCallback) {
            if (! $this->asksRecordRulesWithoutContext()
                && ! ContextualCallback::applies($this->authorizeCallback, $context, leading: 1)) {
                return true;
            }

            return (bool) ($this->authorizeCallback)($user, $context);
        }

        // Gate ability check. A surface whose ability is a question about each
        // record (a bulk action) leaves it to the per-record call when asked
        // without one, rather than asking a policy about nothing.
        if ($this->gateAbility && ($context !== null || $this->asksRecordRulesWithoutContext())) {
            return Gate::forUser($user)->allows($this->gateAbility, $context);
        }

        // Permission string via Gate (works with Laravel, Spatie, permission-extended)
        if ($this->permission) {
            return Gate::forUser($user)->allows($this->permission);
        }

        return true;
    }

    /**
     * Whether any rule is declared — a permission, a Gate ability or a
     * callback. False means {@see isAuthorized()} allows everybody, so a host
     * that would ask it once per record can skip reading the records.
     */
    public function declaresAuthorization(): bool
    {
        return $this->permission !== null || $this->gateAbility !== null || $this->authorizeCallback !== null;
    }

    /**
     * Whether a rule about a record — `authorize($ability)`, or an
     * `authorizeUsing()` callback that requires the record — is asked when
     * there is no context.
     *
     * True for every surface but one whose context is a set of records: a
     * policy ability (`delete`) answers about a record, and asked about none it
     * refuses everybody; a callback typed `fn ($user, Order $record)` throws.
     * Such a surface answers false and has its host ask the rule once per
     * record instead.
     */
    protected function asksRecordRulesWithoutContext(): bool
    {
        return true;
    }
}
