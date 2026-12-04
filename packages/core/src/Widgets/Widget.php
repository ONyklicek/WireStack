<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Widgets;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use NyonCode\WireCore\Foundation\Concerns\CanBeDisabled;
use NyonCode\WireCore\Foundation\Concerns\HasActions;
use NyonCode\WireCore\Foundation\Concerns\HasColumnSpan;
use NyonCode\WireCore\Foundation\Concerns\HasExtraAttributes;
use NyonCode\WireCore\Foundation\Concerns\HasRowSpan;
use NyonCode\WireCore\Foundation\Concerns\HasVisibility;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithStateConditions;
use NyonCode\WireCore\Foundation\Contracts\ActionContract;
use NyonCode\WireCore\Foundation\Contracts\HasFieldActions;
use NyonCode\WireCore\Foundation\Contracts\Polls;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireCore\Foundation\Support\EvaluatesClosures;
use NyonCode\WireCore\Widgets\Concerns\CanBeLazy;
use NyonCode\WireCore\Widgets\Concerns\CanIgnoreDashboardFilters;
use NyonCode\WireCore\Widgets\Concerns\HasEmptyState;
use NyonCode\WireCore\Widgets\Concerns\HasLayoutOffer;
use NyonCode\WireCore\Widgets\Concerns\HasPolling;
use NyonCode\WireCore\Widgets\Concerns\HasWidgetFilter;

/**
 * Base widget class for dashboard components.
 *
 * @phpstan-consistent-constructor
 */
abstract class Widget implements HasFieldActions, Htmlable, Polls
{
    use CanBeDisabled;
    use CanBeLazy;
    use CanIgnoreDashboardFilters;
    use EvaluatesClosures;
    use HasActions;
    use HasColumnSpan;
    use HasEmptyState;
    use HasExtraAttributes;
    use HasLayoutOffer;
    use HasPolling;
    use HasRowSpan;
    use HasVisibility;
    use HasWidgetFilter;
    use InteractsWithStateConditions;

    protected ?string $heading = null;

    protected ?string $description = null;

    private ?Closure $headingUsing = null;

    private ?Closure $descriptionUsing = null;

    protected ?string $key = null;

    public static function make(): static
    {
        return new static;
    }

    /**
     * A stable identity for this widget within its dashboard.
     *
     * Widgets are the one component here built by `make()` with no name, which
     * is fine until something has to address *one* of them across a round trip —
     * which polling does. {@see Concerns\WithWidgets} stamps a key derived from
     * the widget's position in `getWidgets()` when none was set, so the default
     * needs no ceremony; set one explicitly where the declaration's order is
     * likely to change, since the derived key moves with it.
     *
     * Deliberately position-in-`getWidgets()` rather than position among the
     * *visible* ones: a widget hidden by a condition would otherwise renumber
     * every widget after it, and a poll would then answer with the wrong one.
     */
    public function key(string $key): static
    {
        $this->key = $key;

        return $this;
    }

    public function getKey(): ?string
    {
        return $this->key;
    }

    /**
     * Set the widget heading (a string, or a Closure asked when the widget
     * renders). A Closure is held beside the string slot so a subclass that
     * declares `protected ?string $heading = '…'` keeps working.
     */
    public function heading(string|Closure|null $heading): static
    {
        $this->headingUsing = $heading instanceof Closure ? $heading : null;
        $this->heading = $heading instanceof Closure ? null : $heading;

        return $this;
    }

    public function getHeading(): ?string
    {
        return $this->headingUsing !== null ? $this->evaluate($this->headingUsing) : $this->heading;
    }

    /** Set the descriptive subheading shown under the heading (a string or a Closure). */
    public function description(string|Closure|null $description): static
    {
        $this->descriptionUsing = $description instanceof Closure ? $description : null;
        $this->description = $description instanceof Closure ? null : $description;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->descriptionUsing !== null ? $this->evaluate($this->descriptionUsing) : $this->description;
    }

    /**
     * Whether this widget has to be rendered inside its own addressable region.
     *
     * Three things need one, for one reason: each of them replaces this widget
     * and nothing else on the page — a poll tick, a deferred first load, and a
     * filter change. The answer is asked of the widget rather than assembled in
     * the grid template so that a fourth trigger has one place to be added, and
     * so the template keeps deciding layout rather than mechanism.
     *
     * A widget with no key cannot be addressed at all, and every path that
     * answers one of these declines without a key. It is not asked here because
     * {@see Concerns\WithWidgets::getVisibleWidgets()} stamps one on every
     * widget before this is ever read.
     */
    public function usesPartialAnchor(): bool
    {
        return $this->isPolling() || $this->isLazy() || $this->hasFilter() || $this->hasRenderableActions();
    }

    /**
     * The header actions that actually have somewhere to go.
     *
     * A guard rather than tidiness, and resolved here rather than in the view
     * because the rendering contract puts the decision in PHP. The shared action
     * button falls back to the *infolist* dispatch when it is handed no click
     * expression — a different method, on a host that either does not have it or
     * has it for something else entirely. A button that calls the wrong thing is
     * worse than one that is not there.
     *
     * So the rule is one sentence: no expression, not drawn. It could have been
     * narrower — a `url()` action is answered by the browser and needs no host —
     * but asking an action whether it carries a url means asking through
     * {@see ActionContract}, whose two methods are two on purpose and whose
     * docblock says to think hard before adding a third. A url action is drawn
     * whenever the widget has a key, which is always: {@see Concerns\WithWidgets}
     * stamps one before anything renders, and a key is all
     * {@see getActionExpression()} needs. Nothing is lost outside of echoing a
     * widget by hand.
     *
     * @return array<int, ActionContract>
     */
    public function getRenderableActions(): array
    {
        return array_values(array_filter(
            $this->getActions(),
            fn (ActionContract $action): bool => $this->getActionExpression($action) !== null,
        ));
    }

    public function hasRenderableActions(): bool
    {
        return $this->getRenderableActions() !== [];
    }

    /** The expression the tile's remove control calls on the host. */
    public function getRemoveExpression(): ?string
    {
        if ($this->key === null) {
            return null;
        }

        return "removeWidget('".addslashes($this->key)."')";
    }

    /**
     * The expression the tray's add button calls on the host.
     *
     * Appended rather than inserted anywhere in particular — a click has no
     * position to report, and the end of the dashboard is where a user looking
     * at the tray will look for what they just added. A drag says where.
     *
     * Built in PHP and escaped, for the reason {@see getResizeExpression()}
     * gives.
     */
    public function getPlaceExpression(int $position = 999): ?string
    {
        if ($this->key === null) {
            return null;
        }

        return "placeWidget('".addslashes($this->key)."', {$position})";
    }

    /**
     * The expression a resize control calls on the host.
     *
     * Built here rather than spelled in the template, for the reason
     * {@see getActionExpression()} and
     * {@see HasWidgetFilter::getFilterExpression()} are: the key is
     * being spliced into a Livewire expression, and a key carrying a quote would
     * otherwise change what that expression says rather than being passed to it.
     * The template had it inline until a test showed the quotes coming out
     * unescaped, which is exactly what that would look like on the way to
     * breaking.
     *
     * Null without a key, the same rule the other two follow.
     */
    public function getResizeExpression(int $width, int $height): ?string
    {
        if ($this->key === null) {
            return null;
        }

        return "resizeWidget('".addslashes($this->key)."', {$width}, {$height})";
    }

    /**
     * Interactive buttons drawn in the widget's header.
     *
     * Alias for {@see HasActions::actions()} with header-slot semantics, exactly
     * as {@see Section::headerActions()}
     * names the same thing — one vocabulary for "a display component carries
     * actions", and `HasActions` is its canonical owner.
     *
     * **What a widget action can be.** Its callback, run on the server, with the
     * widget re-rendered afterwards. Not the action *lifecycle*: no modal, no
     * confirmation, no form, for the same reason an infolist entry's actions
     * have none — a widget is rebuilt from the declaration on every request, so
     * the button carries a name and there is nothing mounted to resume into. An
     * action that has to ask before it acts belongs on the page, where a host
     * composing `WithActions` owns a modal host.
     *
     * @param  array<int, ActionContract>  $actions
     */
    public function headerActions(array $actions): static
    {
        return $this->actions($actions);
    }

    /**
     * The expression a header action's button calls on the host.
     *
     * Null without a key, the same rule {@see HasPolling::getPollingDirective()}
     * and {@see HasWidgetFilter::getFilterExpression()} follow: no key,
     * no region to answer with, so nothing to call.
     *
     * The name is escaped rather than trusted. It is a declaration-time string
     * today, but it is being spliced into a Livewire expression, and an action
     * named by a `match` over user data would otherwise be one quote away from
     * changing what that expression says.
     */
    public function getActionExpression(ActionContract $action): ?string
    {
        if ($this->key === null) {
            return null;
        }

        return "callWidgetAction('".addslashes($this->key)."', '".addslashes($action->getName())."')";
    }

    /** @return view-string */
    abstract protected function viewName(): string;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [];
    }

    public function render(): View
    {
        return view($this->viewName(), array_merge(
            ['widget' => $this],
            $this->getViewData(),
        ));
    }

    public function toHtml(): string
    {
        return $this->render()->render();
    }

    public function __toString(): string
    {
        return $this->toHtml();
    }
}
