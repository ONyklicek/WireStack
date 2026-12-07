<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Who made an audit entry, as a name a reader can use.
 *
 * Core stores the actor's key and defines the relation ({@see AuditEntry::user()});
 * this turns the pair into a name. It lives beside the trail rather than in the
 * audit module because the trail slide-over needs the same three answers the
 * module's log screen gives, and two copies had already disagreed: the
 * slide-over called an actor whose account was deleted "System", and fatalled
 * outright where the configured user model is not a class — the default
 * `App\Models\User` in a fresh package install — because it touched the
 * relation unconditionally.
 *
 *  - **no actor** — `wire-core::audit.system`. Seeders, queued jobs and console
 *    commands audit changes with no auth context, and `AuditLogger` records
 *    those on purpose rather than dropping the entry.
 *  - **an actor who is gone** (or no user model to look them up in) —
 *    `wire-core::audit.unknown_user`, with the key kept beside it. A deleted
 *    user is exactly the case where the id is the only thing left.
 *  - **an actor** — the first of the given attributes they have.
 */
final class AuditActor
{
    /** The attributes tried, in order, when the caller names none. */
    public const DEFAULT_ATTRIBUTES = ['name', 'email'];

    /**
     * The application's user model, as `wire-core.audit.user_model` names it —
     * null when it is not a model class that exists.
     *
     * A `belongsTo` over a missing class fatals rather than returning nothing,
     * so the relation is only touched when this answers.
     *
     * @return class-string<Model>|null
     */
    public static function userModel(): ?string
    {
        $model = config('wire-core.audit.user_model', 'App\\Models\\User');

        return is_string($model) && is_a($model, Model::class, true) ? $model : null;
    }

    /** Whether actors can be looked up at all — which decides eager loading. */
    public static function available(): bool
    {
        return self::userModel() !== null;
    }

    /** Whether nobody was signed in for the entry: the system made it. */
    public static function isSystem(Model $entry): bool
    {
        $id = $entry->getAttribute('user_id');

        return $id === null || $id === '';
    }

    /**
     * The name to show for one entry's actor.
     *
     * @param  array<int, string>  $attributes
     */
    public static function label(Model $entry, array $attributes = self::DEFAULT_ATTRIBUTES): string
    {
        if (self::isSystem($entry)) {
            return (string) __('wire-core::audit.system');
        }

        $user = self::available() ? $entry->getAttribute('user') : null;

        if (! $user instanceof Model) {
            return (string) __('wire-core::audit.unknown_user').' #'.$entry->getAttribute('user_id');
        }

        return self::nameOf($user, $attributes);
    }

    /**
     * One user's name: the first of the attributes they actually have, else
     * their key.
     *
     * @param  array<int, string>  $attributes
     */
    public static function nameOf(Model $user, array $attributes = self::DEFAULT_ATTRIBUTES): string
    {
        foreach ($attributes as $attribute) {
            $value = $user->getAttribute($attribute);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '#'.$user->getKey();
    }
}
