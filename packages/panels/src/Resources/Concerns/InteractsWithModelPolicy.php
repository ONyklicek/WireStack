<?php

declare(strict_types=1);

namespace NyonCode\WirePanels\Resources\Concerns;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WirePanels\Resources\Support\RecordAbility;

/**
 * A resource page that asks the model's policy, when the model has one.
 *
 * **A page's route says who may open this kind of page; only the policy says
 * whether they may see or change this record.** The list offering *Edit* only
 * where `update` allows it guards nothing, because a URL is not a list — so the
 * record pages ask on the way in (`view`, `update`, `create`), and the form
 * pages ask again when they save, through the form's own policy check.
 *
 * A model without a policy — or a policy that does not declare the ability —
 * is guarded by its route alone, exactly as before: a check that answered no
 * for want of a policy would lock every unguarded resource. Whether a policy exists is {@see RecordAbility}'s question, the same
 * one the manage page's modals ask.
 */
trait InteractsWithModelPolicy
{
    /**
     * A 403 when the model's policy refuses `$ability` on `$subject` — the
     * record, or the resource's model class when it is about no record.
     */
    protected function authorizeModelAbility(string $ability, Model|string|null $subject = null): void
    {
        $subject ??= $this->policyModelClass();

        abort_if($subject !== null && app(RecordAbility::class)->refuses($ability, $subject), 403);
    }

    /** @return class-string<Model>|null */
    private function policyModelClass(): ?string
    {
        return static::$resource !== null ? static::$resource::modelClass() : null;
    }
}
