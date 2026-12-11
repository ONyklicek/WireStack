<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Concerns;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Contracts\AuthorizesRecordAbilities;

/**
 * The policy ability an action exercises on its record, and the host that
 * answers for it.
 *
 * `DeleteAction` deletes, `EditAction` updates, `ViewAction` views: each preset
 * names its ability, and an action of your own names one with
 * `->recordAbility('delete')`. That name means nothing on its own. It is asked
 * of the host the action is registered on — a table hands itself over when the
 * action is added ({@see AuthorizesRecordAbilities}) — and the host decides
 * whether it governs that ability at all: a table that never called
 * `authorize()` or an `authorizeX()` override answers yes to everything.
 *
 * Folded into `canExecute()` by {@see HasVisibility}, which is what every
 * surface already asks before drawing an action and again before running it, so
 * a hidden button and a refused call cannot disagree.
 */
trait ExercisesRecordAbility
{
    protected ?string $recordAbility = null;

    protected ?AuthorizesRecordAbilities $recordAuthority = null;

    /**
     * The policy ability this action exercises on its record — 'create', 'update', 'delete', 'view', or any other
     * the model's policy declares — asked of the table it sits on; null for none.
     */
    public function recordAbility(?string $ability): static
    {
        $this->recordAbility = $ability === '' ? null : $ability;

        return $this;
    }

    public function getRecordAbility(): ?string
    {
        return $this->recordAbility;
    }

    /**
     * Hand the action the host that answers for its record ability.
     *
     * @internal Set by the host when the action is registered, never by an author.
     */
    public function setRecordAuthority(?AuthorizesRecordAbilities $authority): static
    {
        $this->recordAuthority = $authority;

        return $this;
    }

    /**
     * Whether the host allows this action's ability for the context.
     *
     * A record is asked about directly, and no context is the question asked
     * before there is a record (a header action that creates). A selection is
     * not a record: a bulk action's records are answered one by one by the
     * host that runs it, so here the answer is left to that.
     */
    protected function isAllowedByRecordAuthority(mixed $context): bool
    {
        if ($this->recordAbility === null || $this->recordAuthority === null) {
            return true;
        }

        if ($context instanceof Model) {
            return $this->recordAuthority->allowsRecordAbility($this->recordAbility, $context);
        }

        return $context !== null || $this->recordAuthority->allowsRecordAbility($this->recordAbility);
    }
}
