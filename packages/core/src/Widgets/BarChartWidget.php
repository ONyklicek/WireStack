<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Widgets;

use NyonCode\WireCore\Exceptions\InvalidChartDataException;
use NyonCode\WireCore\Foundation\Concerns\HasColor;
use NyonCode\WireCore\Widgets\Concerns\HasWidgetItems;

/**
 * Pure-CSS bar chart widget (no JS/Chart.js dependency).
 *
 * Renders a list of {@see ChartItem}s as Tailwind-styled bars in one of three
 * visual modes:
 *
 *  - `vertical` + `finance` — vertical bars with the formatted value above and a
 *    "month / year" style caption below, on a light max-height track.
 *  - `vertical` + `system`  — vertical bars for system metrics (icon, label,
 *    percentage) on a 0–100 % track, with optional grid lines.
 *  - `horizontal` + `system` — horizontal progress bars (label + value rows).
 *
 * This is intentionally separate from {@see ChartWidget}, which is the JS
 * (Chart.js) line/bar/pie/doughnut widget. Both can coexist on a dashboard.
 */
class BarChartWidget extends Widget
{
    use HasColor;
    use HasWidgetItems;

    public const TYPES = ['vertical', 'horizontal'];

    public const VARIANTS = ['finance', 'system', 'default'];

    protected string $type = 'vertical';

    protected string $variant = 'default';

    protected bool $showGrid = false;

    protected bool $showMenu = false;

    /**
     * Absolute scale ceiling. When null the widget is in "percentage mode":
     * each item is scaled either by its own explicit percentage or relative to
     * the largest item value.
     */
    protected ?float $maxValue = null;

    /** Height of the vertical chart plot area, in pixels. */
    protected int $height = 240;

    /** Tailwind rounded scale suffix for the card + bars (e.g. xl, 2xl, lg). */
    protected string $rounded = '2xl';

    /** Render each bar's label rotated vertically beside the bar (fits long names). */
    protected bool $verticalLabels = false;

    /**
     * Set the bar orientation ("vertical" or "horizontal").
     *
     * @param  'vertical'|'horizontal'|string  $type
     */
    public function type(string $type): static
    {
        if (! in_array($type, self::TYPES, true)) {
            throw InvalidChartDataException::unknownType($type, self::TYPES);
        }

        $this->type = $type;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Set the visual variant ("finance", "system" or "default").
     *
     * @param  'finance'|'system'|'default'|string  $variant
     */
    public function variant(string $variant): static
    {
        if (! in_array($variant, self::VARIANTS, true)) {
            throw InvalidChartDataException::unknownVariant($variant, self::VARIANTS);
        }

        $this->variant = $variant;

        return $this;
    }

    public function getVariant(): string
    {
        return $this->variant;
    }

    /**
     * The class every entry in this chart's series has to be.
     *
     * `items()` itself lives in {@see HasWidgetItems}, which owns taking a
     * series, refusing the wrong class and resolving a closure against the
     * active filter for every widget that draws one.
     *
     * @return class-string<ChartItem>
     */
    protected function itemClass(): string
    {
        return ChartItem::class;
    }

    /** Show background grid lines behind the bars. */
    public function showGrid(bool $showGrid = true): static
    {
        $this->showGrid = $showGrid;

        return $this;
    }

    public function shouldShowGrid(): bool
    {
        return $this->showGrid;
    }

    /** Show the widget's context (overflow) menu. */
    public function showMenu(bool $showMenu = true): static
    {
        $this->showMenu = $showMenu;

        return $this;
    }

    public function shouldShowMenu(): bool
    {
        return $this->showMenu;
    }

    /** Fix the scale ceiling; null enables automatic percentage scaling. */
    public function maxValue(int|float|null $maxValue): static
    {
        $this->maxValue = $maxValue === null ? null : (float) $maxValue;

        return $this;
    }

    public function getMaxValue(): ?float
    {
        return $this->maxValue;
    }

    /** Set the plot area height in pixels (default 240). */
    public function height(int $height): static
    {
        $this->height = max(1, $height);

        return $this;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    /** Set the corner-radius scale for the card and bars (e.g. "lg", "xl", "2xl"). */
    public function rounded(string $rounded): static
    {
        $this->rounded = $rounded;

        return $this;
    }

    public function getRounded(): string
    {
        return $this->rounded;
    }

    /**
     * Render each bar's label rotated vertically (reading bottom-to-top) beside
     * the bar instead of horizontally in the header/caption — so long labels fit
     * without truncating or overflowing. Vertical charts only.
     */
    public function verticalLabels(bool $condition = true): static
    {
        $this->verticalLabels = $condition;

        return $this;
    }

    public function hasVerticalLabels(): bool
    {
        return $this->verticalLabels;
    }

    /**
     * Card corner-radius class for the chart container.
     *
     * Safe allow-list mapping of the owner-supplied {@see rounded()} value so no
     * arbitrary class reaches Tailwind; the view only consumes the result.
     */
    public function getCardRadiusClass(): string
    {
        return match ($this->rounded) {
            'none' => 'rounded-none',
            'sm' => 'rounded-sm',
            'md' => 'rounded-md',
            'lg' => 'rounded-lg',
            'xl' => 'rounded-xl',
            '3xl', 'full' => 'rounded-3xl',
            default => 'rounded-2xl',
        };
    }

    /**
     * Name of the rendering partial selected from the (already validated)
     * type + variant. Owns the partial-selection logic in PHP so the view just
     * includes `wire-core::widgets.bar-chart.{partial}`.
     */
    public function getPartialName(): string
    {
        return match (true) {
            $this->variant === 'finance' => 'vertical-finance',
            $this->type === 'horizontal' => 'horizontal-system',
            default => 'vertical-system',
        };
    }

    /**
     * Resolve the 0–100 fill percentage for an item.
     *
     * Precedence: explicit per-item percentage → absolute {@see $maxValue}
     * scaling → automatic scaling relative to the largest item value. The result
     * is always clamped into the [0, 100] range so the view never produces an
     * out-of-bounds bar.
     *
     * `$ceiling` is the scale the render already resolved (see
     * {@see getViewData()}); the views pass it so a closure series runs once
     * per render instead of once per bar. Omitted, it is resolved here.
     */
    public function percentageFor(ChartItem $item, ?float $ceiling = null): float
    {
        if ($item->hasPercentage()) {
            return (float) $item->getPercentage();
        }

        $ceiling ??= $this->maxValue ?? $this->resolveAutoMax();

        if ($ceiling <= 0.0) {
            return 0.0;
        }

        return max(0.0, min(100.0, $item->getValue() / $ceiling * 100));
    }

    /**
     * Largest item value, used as the scale ceiling in percentage mode. Never
     * returns less than 1 to avoid division by zero on an all-zero data set.
     */
    public function resolveAutoMax(): float
    {
        /** @var array<int, ChartItem> $items */
        $items = $this->getItems();

        return $this->autoMaxOf($items);
    }

    /**
     * @param  array<int, ChartItem>  $items
     */
    private function autoMaxOf(array $items): float
    {
        $values = array_map(static fn (ChartItem $item): float => $item->getValue(), $items);

        return max(1.0, ...($values === [] ? [1.0] : $values));
    }

    /**
     * Default color key required by the {@see HasColor} concern. The bar chart
     * has no single color of its own — each {@see ChartItem} carries its own —
     * so this is just the neutral fallback the trait's instance resolvers use.
     */
    public function getColor(): string
    {
        return 'primary';
    }

    /**
     * Safe gradient fill classes for an item, delegating to the canonical
     * {@see HasColor} resolver (allow-list only, no class injection).
     */
    public function fillClassesFor(ChartItem $item): string
    {
        return self::getGradientFillClasses($item->getColor());
    }

    /**
     * Safe accent text classes for an item (labels, values), kept literal so the
     * accent hue matches the item's bar fill (e.g. green fill → green text).
     */
    public function textClassesFor(ChartItem $item): string
    {
        return self::getFillTextClasses($item->getColor());
    }

    protected function viewName(): string
    {
        return 'wire-core::widgets.bar-chart';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var array<int, ChartItem> $items */
        $items = $this->getItems();

        return [
            'type' => $this->type,
            'variant' => $this->variant,
            'items' => $items,
            // Resolved once from the same series the view draws, so scaling
            // the bars does not run an items closure per bar.
            'ceiling' => $this->maxValue ?? $this->autoMaxOf($items),
            'showGrid' => $this->showGrid,
            'showMenu' => $this->showMenu,
            'height' => $this->height,
            'rounded' => $this->rounded,
        ];
    }
}
