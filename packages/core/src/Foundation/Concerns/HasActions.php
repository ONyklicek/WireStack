<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use NyonCode\WireCore\Foundation\Contracts\ActionContract;

/**
 * Holds a list of interactive {@see ActionContract} buttons on a read-only display
 * component — infolist entries and schema section header actions.
 *
 * This is the canonical owner of the "a display component carries actions"
 * concept. It satisfies the HasFieldActions contract so infolist/section
 * actions share one resolution vocabulary with form-field affix actions: the
 * host re-resolves the component and calls getFieldAction() to locate the
 * triggered action by name.
 */
trait HasActions
{
    /** @var array<int, ActionContract> */
    protected array $actions = [];

    /**
     * Replace the component's action list.
     *
     * @param  array<int, ActionContract>  $actions
     */
    public function actions(array $actions): static
    {
        $this->actions = array_values($actions);

        return $this;
    }

    /**
     * Append a single action to the list.
     */
    public function action(ActionContract $action): static
    {
        $this->actions[] = $action;

        return $this;
    }

    /**
     * The actions this component draws, in declaration order — judged against
     * the record it shows ({@see actionRecord()}).
     *
     * @return array<int, ActionContract>
     */
    public function getActions(): array
    {
        return $this->getActionsFor($this->actionRecord());
    }

    /**
     * The actions drawn for one record: those the user may run on it.
     *
     * Not only `isHidden()`: an action with `authorize()`, `permission()` or a
     * record-scoped `visible()` answers through `canExecute()`, the same rule
     * the host applies when a call names it — so the button a user sees and
     * the call the host accepts are decided alike. A disabled action is still
     * drawn (inert); refusing to run it is the host's half. An action that is
     * not one of the Actions module's falls back to the one thing the contract
     * promises.
     *
     * @return array<int, ActionContract>
     */
    public function getActionsFor(mixed $record): array
    {
        return array_values(array_filter(
            $this->actions,
            static fn (ActionContract $action): bool => method_exists($action, 'canExecute')
                ? (bool) $action->canExecute($record)
                : ! $action->isHidden(),
        ));
    }

    /**
     * The record this component's actions act on — none by default. An infolist
     * entry answers with the record it is bound to.
     */
    protected function actionRecord(): mixed
    {
        return null;
    }

    /**
     * Whether any visible action renders.
     */
    public function hasActions(): bool
    {
        return $this->getActions() !== [];
    }

    /**
     * Resolve an action by name (used by the host's action dispatch). Searches
     * the full list, hidden ones included, so the host can find a forged name
     * and refuse it: whether the action may run is decided there, against the
     * record the call acts on.
     */
    public function getFieldAction(string $name): ?ActionContract
    {
        foreach ($this->actions as $action) {
            if ($action->getName() === $name) {
                return $action;
            }
        }

        return null;
    }
}
