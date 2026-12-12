<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions;

use AllowDynamicProperties;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Traits\Macroable;
use NyonCode\WireCore\Actions\Concerns\CanBeTransactional;
use NyonCode\WireCore\Actions\Concerns\HasDynamicProperties;
use NyonCode\WireCore\Actions\Concerns\HasIcons;
use NyonCode\WireCore\Actions\Concerns\HasKeyboardShortcut;
use NyonCode\WireCore\Actions\Concerns\HasLifecycle;
use NyonCode\WireCore\Actions\Concerns\HasLoadingState;
use NyonCode\WireCore\Actions\Concerns\HasModal;
use NyonCode\WireCore\Actions\Concerns\HasVisibility;
use NyonCode\WireCore\Actions\Concerns\Queueable;
use NyonCode\WireCore\Core\Actions\ActionResult;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Concerns\HasColor;
use NyonCode\WireCore\Foundation\Concerns\HasSize;
use NyonCode\WireCore\Foundation\Contracts\ActionContract;
use ReflectionMethod;

/**
 * Abstract BaseAction
 *
 * Shared foundation for Action, BulkAction, and HeaderAction.
 * Eliminates duplicated name, label, icon, color, size, outlined, tooltip,
 * actionCallback, and all trait wiring across all three action types.
 *
 * @author Ondřej Nyklíček
 *
 * @phpstan-consistent-constructor
 */
#[AllowDynamicProperties]
abstract class BaseAction implements ActionContract, Htmlable
{
    use CanBeTransactional;
    use HasColor;
    use HasDynamicProperties;
    use HasIcons;
    use HasKeyboardShortcut;
    use HasLifecycle;
    use HasLoadingState;
    use HasModal;
    use HasVisibility;
    use Macroable;
    use Queueable;

    /**
     * Canonical base class string for every rendered action button. The single
     * source consumed by both {@see getButtonClasses()} (record-less fallback)
     * and {@see Action::toButtonRenderArray()} (per-record assembly).
     */
    public const BUTTON_BASE_CLASSES = 'inline-flex items-center justify-center font-medium rounded-lg transition-colors focus:outline-none focus:ring-2 focus:ring-offset-2 dark:focus:ring-offset-gray-800';

    public string $name;

    protected ?string $label = null;

    protected ?string $icon = null;

    protected ?string $iconPosition = 'before';

    protected ?string $color = Color::Primary->value;

    protected ?string $size = 'sm';

    protected bool $outlined = false;

    protected ?Closure $actionCallback = null;

    protected ?string $tooltip = null;

    /** @var array<string, string> */
    protected array $extraAttributes = [];

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    public static function make(string $name): static
    {
        return new static($name);
    }

    // ─── Fluent setters ─────────────────────────────────────────

    /** Render the action as an outlined button instead of a solid one. */
    public function outlined(bool $outlined = true): static
    {
        $this->outlined = $outlined;

        return $this;
    }

    /** Set the callback run when the action executes (receives the record where applicable). */
    public function action(Closure $callback): static
    {
        $this->actionCallback = $callback;

        return $this;
    }

    public function getActionCallback(): ?Closure
    {
        return $this->actionCallback;
    }

    /**
     * Refuse to run until {@see action()} names what running means.
     *
     * For a preset whose label promises a change it cannot make by itself — a
     * delete, a restore — run without a callback it would do nothing and still
     * look done. It refuses instead, with a message saying the callback is
     * missing; `->action()` replaces the refusal.
     */
    protected function refuseUntilGivenAnAction(): static
    {
        return $this->action(static fn (): ActionResult => ActionResult::failure(
            Trans::get('wire-core::actions.preset_without_action'),
        ));
    }

    // ─── Getters ────────────────────────────────────────────────

    public function getName(): string
    {
        return $this->name;
    }

    public function getIconPosition(): string
    {
        return $this->iconPosition ?? 'before';
    }

    public function isOutlined(): bool
    {
        return $this->outlined;
    }

    // ─── Rendering helpers ──────────────────────────────────────

    /**
     * Resolve solid color classes for buttons.
     */
    protected function resolveSolidColorClasses(string $color): string
    {
        return $this->getSolidColorClasses($color);
    }

    /**
     * Resolve outlined color classes for buttons.
     */
    protected function resolveOutlinedColorClasses(string $color): string
    {
        return $this->getOutlinedColorClasses($color);
    }

    /**
     * Resolve icon button color classes.
     */
    protected function resolveIconButtonColorClasses(string $color): string
    {
        return $this->getIconButtonColorClasses($color);
    }

    /**
     * Resolve "quiet" color classes (neutral at rest, color on hover/focus).
     */
    protected function resolveQuietColorClasses(string $color): string
    {
        return $this->getQuietButtonColorClasses($color);
    }

    /**
     * Canonical color classes for a rendered action button (solid or outlined).
     *
     * Delegates to the shared Foundation color resolver so action views never
     * re-encode the palette. Used by the header/bulk action Blade partials.
     */
    public function getButtonColorClasses(): string
    {
        $color = $this->getColor();

        return $this->isOutlined()
            ? $this->getOutlinedColorClasses($color)
            : $this->getSolidColorClasses($color);
    }

    /**
     * Full CSS class string for a rendered action button (base + size + color).
     *
     * Public counterpart to Action::getRenderData()'s class assembly, used by the
     * header/bulk action Blade fallback where no per-record render data exists.
     */
    public function getButtonClasses(): string
    {
        $isIconButton = method_exists($this, 'isIconButton') && $this->isIconButton();
        $size = $this->getSize();

        return self::BUTTON_BASE_CLASSES." {$this->resolveButtonSizeClasses($isIconButton, $size)} {$this->getButtonColorClasses()}";
    }

    /**
     * Canonical ghost/menu-item color classes (dropdown items).
     *
     * Delegates to the shared Foundation resolver. Used by the row-action
     * dropdown-item Blade partial.
     */
    public function getMenuItemColorClasses(?string $color = null): string
    {
        return $this->getGhostColorClasses($color);
    }

    /**
     * Resolve button size classes.
     */
    protected function resolveButtonSizeClasses(bool $isIconButton, string $size): string
    {
        return HasSize::getButtonSizeClasses($size, $isIconButton);
    }

    /**
     * This action's own markup, so it can be echoed — `{{ $action }}` in Blade,
     * or handed to any slot that takes an Htmlable.
     *
     * Each kind owns that markup in its `render()` — a row action the canonical
     * button, a header or bulk action its toolbar button — and this goes through
     * it rather than beside it. `render()` is deliberately not declared here: an
     * application's own subclass may already have one with a signature of its
     * own, and declaring it would stop that class from loading. A subclass with
     * no `render()` callable without arguments draws what it drew before —
     * nothing.
     *
     * The button it draws calls the host by the action's NAME — an `Action`
     * renders `mountAction('…')`, a header or bulk action the table's own
     * methods — so the click does something only on a host that can find that
     * name again: `WithActions` whose `actions()` lists it, a panel page, or
     * the table. The markup carries no closure; the host runs the action.
     */
    public function toHtml(): string
    {
        if (! method_exists($this, 'render')) {
            return '';
        }

        $render = new ReflectionMethod($this, 'render');

        if (! $render->isPublic() || $render->getNumberOfRequiredParameters() > 0) {
            return '';
        }

        return (string) $this->render();
    }
}
