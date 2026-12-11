<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Who answers "may the signed-in user do this to that record" for a surface.
 *
 * A host that lists records — a table — owns the rules about them: whether it
 * asks the model's policy at all, and the overrides that answer instead of it.
 * An action that exercises one of those abilities (a delete deletes, an edit
 * updates) is handed its host through this contract and asks it, so the button
 * that is drawn and the call that is refused are decided by the same rule, and
 * the action never learns what a table is.
 *
 * The abilities are the policy's names — `create`, `update`, `delete`, `view`,
 * and any other the model's policy declares (`restore`, `forceDelete`).
 */
interface AuthorizesRecordAbilities
{
    /**
     * Whether the signed-in user may exercise `$ability` on `$record`.
     *
     * A null record is the question asked before there is one: `create`
     * answers it, and every ability about an existing record leaves it to the
     * call that has the record, answering true here.
     */
    public function allowsRecordAbility(string $ability, ?Model $record = null): bool;

    /**
     * Whether this host answers `$ability` itself — it asks a policy, or has a
     * rule of its own for it — rather than allowing it outright. A surface with
     * a check of its own for the ability defers to the host only when it does.
     */
    public function authorizesRecordAbility(string $ability): bool;
}
