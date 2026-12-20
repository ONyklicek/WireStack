<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions;

use Closure;
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Contracts\DelegatesActionClick;
use NyonCode\WireCore\Actions\Contracts\RendersAsButton;
use NyonCode\WireCore\Actions\Contracts\RendersAsMenuItem;
use NyonCode\WireCore\Actions\Contracts\ResolvesActionClick;
use NyonCode\WireCore\Actions\Support\FixedClickResolver;
use NyonCode\WireCore\Actions\Support\MountActionClickResolver;
use NyonCode\WireCore\Core\Support\Deprecation;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithClientNavigation;
use NyonCode\WireCore\Foundation\View\ExtraAttributes;
use NyonCode\WireCore\Foundation\View\Markup;
use NyonCode\WireCore\Foundation\View\Primitives;
use NyonCode\WireCore\Foundation\View\Skeleton;

/**
 * Class Action - Row-level action with lifecycle hooks, dynamic properties, and more.
 *
 * Now extends BaseAction which provides shared traits and properties.
 *
 * @author Ondřej Nyklíček
 *
 * @phpstan-consistent-constructor
 */
class Action extends BaseAction implements RendersAsButton, RendersAsMenuItem
{
    // Only a row action has one record to lock against; a header action has none
    // and a bulk action has a set, which is why this sits here and not on
    // BaseAction alongside its siblings.
    use Concerns\HasOptimisticLock;
    use InteractsWithClientNavigation;

    protected bool $hideLabel = false;

    /** Static URL — record-independent, so it resolves on record-less surfaces too. */
    protected ?string $url = null;

    /** Per-record URL — needs a record, so it stays null without one. */
    protected ?Closure $urlCallback = null;

    protected bool $openUrlInNewTab = false;

    protected bool $iconButton = false;

    /** Render with the "quiet" resting style (neutral until hover/focus). Set by the table. */
    protected bool $quiet = false;

    /** Escape hatch: force the solid filled button even under a quiet table. */
    protected bool $solid = false;

    protected bool $isDivider = false;

    /**
     * Create a visual divider for use in ActionGroup.
     */
    public static function divider(): static
    {
        $action = new static('__divider__');
        $action->isDivider = true;

        return $action;
    }

    // ─── Fluent setters ─────────────────────────────────────────

    /** Render as an icon-only button (no visible label text). */
    public function iconButton(bool $iconButton = true): static
    {
        $this->iconButton = $iconButton;

        return $this;
    }

    /**
     * Render with the quiet resting style (neutral text at rest, color on
     * hover/focus). Normally set for the whole table via Table::actionsStyle('quiet');
     * exposed fluently so a single action can opt in too.
     */
    public function quiet(bool $quiet = true): static
    {
        $this->quiet = $quiet;

        return $this;
    }

    /**
     * Force the solid filled button, overriding a quiet table. Use for the one
     * deliberately prominent action in a row (e.g. "Approve").
     */
    public function solid(bool $solid = true): static
    {
        $this->solid = $solid;

        return $this;
    }

    /**
     * Hide the label text, leaving the icon — the name every labelled component
     * uses (`HasLabel::hiddenLabel()`). The label still resolves, for the tooltip
     * and assistive technology. For the square icon-button style, see
     * {@see iconButton()}, which changes how the button looks, not what it says.
     */
    public function hiddenLabel(bool $condition = true): static
    {
        $this->hideLabel = $condition;

        return $this;
    }

    /**
     * Hide the label text, leaving the icon.
     *
     * @deprecated since 2.11, use hiddenLabel() instead; removed in 3.0.
     */
    public function hideLabel(bool $hideLabel = true): static
    {
        Deprecation::method('Action::hideLabel', 'Action::hiddenLabel', '3.0');

        return $this->hiddenLabel($hideLabel);
    }

    /**
     * Hide the label text, leaving the icon.
     *
     * @deprecated since 2.11, use hiddenLabel() instead; removed in 3.0.
     */
    public function onlyIcon(bool $onlyIcon = true): static
    {
        Deprecation::method('Action::onlyIcon', 'Action::hiddenLabel', '3.0');

        return $this->hiddenLabel($onlyIcon);
    }

    /**
     * Make the action navigate to a URL instead of running a callback.
     *
     * A string URL is record-independent and therefore also resolves where the
     * action renders without one (the table's empty state); a Closure receives
     * the record and stays unresolved — null — when there is none.
     */
    public function url(Closure|string $url, bool $openInNewTab = false): static
    {
        if ($url instanceof Closure) {
            $this->urlCallback = $url;
            $this->url = null;
        } else {
            $this->url = $url;
            $this->urlCallback = null;
        }

        $this->openUrlInNewTab = $openInNewTab;

        return $this;
    }

    // ─── Getters ────────────────────────────────────────────────

    public function isIconButton(): bool
    {
        return $this->iconButton;
    }

    public function isQuiet(): bool
    {
        return $this->quiet;
    }

    public function isSolid(): bool
    {
        return $this->solid;
    }

    public function isLabelHidden(): bool
    {
        return $this->hideLabel;
    }

    /**
     * @deprecated since 2.11, use isLabelHidden() instead; removed in 3.0.
     */
    public function isHideLabel(): bool
    {
        Deprecation::method('Action::isHideLabel', 'Action::isLabelHidden', '3.0');

        return $this->isLabelHidden();
    }

    public function isDivider(): bool
    {
        return $this->isDivider;
    }

    public function shouldOpenUrlInNewTab(): bool
    {
        return $this->openUrlInNewTab;
    }

    /**
     * Resolve the navigation URL, with or without a record.
     *
     * A per-record Closure needs a record and yields null without one; a static
     * string URL resolves either way, which is what lets the same action render
     * on a record-less surface such as the table's empty state.
     */
    public function getUrl(?Model $record = null): ?string
    {
        if ($this->urlCallback !== null) {
            return $record !== null ? ($this->urlCallback)($record) : null;
        }

        return $this->url;
    }

    // ─── Rendering ──────────────────────────────────────────────

    /**
     * Memoised record-invariant render fragments (classes + icon SVG). Built once
     * per action and reused across every row, unless a visual property is a
     * per-record closure (then it is recomputed per record).
     *
     * @var array<string, string>|null
     */
    private ?array $staticRenderCache = null;

    /**
     * One compiled button per shape, keyed by {@see buttonShapeKey()}.
     *
     * Per instance, which is per render: the host rebuilds its actions on every
     * Livewire request, so nothing here outlives the markup it belongs to.
     *
     * @var array<string, Skeleton>
     */
    private array $buttonSkeletons = [];

    /**
     * One compiled menu item per shape, keyed by {@see dropdownShapeKey()} —
     * the dropdown twin of {@see $buttonSkeletons}, with the same lifetime.
     *
     * @var array<string, Skeleton>
     */
    private array $dropdownSkeletons = [];

    /**
     * Render this action's button through the canonical core view.
     *
     * The host supplies a {@see ResolvesActionClick} so core never hardcodes a
     * table/form Livewire method; without one a standalone `mountAction()` is used.
     *
     * The record is optional — matching {@see RendersAsButton::toButtonRenderArray()},
     * which this delegates to — so an action can render on a record-less surface
     * such as the table's empty state.
     */
    public function render(?Model $record = null, ?ResolvesActionClick $click = null): string
    {
        if ($this->isDivider) {
            return $this->renderDivider();
        }

        if (! $this->canExecute($record)) {
            return '';
        }

        $click ??= new MountActionClickResolver;

        // Rendered once per SHAPE, then spliced — a table's action column was the
        // last `view()->render()` per row in the engine (two, in fact: the button
        // view and the content partial it includes), and an action button is the
        // same markup for every row bar one value.
        //
        // Two values are, and both are slots. The click expression lands in
        // `wire:click` and up to three `wire:target`s; the morph key
        // (`act-{key}-{name}`) in the button's `wire:key`. Every one of them is a
        // Blade `{{ }}` inside an attribute: one slot, one position kind, one
        // encoding per slot, which is what makes this safe (see Skeleton). The key
        // was once read from the record inside the compiled view instead, which
        // gave every row of a shape the first row's key.
        //
        // Everything else the view reads is the shape key below, so a row whose
        // button differs in ANY other way — a per-record label, colour, icon,
        // tooltip, url, disabled state, extra attribute — simply lands on a
        // different skeleton and is rendered for itself. Correctness does not
        // depend on guessing which of those an action uses.
        //
        // A host that makes the call itself ({@see DelegatesActionClick}) gets
        // its own attributes instead of `wire:click`, and no `wire:key` —
        // decided here, against the real resolver, because the view only ever
        // sees the slots standing in for it. The attributes are a slot of their
        // own (pre-escaped, one position inside the tag), since they name the
        // record.
        $delegated = $this->delegatedAttributes($record, $click);
        $shape = $this->buttonShapeKey($record, $click).($delegated !== null ? ':d' : '');

        $skeleton = $this->buttonSkeletons[$shape] ??= Skeleton::compile(
            view('wire-core::actions.button', [
                'action' => $this,
                'record' => $record,
                'click' => new FixedClickResolver(Skeleton::slot('click')),
                'morphKey' => $record !== null ? Skeleton::slot('morphKey') : null,
                'urlSlot' => Skeleton::slot('url'),
                'delegated' => $delegated !== null ? Skeleton::slot('delegated') : null,
            ])->render(),
            'click',
            'morphKey',
            'delegated',
            'url',
        );

        return $skeleton->fill([
            'click' => e($click->clickHandler($this, $record)),
            'morphKey' => $record !== null ? e('act-'.$record->getKey().'-'.$this->getName()) : '',
            'delegated' => self::attributeString($delegated ?? []),
            'url' => e((string) $this->getUrl($record)),
        ]);
    }

    /**
     * Everything a rendered button depends on EXCEPT its slots: the click
     * expression, the morph key and the url.
     *
     * The view reads the render array, and calls three methods on the action
     * directly (`isHidden`, `getLabel`, `getName`) — all four are folded in here,
     * so two records sharing a key really do produce identical markup once the
     * click expression is spliced.
     */
    private function buttonShapeKey(?Model $record, ResolvesActionClick $click): string
    {
        $data = $this->toButtonRenderArray($record, $click);

        // The two the skeleton splices for the click, and the record key, which
        // reaches the markup only through the morph-key slot. Whether there is a
        // record at all is shape: a record-less button carries no key.
        unset($data['wireClick'], $data['loadingTarget'], $data['recordKey']);

        // The url is a slot too — a per-record link (`/orders/{id}`) is the
        // common case, and folding it in made every row a shape of its own.
        // Whether there is one is shape (a link or a button); what it says to
        // the browser — `navigate`, `target` — stays in $data, resolved from
        // the real url.
        $data['url'] = (bool) $data['url'];

        return md5(serialize([
            $data,
            $record !== null,
            $this->isHidden($record),
            $this->getLabel($record),
            $this->getName(),
        ]));
    }

    /**
     * Render this action as a dropdown menu item (used inside an ActionGroup).
     *
     * Dividers resolve to the shared separator partial; everything else renders
     * through the canonical dropdown-item partial so menu rows stay consistent.
     *
     * The record is optional for the same reason {@see render()} makes it optional:
     * a group can be built on a record-less surface (the table toolbar), and an
     * action whose visibility or URL needs a record simply resolves without one.
     */
    public function renderForDropdown(?Model $record = null, ?ResolvesActionClick $click = null): string
    {
        if ($this->isDivider) {
            return $this->renderDivider();
        }

        if (! $this->canExecute($record)) {
            return '';
        }

        $click ??= new MountActionClickResolver;

        // Once per SHAPE, then spliced — the same move as {@see render()}, for the
        // same reason: a table's row context menu renders every item for every
        // row, and was measured at 30–45% of a whole table render (11 items on 25
        // rows: 91 of 283 ms). The click expression is again the one per-record
        // value in the output, a Blade `{{ }}` inside `wire:click`; everything
        // else the view reads is folded into the shape key, so an item that
        // differs in any other way lands on a skeleton of its own.
        $delegated = $this->delegatedAttributes($record, $click);

        $skeleton = $this->dropdownSkeletons[$this->dropdownShapeKey($record).($delegated !== null ? ':d' : '')] ??= Skeleton::compile(
            Markup::squeeze(view('wire-core::actions.dropdown-item', [
                'action' => $this,
                'record' => $record,
                'click' => new FixedClickResolver(Skeleton::slot('click')),
                'urlSlot' => Skeleton::slot('url'),
                'delegated' => $delegated !== null ? Skeleton::slot('delegated') : null,
            ])->render()),
            'click',
            'delegated',
            'url',
        );

        return $skeleton->fill([
            'click' => e($click->clickHandler($this, $record)),
            'delegated' => self::attributeString($delegated ?? []),
            'url' => e((string) $this->getUrl($record)),
        ]);
    }

    /**
     * Everything `dropdown-item.blade.php` reads EXCEPT the click expression and the url.
     *
     * The view calls these on the action directly — keep the list in step with
     * it. A value missing here would let two rows share markup they should not.
     */
    private function dropdownShapeKey(?Model $record): string
    {
        // The url itself is a slot; whether there is one, and whether it
        // navigates (decided on the real url), are shape.
        $url = $this->getUrl($record);

        return md5(serialize([
            (bool) $url,
            $url ? $this->shouldNavigateTo($url) : null,
            $this->getLabel($record),
            $this->isDisabled($record),
            $this->getIcon($record),
            $this->getColor($record),
            $this->shouldOpenUrlInNewTab(),
            $this->getNavigatePreference(),
            $this->getKeyboardShortcutLabel(),
            $this->getShortcutKeyExpression(),
            $this->getShortcutHandler($record !== null),
            $this->getWireClickModifiers(),
            $this->getName(),
        ]));
    }

    /**
     * The attributes a host that makes the call itself wants in place of
     * `wire:click` ({@see DelegatesActionClick}), or null to render it as usual
     * — always null where the host's call could not reproduce `wire:click`
     * exactly: a loading indicator, click modifiers.
     *
     * @return array<string, string>|null
     */
    private function delegatedAttributes(?Model $record, ResolvesActionClick $click): ?array
    {
        if (! $click instanceof DelegatesActionClick
            || $this->hasLoadingIndicator()
            || $this->getWireClickModifiers() !== '') {
            return null;
        }

        return $click->delegatedAttributes($this, $record);
    }

    /**
     * `name="value"` pairs, each value escaped for a double-quoted attribute;
     * an empty value renders the bare name.
     *
     * @param  array<string, string>  $attributes
     */
    private static function attributeString(array $attributes): string
    {
        $out = [];

        foreach ($attributes as $name => $value) {
            $out[] = $value === '' ? e($name) : e($name).'="'.e($value).'"';
        }

        return implode(' ', $out);
    }

    /**
     * Render the shared visual separator partial.
     */
    public function renderDivider(): string
    {
        return view('wire-core::actions.partials.divider')->render();
    }

    /**
     * Resolve all render data for the canonical button view.
     *
     * Per-record dynamic properties (label, color, icon, disabled, extra
     * attributes) and the host-supplied click expression are resolved here so the
     * Blade view only echoes state.
     *
     * @return array<string, mixed>
     */
    public function toButtonRenderArray(?Model $record = null, ?ResolvesActionClick $click = null): array
    {
        $click ??= new MountActionClickResolver;
        $static = $this->staticRender($record);
        $loadingState = $this->getLoadingStateData();

        // Same bare expression drives wire:click and the wire:loading target.
        $clickHandler = $click->clickHandler($this, $record);

        $url = $this->getUrl($record);

        // An author's `class` joins the button's own here, once: the view writes
        // `class` itself, and a second one from the extra attributes would be
        // dropped by the browser.
        $extraAttributes = $this->getExtraAttributes($record);
        $extraClasses = ExtraAttributes::fromArray($extraAttributes)->classes();

        return [
            'url' => $url,
            'isButton' => ! $url,
            'classes' => $extraClasses === '' ? $static['classes'] : $static['classes'].' '.$extraClasses,
            'iconHtml' => $static['iconHtml'],
            // Not escaped here: the button-content view echoes this through {{ }},
            // which escapes it. Pre-escaping produced double-encoded labels (a
            // literal `&amp;` for `&`, `&lt;` shown as text).
            'label' => $this->hideLabel ? '' : $this->getLabel($record),
            'tooltip' => $this->getTooltip($record),
            'target' => $this->openUrlInNewTab ? '_blank' : null,
            'navigate' => $this->shouldNavigateTo($url, $this->openUrlInNewTab),
            // Record-less too: a header or page action disabled with a bool, or
            // a `fn () => …` closure, renders disabled like a row action does.
            'disabled' => $this->isDisabled($record),
            'recordKey' => $record?->getKey(),
            'actionName' => $this->name,
            'hasModal' => $this->hasModal,
            'hideLabel' => $this->hideLabel,
            'iconPosition' => $this->iconPosition,
            // Still the array a custom button view reads, less the `class`
            // already in `classes`.
            'extraAttributes' => array_diff_key($extraAttributes, ['class' => true]),
            // Keyboard shortcut
            'shortcut' => $this->getKeyboardShortcut(),
            'shortcutLabel' => $this->getKeyboardShortcutLabel(),
            'shortcutAlpine' => $this->getAlpineKeydownExpression(),
            'shortcutKeys' => $this->getShortcutKeyExpression(),
            'shortcutHandler' => $this->getShortcutHandler($record !== null),
            // Loading state
            'showLoading' => $loadingState['showLoading'],
            'loadingText' => $loadingState['loadingText'],
            'wireModifiers' => $loadingState['wireModifiers'],
            // Host-resolved click + the wire:target the loading indicator gates on.
            'wireClick' => $clickHandler,
            'loadingTarget' => $clickHandler,
            // Record-invariant spinner, resolved once per request (a wrapping
            // wire:loading span carries the per-row target, so this stays cacheable).
            'spinnerHtml' => app(Primitives::class)->spinner('w-4 h-4'),
        ];
    }

    /**
     * BC alias for {@see toButtonRenderArray()} kept for callers that pass a record.
     *
     * @deprecated since 2.11, use toButtonRenderArray() instead; removed in 3.0.
     *
     * @return array<string, mixed>
     */
    public function getRenderData(Model $record): array
    {
        Deprecation::method('Action::getRenderData', 'Action::toButtonRenderArray', '3.0');

        return $this->toButtonRenderArray($record);
    }

    /**
     * Record-invariant render fragments (button classes + icon SVG).
     *
     * Memoised across rows unless a visual property (color/size/icon) is a
     * per-record closure, in which case it is recomputed for the given record.
     *
     * @return array<string, string>
     */
    private function staticRender(?Model $record): array
    {
        if ($this->colorCallback !== null || $this->sizeCallback !== null || $this->iconCallback !== null) {
            return $this->computeStaticRender($record);
        }

        return $this->staticRenderCache ??= $this->computeStaticRender($record);
    }

    /**
     * @return array<string, string>
     */
    private function computeStaticRender(?Model $record): array
    {
        $color = $this->getColor($record);
        $icon = $this->getIcon($record);
        $size = $this->getSize($record);

        $colorClasses = $this->isIconButton()
            ? $this->resolveIconButtonColorClasses($color)
            : ($this->isOutlined()
                ? $this->resolveOutlinedColorClasses($color)
                : ($this->quiet && ! $this->solid
                    ? $this->resolveQuietColorClasses($color)
                    : $this->resolveSolidColorClasses($color)));

        $sizeClasses = $this->resolveButtonSizeClasses($this->isIconButton(), $size);

        return [
            'classes' => self::BUTTON_BASE_CLASSES." {$sizeClasses} {$colorClasses}",
            'iconHtml' => $icon
                ? $this->renderIconSvg($icon, $this->isIconButton() ? 'w-5 h-5' : 'w-4 h-4')
                : '',
        ];
    }
}
