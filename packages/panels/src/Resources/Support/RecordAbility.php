<?php

declare(strict_types=1);

namespace NyonCode\WirePanels\Resources\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Whether the signed-in user may do something to one record a page shows.
 *
 * The model's policy decides when it has one, because that is where an
 * application already wrote down who may delete an invoice. Without one the
 * answer falls back to the page the caller names — a record you may not edit is
 * not one you may delete — and a fallback of `null` means there is no such page,
 * which is a refusal rather than an open door: a read-only resource must not
 * grow a *Delete* button because nobody wrote a policy for it.
 */
final class RecordAbility
{
    /**
     * @param  string  $ability  The policy method — `delete`, `restore`, `forceDelete`.
     * @param  bool  $fallback  The answer when the model has no policy.
     */
    public function allows(string $ability, Model $record, bool $fallback): bool
    {
        if (Gate::getPolicyFor($record) === null) {
            return $fallback;
        }

        return Gate::allows($ability, $record);
    }

    /**
     * Whether the model has a policy at all — the one question every
     * "the policy decides when there is one" rule starts from.
     *
     * @param  Model|class-string<Model>  $model
     */
    public function governs(Model|string $model): bool
    {
        return Gate::getPolicyFor($model) !== null;
    }

    /**
     * Whether the model's policy refuses `$ability` — never true for a model
     * without one, whose pages are guarded by their routes alone, nor for a
     * policy that does not declare the ability: a policy written for *Delete*
     * alone says nothing about who may open the record, and reading its silence
     * as a refusal would lock pages that opened before the question was asked.
     *
     * @param  Model|class-string<Model>  $subject  A record, or the class for an
     *                                              ability about no record (`create`).
     */
    public function refuses(string $ability, Model|string $subject): bool
    {
        $policy = Gate::getPolicyFor($subject);

        return $policy !== null && method_exists($policy, $ability) && Gate::denies($ability, $subject);
    }
}
