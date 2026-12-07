<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Concerns;

use NyonCode\WireCore\Actions\ActionGroup;

/**
 * The {@see ActionGroup} an action or a nested group sits in.
 *
 * A group's `visible()` / `hidden()` is not only how it draws: an action the
 * user cannot see in a hidden group must not run either, from the modal, a
 * direct call from the browser or the testing macro. Every one of those paths
 * already asks the action `isHidden($record)` / `canExecute($record)`, so the
 * group hands itself to its children when it is built and the child's answer
 * includes every group above it, at any depth. One place decides.
 */
trait BelongsToActionGroup
{
    protected ?ActionGroup $parentGroup = null;

    /**
     * Record the group this action sits in (set by {@see ActionGroup}).
     *
     * @internal
     */
    public function setParentGroup(?ActionGroup $group): static
    {
        $this->parentGroup = $group;

        return $this;
    }

    public function getParentGroup(): ?ActionGroup
    {
        return $this->parentGroup;
    }

    /** Whether a group this sits in — directly or further up — is hidden for the context. */
    protected function isHiddenByParentGroup(mixed $context): bool
    {
        return $this->parentGroup !== null && $this->parentGroup->isHidden($context);
    }
}
