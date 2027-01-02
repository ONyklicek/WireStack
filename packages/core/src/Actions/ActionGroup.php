<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use NyonCode\WireCore\Actions\Concerns\BelongsToActionGroup;
use NyonCode\WireCore\Actions\Concerns\HasBadge;
use NyonCode\WireCore\Actions\Concerns\HasIcons;
use NyonCode\WireCore\Actions\Contracts\RendersAsMenuItem;
use NyonCode\WireCore\Actions\Contracts\ResolvesActionClick;
use NyonCode\WireCore\Actions\Support\MenuDividers;
use NyonCode\WireCore\Actions\Support\MountActionClickResolver;
use NyonCode\WireCore\Actions\Support\RenderVisibility;
use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Concerns\HasColor;
use NyonCode\WireCore\Foundation\Concerns\HasContextualVisibility;
use NyonCode\WireCore\Foundation\Concerns\HasSheetOnMobile;
use NyonCode\WireCore\Foundation\Concerns\HasSize;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithColor;
use NyonCode\WireCore\Foundation\Enums\Placement;
use NyonCode\WireCore\Foundation\Enums\Size;
use NyonCode\WireCore\Foundation\Icons\Icon;
use NyonCode\WireCore\Foundation\Icons\IconSprite;
use NyonCode\WireCore\Foundation\Support\EnumResolver;
use NyonCode\WireCore\Foundation\Support\EvaluatesClosures;
use NyonCode\WireCore\Foundation\Support\MobileSheet;
use NyonCode\WireCore\Foundation\View\CoreClasses;
use NyonCode\WireCore\Foundation\View\Skeleton;

/**
 * Class ActionGroup - Enhanced with dividers, nested groups, badges, and auto-dividers.
 *
 * Usage:
 *   ActionGroup::make([
 *       EditAction::make(),
 *       ViewAction::make(),
 *       Action::divider(),              // manual divider
 *       DeleteAction::make()->action(fn ($record) => $record->delete()),
 *   ])
 *   ->divided(true)                     // auto-insert dividers between each action
 *   ->badge(fn () => 3)                 // badge count on trigger
 *   ->badgeColor('danger')
 *   ->dropdownWidth('w-56')
 *   ->dropdownPosition('bottom-end')
 *
 * @author Ondřej Nyklíček
 *
 * @phpstan-consistent-constructor
 */
class ActionGroup implements Htmlable
{
    /** The once-key `group.blade.php` emits its floating-ui scaffolding under. */
    public const FLOATING_ASSETS_ONCE = 'wire-core::actions.group.floating-assets';

    /**
     * One compiled shell per shape ({@see shellShapeKey()}), per instance — the
     * host rebuilds its actions on every request, as for an action's buttons.
     *
     * @var array<string, Skeleton>
     */
    private array $shellSkeletons = [];

    // A nested group is hidden with the group it sits in.
    use BelongsToActionGroup;
    use EvaluatesClosures;
    use HasBadge;
    use HasColor;

    // visible() / hidden() / isHidden($record): the same rule a row action has.
    use HasContextualVisibility {
        isHidden as protected isHiddenByOwnRule;
    }
    use HasIcons;
    use HasSheetOnMobile;

    // $color + color() come from the canonical colour-state owner
    // InteractsWithColor; getColor() is overridden below to keep the non-null
    // Gray fallback, and HasColor stays for the class-map resolvers.
    use InteractsWithColor;

    /**
     * Group items. A row {@see Action} is the common case; any {@see BaseAction}
     * that renders as a menu row is accepted, so a record-less surface (the table
     * toolbar's header actions) can collapse into the same canonical dropdown.
     *
     * @var array<int, BaseAction|ActionGroup>
     */
    public array $actions = [];

    // Each of these may be a Closure, resolved per row: it is called with the
    // `$record` the group sits on (null on a record-less surface like the
    // toolbar) and the group as `$component`, as every Foundation Closure is.
    public string|Closure|null $label = null;

    public string|Closure|null $icon = 'dots-vertical';

    protected string|Closure|null $size = 'sm';

    public string|Closure|null $tooltip = null;

    public bool $divided = false;

    public string $dropdownPosition = 'bottom-end';

    public string $dropdownWidth = 'w-48';

    /**
     * When true, the dropdown renders only its trigger plus a serialized spec of
     * its items; the menu markup is built client-side on first open. Opt-in because
     * it changes first-paint DOM and how a click is wired (a captured `$wire` call
     * instead of a server-rendered `wire:click`). See
     * architecture/plans/render-engine-htmlable-first.md §6.
     */
    protected bool $lazyMenu = false;

    /**
     * @param  array<int, BaseAction|ActionGroup>  $actions
     */
    public function __construct(array $actions)
    {
        $this->actions = $actions;

        // Hand the group to what it holds, so a hidden group's actions are
        // refused at execution too, not only left undrawn.
        foreach ($actions as $action) {
            $action->setParentGroup($this);
        }
    }

    /** Hidden by its own rule, or because a group it sits in is hidden for the context. */
    public function isHidden(mixed $context = null): bool
    {
        // Every item re-asks its group, once per question it is asked itself.
        return RenderVisibility::remember(
            $this,
            'hidden',
            $context,
            fn (): bool => $this->isHiddenByOwnRule($context) || $this->isHiddenByParentGroup($context),
        );
    }

    /**
     * @param  array<int, BaseAction|ActionGroup>  $actions
     */
    public static function make(array $actions): static
    {
        return new static($actions);
    }

    // ─── Fluent setters ─────────────────────────────────────────

    /** Set the trigger label (a string, or a Closure given the row's `$record`). */
    public function label(string|Closure|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    /** Set the trigger icon (an `Icon` enum, an icon name, or a Closure given the row's `$record`). */
    public function icon(string|Icon|Closure|null $icon): static
    {
        $this->icon = $icon instanceof Icon ? $icon->value() : $icon;

        return $this;
    }

    /** Set the trigger size (a `Size` enum, a keyword, or a Closure given the row's `$record`). */
    public function size(string|Size|Closure|null $size): static
    {
        $this->size = $size instanceof Size ? $size->value : $size;

        return $this;
    }

    /** Set the trigger tooltip (a string, or a Closure given the row's `$record`). */
    public function tooltip(string|Closure|null $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    public function dropdownPosition(string|Placement $position): static
    {
        $this->dropdownPosition = $position instanceof Placement ? $position->value : $position;

        return $this;
    }

    public function dropdownWidth(string $width): static
    {
        $this->dropdownWidth = $width;

        return $this;
    }

    /**
     * Auto-insert dividers between each action.
     */
    public function divided(bool $divided = true): static
    {
        $this->divided = $divided;

        return $this;
    }

    /**
     * Defer the dropdown menu markup to the client. The row only renders the
     * trigger and a JSON spec of the items; the menu is built on first open. Trades
     * a small open-time cost for a large drop in per-row render work on tables with
     * many action-group rows. Opt-in — the default eager render is unchanged.
     */
    public function lazyMenu(bool $lazy = true): static
    {
        $this->lazyMenu = $lazy;

        return $this;
    }

    public function isLazyMenu(): bool
    {
        return $this->lazyMenu;
    }

    // ─── Getters ────────────────────────────────────────────────

    public function getLabel(?Model $record = null): ?string
    {
        return $this->resolveForRecord($this->label, $record);
    }

    public function getIcon(?Model $record = null): ?string
    {
        $icon = $this->resolveForRecord($this->icon, $record);
        $icon = EnumResolver::icon($icon) ?? $icon;

        return $icon instanceof Icon ? $icon->value() : $icon;
    }

    public function getColor(?Model $record = null): string
    {
        return $this->resolveColorState(['record' => $record]) ?? Color::Gray->value;
    }

    public function getSize(?Model $record = null): string
    {
        $size = $this->resolveForRecord($this->size, $record);

        return ($size instanceof Size ? $size->value : $size) ?? 'sm';
    }

    public function getTooltip(?Model $record = null): ?string
    {
        return $this->resolveForRecord($this->tooltip, $record);
    }

    /** A trigger property with its Closure, if any, asked about the row. */
    protected function resolveForRecord(mixed $value, ?Model $record): mixed
    {
        return $this->evaluate($value, ['record' => $record]);
    }

    public function isDivided(): bool
    {
        return $this->divided;
    }

    public function getDropdownPositionValue(): string
    {
        return $this->dropdownPosition;
    }

    public function getDropdownWidth(): string
    {
        return $this->dropdownWidth;
    }

    /**
     * @return array<int, BaseAction|ActionGroup>
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * Get visible actions for a record.
     * Filters out hidden actions but preserves dividers.
     *
     * The record is optional: a group on a record-less surface still asks each
     * action whether it may run, only without a record to judge by.
     */
    /**
     * @return array<int, BaseAction|ActionGroup>
     */
    public function getVisibleActions(?Model $record = null): array
    {
        $visible = [];

        foreach ($this->actions as $action) {
            if ($action instanceof Action && $action->isDivider()) {
                $visible[] = $action;
            } elseif ($action instanceof BaseAction) {
                if ($action->canExecute($record)) {
                    $visible[] = $action;
                }
            } elseif (! $action->isHidden($record)) {
                $visible[] = $action;
            }
        }

        // Remove leading/trailing dividers and consecutive dividers
        return $this->cleanDividers($visible);
    }

    /**
     * Get visible actions with auto-dividers inserted if $this->divided is true.
     */
    /**
     * @return array<int, BaseAction|ActionGroup>
     */
    public function getVisibleActionsWithDividers(?Model $record = null): array
    {
        $visible = $this->getVisibleActions($record);

        if (! $this->divided || count($visible) <= 1) {
            return $visible;
        }

        // Insert dividers between non-divider actions
        $result = [];
        $lastWasAction = false;

        foreach ($visible as $action) {
            $isDivider = $action instanceof Action && $action->isDivider();

            if ($lastWasAction && ! $isDivider) {
                $result[] = Action::divider();
            }

            $result[] = $action;
            $lastWasAction = ! $isDivider;
        }

        return $result;
    }

    /**
     * Remove orphaned dividers (leading, trailing, consecutive).
     */
    /**
     * @param  array<int, BaseAction|ActionGroup>  $actions
     * @return array<int, BaseAction|ActionGroup>
     */
    protected function cleanDividers(array $actions): array
    {
        return MenuDividers::clean($actions);
    }

    // ─── Rendering helpers ──────────────────────────────────────

    public function getTriggerClasses(?Model $record = null): string
    {
        $base = 'inline-flex items-center justify-center font-medium rounded-lg transition-colors focus:outline-none focus:ring-2 focus:ring-offset-2 dark:focus:ring-offset-gray-800';
        $sizeClasses = HasSize::getButtonSizeClasses($this->getSize($record), iconOnly: ! $this->getLabel($record));
        $colorClasses = $this->getIconButtonColorClasses($this->getColor($record));

        return "{$base} {$sizeClasses} {$colorClasses}";
    }

    public function getTriggerIconHtml(?Model $record = null): Htmlable
    {
        $icon = $this->getIcon($record);

        if (! $icon) {
            return new HtmlString('');
        }
        $size = $this->getLabel($record) ? 'w-4 h-4' : 'w-5 h-5';

        return new HtmlString($this->renderIconSvg($icon, $size));
    }

    public function getChevronSvg(): Htmlable
    {
        return new HtmlString($this->renderIconSvg('chevron-down', 'w-4 h-4'));
    }

    public function getDropdownPositionClasses(): string
    {
        return Placement::resolve($this->dropdownPosition)->panelClasses();
    }

    /**
     * Tailwind transform-origin for the dropdown panel.
     *
     * Positioning itself is delegated to Floating UI (so the teleported panel
     * escapes the table's overflow context); only the scale transition origin
     * still needs a static class.
     */
    public function getDropdownOriginClass(): string
    {
        return Placement::resolve($this->dropdownPosition)->originClass();
    }

    /**
     * Config consumed by the `wireDropdown` Alpine component (Floating UI).
     *
     * Placement maps 1:1 to the fluent dropdownPosition() vocabulary; the offset
     * is the gap (px) between trigger and panel.
     *
     * @return array{placement: string, offset: int, sheetOnMobile: bool}
     */
    public function getDropdownConfig(): array
    {
        $placement = Placement::resolve($this->dropdownPosition)->value;

        return [
            'placement' => $placement,
            'offset' => 6,
            'sheetOnMobile' => $this->usesSheetOnMobile(),
            'sheetBreakpoint' => MobileSheet::px($this->getMobileBreakpoint()),
        ];
    }

    /**
     * Count only executable actions, ignoring dividers and nested empties.
     *
     * A group with one real action plus dividers should still collapse to a
     * single inline button rather than a dropdown.
     *
     * @param  array<int, BaseAction|ActionGroup>  $items
     */
    public function countExecutableActions(array $items): int
    {
        $count = 0;

        foreach ($items as $item) {
            if ($item instanceof Action && $item->isDivider()) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    /**
     * Render the single visible action inline (used when the group collapses).
     *
     * A row action renders through the record/click pipeline; anything else —
     * a header action, which owns its host wiring — renders itself.
     */
    public function getSingleActionHtml(?Model $record = null, ?ResolvesActionClick $click = null): Htmlable
    {
        foreach ($this->getVisibleActions($record) as $item) {
            if ($item instanceof Action && $item->isDivider()) {
                continue;
            }

            return new HtmlString($item instanceof Action
                ? $item->render($record, $click)
                : $item->toHtml());
        }

        return new HtmlString('');
    }

    /**
     * Render every dropdown menu item (actions + dividers) as one HTML fragment.
     *
     * This is the canonical owner of dropdown body markup. Auto-dividers
     * (divided()) and manual Action::divider() entries are resolved here so the
     * group views only emit {{ $group->getDropdownItemsHtml($record) }}.
     */
    public function getDropdownItemsHtml(?Model $record = null, ?ResolvesActionClick $click = null): Htmlable
    {
        $html = '';

        foreach ($this->getVisibleActionsWithDividers($record) as $item) {
            $html .= match (true) {
                $item instanceof self => $item->render($record, $click),
                $item instanceof RendersAsMenuItem => $item->renderForDropdown($record, $click),
                // An action with no menu surface of its own falls back to its
                // own rendering rather than being silently dropped.
                default => $item->toHtml(),
            };
        }

        return new HtmlString($html);
    }

    /**
     * Serialize the dropdown items to a spec the client renders on first open
     * ({@see lazyMenu()}). This is the data-shaped mirror of dropdown-item.blade.php:
     * each item carries its already-resolved content (icon SVG, label, classes) and
     * click target, so a lazy menu ships one JSON array per row instead of rendering
     * N Blade views. A nested group is not expanded lazily — its rendered fragment is
     * shipped as-is.
     *
     * Icons in it are drawn inline even inside a sprite scope ({@see IconSprite}):
     * the spec reaches the page as JSON and becomes markup only when the menu
     * opens, so a `<use>` in it would point at a symbol only if something else on
     * the row happened to carry it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDropdownItemSpecs(?Model $record = null, ?ResolvesActionClick $click = null): array
    {
        return app(IconSprite::class)->inline(fn (): array => $this->buildDropdownItemSpecs($record, $click));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildDropdownItemSpecs(?Model $record, ?ResolvesActionClick $click): array
    {
        $click ??= new MountActionClickResolver;
        $specs = [];

        foreach ($this->getVisibleActionsWithDividers($record) as $item) {
            if ($item instanceof self) {
                $specs[] = ['type' => 'html', 'html' => $item->render($record, $click)];

                continue;
            }

            // Only a row Action has the per-record vocabulary the spec shape is
            // built from; anything else ships as its rendered fragment.
            if (! $item instanceof Action) {
                $specs[] = [
                    'type' => 'html',
                    'html' => $item instanceof RendersAsMenuItem
                        ? $item->renderForDropdown($record, $click)
                        : $item->toHtml(),
                ];

                continue;
            }

            if ($item->isDivider()) {
                $specs[] = ['type' => 'divider'];

                continue;
            }

            $icon = $item->getIcon($record);
            $disabled = $item->isDisabled($record);
            $url = $item->getUrl($record);

            $base = [
                'label' => (string) $item->getLabel($record),
                'iconHtml' => $icon ? $item->renderIconSvg($icon, CoreClasses::get('wc-menu-icon')) : '',
                'testId' => 'menu-action-'.$item->getName(),
                'shortcut' => $item->getKeyboardShortcutLabel(),
                'shortcutKeydown' => $item->getAlpineKeydownExpression(),
            ];

            if ($url && ! $disabled) {
                $specs[] = [...$base, 'type' => 'link', 'href' => $url, 'newTab' => $item->shouldOpenUrlInNewTab(), 'navigate' => $item->shouldNavigateTo($url, $item->shouldOpenUrlInNewTab()), 'classes' => $this->menuItemClasses($item, $record, false)];

                continue;
            }

            if ($disabled) {
                $specs[] = [...$base, 'type' => 'disabled', 'classes' => $this->menuItemClasses($item, $record, true)];

                continue;
            }

            [$method, $args] = self::parseClickExpression($click->clickHandler($item, $record));
            $specs[] = [...$base, 'type' => 'button', 'method' => $method, 'args' => $args, 'classes' => $this->menuItemClasses($item, $record, false)];
        }

        return $specs;
    }

    /**
     * Menu-item classes, byte-identical to dropdown-item.blade.php so a lazily
     * rendered item looks the same as an eagerly rendered one.
     */
    private function menuItemClasses(Action $item, ?Model $record, bool $disabled): string
    {
        $base = 'group '.CoreClasses::get('wc-menu-item');

        return $disabled
            ? "{$base} text-gray-400 dark:text-gray-500 cursor-not-allowed"
            : "{$base} {$item->getMenuItemColorClasses($item->getColor($record))}";
    }

    /**
     * Split a bare Livewire click expression (`method('a', 'b')`) into its method
     * and single-quoted scalar arguments, so the client can invoke it as
     * `$wire[method](...args)` without evaluating a string (CSP-safe). Resolvers in
     * this project only ever emit that shape.
     *
     * @return array{0: string, 1: array<int, string>}
     */
    private static function parseClickExpression(string $expr): array
    {
        if (! preg_match('/^(\w+)\((.*)\)$/s', $expr, $m)) {
            return [$expr, []];
        }

        preg_match_all("/'([^']*)'/", $m[2], $args);

        // Resolvers encode what they write (Js::from), so `\u0027` stands for a
        // quote: nothing evaluates the string here, the escapes are read back.
        // A literal that is no JSON string is taken as it stands.
        return [$m[1], array_map(function (string $arg): string {
            $value = json_decode('"'.$arg.'"');

            return is_string($value) ? $value : $arg;
        }, $args[1])];
    }

    public function render(?Model $record = null, ?ResolvesActionClick $click = null): string
    {
        if ($this->isHidden($record)) {
            return '';
        }

        $visible = $this->getVisibleActions($record);
        if (empty($visible)) {
            return '';
        }

        // A lazy menu carries its items as JSON in the shell, per record, and a
        // lone action renders as its button: both keep the view per render.
        $items = $this->getVisibleActionsWithDividers($record);
        if ($this->isLazyMenu() || $this->countExecutableActions($items) <= 1) {
            return view('wire-core::actions.group', [
                'group' => $this,
                'record' => $record,
                'click' => $click,
            ])->render();
        }

        // Everything else is a shell — the trigger and a teleported panel — that
        // is the same for every row of a table, around the menu items, which are
        // not. So the shell is compiled once per shape with the items as a slot
        // (raw markup, one position), the way an action's button is
        // ({@see Action::render()}), and a row costs its items alone.
        //
        // The floating-ui scaffolding the view emits once per request is taken
        // out of the shell and emitted here, under the same once-key, so it is
        // not spliced into every row.
        $shell = $this->shellSkeletons[$this->shellShapeKey($record)] ??= Skeleton::compile(
            view('wire-core::actions.group', [
                'group' => $this,
                'record' => $record,
                'click' => $click,
                'itemsSlot' => new HtmlString(Skeleton::slot('items')),
            ])->render(),
            'items',
        );

        return $this->floatingAssetsOnce().$shell->fill([
            'items' => $this->getDropdownItemsHtml($record, $click)->toHtml(),
        ]);
    }

    /**
     * The `@once` scaffolding of the group view, from the view's own once-key:
     * the first group of a request carries it, whichever path renders it.
     */
    private function floatingAssetsOnce(): string
    {
        $factory = view();

        if ($factory->hasRenderedOnce(self::FLOATING_ASSETS_ONCE)) {
            return '';
        }

        $factory->markAsRenderedOnce(self::FLOATING_ASSETS_ONCE);

        return view('wire-core::partials.floating-assets')->render();
    }

    /**
     * Everything the group shell reads from the group and the record — every
     * call `group.blade.php` makes outside the menu items. Keep it in step with
     * the view: a value missing here would let two rows share a trigger they
     * should not.
     */
    private function shellShapeKey(?Model $record): string
    {
        return md5(serialize([
            $this->getTriggerClasses($record),
            $this->getTooltip($record),
            $this->getLabel($record),
            $this->getTriggerIconHtml($record)->toHtml(),
            $this->getChevronSvg()->toHtml(),
            $this->getBadgeHtml()->toHtml(),
            $this->getDropdownConfig(),
            $this->usesSheetOnMobile(),
            $this->getMobileBreakpoint(),
            $this->getDropdownOriginClass(),
            $this->getDropdownWidth(),
        ]));
    }

    /**
     * The same markup as {@see render()}, record-less, with each item's default
     * click — so a group echoes like any one of its actions.
     */
    public function toHtml(): string
    {
        return $this->render();
    }
}
