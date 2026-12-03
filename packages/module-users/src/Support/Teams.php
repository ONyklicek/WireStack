<?php

declare(strict_types=1);

namespace NyonCode\WireModuleUsers\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use NyonCode\WireCore\Core\Tenancy\CurrentTenant;
use Throwable;

/**
 * Which team the person is working in, when this application has teams at all.
 *
 * **The permission layer owns teams**, the same way Fortify owns two-factor.
 * Roles scoped to a team, the extra column on the pivot tables, the cache key
 * that has to include the team — all of that is a feature of
 * `nyoncode/laravel-permission-extended` and the `spatie/laravel-permission` it
 * is built on, switched on with `permission.teams`. A second teams
 * implementation next to it would be two answers to "may this person do this
 * here", which is the one question that must have one.
 *
 * The package this asks for is the extended one, never bare Spatie — the same
 * rule {@see Roles} follows and for the same reason. `PermissionRegistrar`
 * below is the *mechanism* it inherits, not an alternative to it: the extended
 * package adds behaviour on the user model and leaves the registrar where it
 * is, so telling the registrar which team this request is in is still how the
 * scoping is done.
 *
 * What Spatie deliberately has no opinion about is the part a panel needs:
 * *which* team is current on this request. That is a session, a switcher and a
 * middleware, and it is all this class is:
 *
 *   - {@see enabled()}    — are there teams to switch between
 *   - {@see optionsFor()} — the ones this person belongs to
 *   - {@see currentId()}  — the one they are looking at
 *   - {@see switchTo()}   — change it, if they are a member
 *   - {@see scopeMembers()} — narrow a list of people to the current team
 *
 * Nothing here ships a teams table. An application that has teams already has
 * both the model and the relation, and one that does not is not using this.
 */
final class Teams
{
    /**
     * The registrar the scoping actually goes through.
     *
     * Spatie's, and named here rather than wrapped: the extended package
     * inherits it untouched, so this is the one object that knows which team a
     * permission read is scoped to. Which package an application installs is
     * {@see available()}'s question; this is the mechanism underneath it.
     */
    public const REGISTRAR = 'Spatie\\Permission\\PermissionRegistrar';

    /** Whether team switching should be part of this installation. */
    public static function enabled(): bool
    {
        return AutoSwitch::on('wire-module-users.teams.enabled', self::available(...));
    }

    /**
     * Whether the permission layer has teams on, and there is a model to reach.
     *
     * Three conditions, and each is a different question:
     *
     *  - **the permission layer is this stack's**, which is
     *    `nyoncode/laravel-permission-extended` and not bare Spatie ({@see Roles});
     *  - **`permission.teams` is on**, which is the switch that makes the *whole*
     *    feature real — it is what puts the team column on the pivot tables and
     *    into the permission cache key. Following it rather than a switch of our
     *    own is what keeps the panel and the authorization it draws from
     *    agreeing about whether teams exist;
     *  - **there is a team model to list**, which is the application's.
     */
    public static function available(): bool
    {
        $model = config('wire-module-users.teams.model');

        return Roles::hasExtendedPermissions()
            && (bool) config('permission.teams', false)
            && class_exists(self::REGISTRAR)
            && is_string($model)
            && class_exists($model);
    }

    /** The relation on the user model that reaches their teams. */
    public static function relation(): string
    {
        $configured = config('wire-module-users.teams.relation');

        return is_string($configured) && $configured !== '' ? $configured : 'teams';
    }

    /** The attribute a team is named by in a switcher. */
    public static function labelAttribute(): string
    {
        $configured = config('wire-module-users.teams.label_attribute');

        return is_string($configured) && $configured !== '' ? $configured : 'name';
    }

    /**
     * The session key the current team is remembered under.
     *
     * One per company inside a tenant (`wire.team.{tenant}`, ADR 0040 §6): a
     * team is a department or a project of one company, so switching company
     * must not carry you into a project of the other — and switching back
     * finds the project you left there.
     */
    public static function sessionKey(): string
    {
        $configured = config('wire-module-users.teams.session_key');
        $key = is_string($configured) && $configured !== '' ? $configured : 'wire.team';
        $tenant = app(CurrentTenant::class)->key();

        return $tenant === null ? $key : $key.'.'.$tenant;
    }

    /**
     * Point the permission layer at the current team again, once the tenant is known.
     *
     * `SetCurrentTeam` runs in the `web` group, before a tenant zone's own
     * middleware has entered the company — so the team it set was chosen
     * without one. Entering the tenant announces itself, and this answers.
     */
    public static function followTenant(): void
    {
        if (self::enabled()) {
            self::apply(self::currentId());
        }
    }

    /**
     * The teams a person belongs to, keyed by primary key.
     *
     * Their own teams, never every team: a switcher that listed the whole table
     * would be a way to look at somebody else's data, and the switch itself
     * checks membership again because a select is not a permission.
     *
     * @return array<int|string, string>
     */
    public static function optionsFor(mixed $user = null): array
    {
        $teams = self::teamsOf($user);

        $label = self::labelAttribute();

        return $teams
            ->mapWithKeys(static fn (Model $team): array => [
                $team->getKey() => (string) ($team->getAttribute($label) ?? $team->getKey()),
            ])
            ->all();
    }

    /**
     * The team this request is in.
     *
     * The session, when it names one this person is still a member of;
     * otherwise their first, which is what makes a first visit — and a visit
     * after being removed from a team — land somewhere real rather than nowhere.
     */
    public static function currentId(mixed $user = null): int|string|null
    {
        if (! self::enabled()) {
            return null;
        }

        $options = self::optionsFor($user);

        if ($options === []) {
            return null;
        }

        $stored = session(self::sessionKey());

        if ($stored !== null && array_key_exists($stored, $options)) {
            return is_int($stored) || is_string($stored) ? $stored : null;
        }

        return array_key_first($options);
    }

    /**
     * Whether the person belongs to this team.
     *
     * Asked of their own teams, the same list the switcher offers — so a team
     * nobody could switch to is never one they count as a member of.
     */
    public static function isMember(int|string $team, mixed $user = null): bool
    {
        return array_key_exists($team, self::optionsFor($user));
    }

    /**
     * Switch, if they are a member. Answers whether it happened.
     *
     * Membership is re-checked here rather than trusted from the control that
     * asked: a select is markup, and markup is whatever reached the browser.
     */
    public static function switchTo(int|string $team, mixed $user = null): bool
    {
        if (! self::enabled() || ! self::isMember($team, $user)) {
            return false;
        }

        session()->put(self::sessionKey(), $team);

        self::apply($team);

        return true;
    }

    /**
     * Whether this person works across every team, rather than in the current one.
     *
     * The line every team-scoped screen draws. A super-admin crosses it — the
     * permission package's gate lets one through everywhere — and so does an
     * administrator whose `$ability` comes from a **global** role. The same
     * ability from a role of one team does not: that person manages that team.
     * Without teams there is nothing to scope, so everybody sees everything.
     *
     * @param  string|null  $ability  What the screen requires; null when the application opened it.
     */
    public static function seesEveryTeam(?string $ability, mixed $actor = null): bool
    {
        if (! self::enabled()) {
            return true;
        }

        $actor ??= Auth::user();

        if (Roles::isSuperAdmin($actor)) {
            return true;
        }

        return is_object($actor)
            && $ability !== null
            && method_exists($actor, 'hasGlobalPermission')
            && $actor->hasGlobalPermission($ability);
    }

    /**
     * Narrow a query over people to the members of the current team.
     *
     * Left alone for somebody who {@see seesEveryTeam()} for the users screen.
     * Somebody who is in no team sees nobody: an empty list is the honest answer
     * to "the members of your team", and every other answer shows somebody else's.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function scopeMembers(Builder $query, mixed $actor = null): Builder
    {
        if (self::seesEveryTeam(Permissions::for('users', 'viewAny'), $actor)) {
            return $query;
        }

        $team = self::currentId($actor);

        return $team === null
            ? $query->whereRaw('1 = 0')
            : $query->whereHas(self::relation(), static fn (Builder $teams) => $teams->whereKey($team));
    }

    /**
     * Narrow a query over roles to the ones this person can see.
     *
     * The global roles, which are shared templates, and the current team's own
     * — never another team's. Left alone for somebody who works across every
     * team. The same rule Spatie uses to find a role by name, so what a team's
     * manager is shown is exactly what they could assign.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function scopeRoles(Builder $query, mixed $actor = null): Builder
    {
        if (self::seesEveryTeam(Permissions::for('roles', 'viewAny'), $actor)) {
            return $query;
        }

        $column = $query->getModel()->qualifyColumn(self::teamColumn());
        $team = self::currentId($actor);

        return $query->where(static fn (Builder $roles) => $team === null
            ? $roles->whereNull($column)
            : $roles->whereNull($column)->orWhere($column, $team));
    }

    /**
     * The attributes of a role about to be created, placed in the right team.
     *
     * A team's manager makes a role of their team. Somebody who works across
     * every team makes a global one. A manager in no team makes nothing — a
     * global role from somebody who may not change global roles is the thing
     * this refuses.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function placeNewRole(array $data, mixed $actor = null): array
    {
        if (self::seesEveryTeam(Permissions::for('roles', 'create'), $actor)) {
            return $data;
        }

        $team = self::currentId($actor) ?? abort(403);

        return [...$data, self::teamColumn() => $team];
    }

    /**
     * The column the permission package puts a role's team in.
     */
    public static function teamColumn(): string
    {
        return (string) config('permission.column_names.team_foreign_key', 'team_id');
    }

    /**
     * Put a new account in the current team, when the person who made it works in one.
     *
     * Somebody who manages one team and creates an account means a member of
     * that team — made anywhere else, it would vanish from their own list the
     * moment it was saved. Somebody who works across every team has not said
     * which, so nothing is assumed.
     */
    public static function admitToCurrentTeam(Model $member, mixed $actor = null): void
    {
        if (self::seesEveryTeam(Permissions::for('users', 'viewAny'), $actor)) {
            return;
        }

        $team = self::currentId($actor);
        $relation = self::relation();

        if ($team === null || ! method_exists($member, $relation)) {
            return;
        }

        $teams = $member->{$relation}();

        if ($teams instanceof BelongsToMany) {
            $teams->syncWithoutDetaching([$team]);
            app(TeamMemberships::class)->forget();
        }
    }

    /**
     * Take an account out of a team, and its roles in that team with it.
     *
     * Both, because either alone is wrong: a membership removed with its roles
     * left behind comes back with them the day the account rejoins, and roles
     * removed with the membership left behind leave somebody in a team with
     * nothing to do there. Roles the account holds globally are not the team's
     * and stay.
     */
    public static function removeMember(Model $member, int|string $team): void
    {
        $relation = self::relation();

        if (method_exists($member, $relation) && ($teams = $member->{$relation}()) instanceof BelongsToMany) {
            $teams->detach($team);
            app(TeamMemberships::class)->forget();
        }

        if (method_exists($member, 'roles')) {
            $previous = class_exists(self::REGISTRAR) ? app(self::REGISTRAR)->getPermissionsTeamId() : null;

            self::apply($team);
            $member->roles()->detach();
            $member->unsetRelation('roles');
            self::apply($previous);

            if (method_exists($member, 'flushWildcardCache')) {
                $member->flushWildcardCache();
            }

            app(self::REGISTRAR)->forgetCachedPermissions();
        }
    }

    /**
     * Tell the permission package which team this request is in.
     *
     * Every role and permission read after this is scoped by it, which is why it
     * has to happen before anything reads one — see the middleware.
     */
    public static function apply(int|string|null $team): void
    {
        // The permission package is a dependency of this suite, so neither the
        // missing-class guard nor the catch can be reached from a test here.
        // Both are for the installation this module is built to survive: one
        // that never installed Spatie, or installed a version too old to know
        // about teams.
        // @codeCoverageIgnoreStart
        if (! class_exists(self::REGISTRAR)) {
            return;
        }
        // @codeCoverageIgnoreEnd

        try {
            app(self::REGISTRAR)->setPermissionsTeamId($team);
            // @codeCoverageIgnoreStart
        } catch (Throwable) {
        }
        // @codeCoverageIgnoreEnd
    }

    /**
     * The teams a person belongs to.
     *
     * @return Collection<int, Model>
     */
    private static function teamsOf(mixed $user = null): Collection
    {
        /** @var Collection<int, Model> $empty */
        $empty = new Collection;

        $user ??= Auth::user();

        // `enabled()`, not `available()`: `true` is the application answering
        // the question itself, and a team model that detection cannot find does
        // not make the relation on the user any less there.
        if (! $user instanceof Model || ! self::enabled()) {
            return $empty;
        }

        $relation = self::relation();

        if (! method_exists($user, $relation)) {
            return $empty;
        }

        // A list that loaded the relation with its rows asks nothing; anything
        // else is read once a request ({@see TeamMemberships}).
        if ($user->relationLoaded($relation) && ($loaded = $user->getRelation($relation)) instanceof Collection) {
            return $loaded;
        }

        try {
            return app(TeamMemberships::class)->of($user, static function () use ($user, $relation, $empty): Collection {
                $related = $user->{$relation}();

                return $related instanceof Relation ? $related->get() : $empty;
            });
        } catch (Throwable) {
            // No table yet, or a relation that is not one: both mean this
            // installation has no teams to offer, not that a page should fail.
            return $empty;
        }
    }
}
