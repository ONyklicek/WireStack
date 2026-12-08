<?php

declare(strict_types=1);

namespace NyonCode\WireModuleAudit\Support;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Audit\AuditActor;
use Throwable;

/**
 * Who did it, on the audit log screen.
 *
 * The column used to print `user_id`, which is a number a reader has to go and
 * look up somewhere else — in the one table whose whole purpose is telling you
 * who was responsible. The three answers (System, an unknown user with their
 * key, a name) are core's {@see AuditActor}, which the trail slide-over draws
 * with too, so the two screens cannot disagree about who "System" is. What this
 * adds is the module's own choice of which user attributes make a name
 * (`wire-module-audit.actor.attributes`) and the actor filter's options.
 */
final class Actors
{
    /**
     * The application's user model, as core's audit configuration names it —
     * null when it is not a class that exists.
     *
     * @return class-string<Model>|null
     */
    public static function userModel(): ?string
    {
        return AuditActor::userModel();
    }

    /** Whether actors can be named at all — which decides eager loading and the actor filter. */
    public static function available(): bool
    {
        return AuditActor::available();
    }

    /** The name to show for one entry's actor. */
    public static function label(Model $entry): string
    {
        return AuditActor::label($entry, self::attributes());
    }

    /**
     * One user's name: the first configured attribute they actually have.
     *
     * Configured rather than assumed, because `name` is a convention and not a
     * contract — an application whose users have `first_name` and `last_name`
     * would otherwise see a column of keys and no way to change it.
     */
    public static function nameOf(Model $user): string
    {
        return AuditActor::nameOf($user, self::attributes());
    }

    /** @return array<int, string> */
    private static function attributes(): array
    {
        /** @var array<int, string> $attributes */
        $attributes = (array) config('wire-module-audit.actor.attributes', AuditActor::DEFAULT_ATTRIBUTES);

        return $attributes;
    }

    /**
     * Actor filter options — the people who appear in the log, by their key.
     *
     * Built from the log and resolved in one query, not one per row. An id with
     * no user behind it keeps its place: filtering by "the account that was
     * deleted" is a question this screen should still be able to answer.
     *
     * @return array<array-key, string>
     */
    public static function options(): array
    {
        $ids = AuditLog::actorIds();
        $model = self::userModel();

        if ($ids === [] || $model === null) {
            return [];
        }

        try {
            $users = $model::query()->findMany($ids)->keyBy(
                static fn (Model $user): string => (string) $user->getKey(),
            );
        } catch (Throwable) {
            // The user model may be configured and its table not migrated yet —
            // the same state the log itself can be in. A filter listing keys is
            // still a working filter.
            $users = collect();
        }

        $options = [];

        foreach ($ids as $id) {
            $user = $users->get((string) $id);

            $options[$id] = $user instanceof Model
                ? self::nameOf($user)
                : (string) __('wire-core::audit.unknown_user').' #'.$id;
        }

        return $options;
    }
}
