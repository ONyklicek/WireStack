<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * One answer per action, per record, per render scope.
 *
 * Drawing one row asks every action whether it may show four times over: the
 * button asks before rendering and again for its shape, an action group asks
 * each item once to decide whether it is a menu at all, again for the view, a
 * third time for the menu body and a fourth as the item renders — and every
 * item re-asks its group. Each ask runs the `hidden()` closure and the policy
 * again, so six gated items on 500 rows were 12,000 policy calls.
 *
 * Inside {@see scope()} the first answer stands for the rest of the scope. The
 * scope is one row: the record cannot change while its row is drawn, so the
 * closures are asked the same question with the same record and the same user.
 * Outside a scope nothing is remembered — running an action, opening its modal
 * and every other check keep asking afresh.
 */
final class RenderVisibility
{
    /** @var array<string, bool>|null null outside a scope */
    private static ?array $answers = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $render
     * @return T
     */
    public static function scope(Closure $render): mixed
    {
        $outer = self::$answers;
        self::$answers = [];

        try {
            return $render();
        } finally {
            self::$answers = $outer;
        }
    }

    /**
     * @param  Closure(): bool  $answer
     */
    public static function remember(object $owner, string $question, mixed $context, Closure $answer): bool
    {
        if (self::$answers === null || ($context !== null && ! $context instanceof Model)) {
            return $answer();
        }

        $key = spl_object_id($owner).':'.$question.':'.($context === null ? '-' : spl_object_id($context));

        return self::$answers[$key] ??= $answer();
    }
}
