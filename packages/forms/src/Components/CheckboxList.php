<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use Closure;
use NyonCode\WireCore\Core\Support\Deprecation;
use NyonCode\WireCore\Foundation\Concerns\HasSize;
use NyonCode\WireForms\Concerns\CanBeSearchable;
use NyonCode\WireForms\Concerns\HasChoiceVariants;
use NyonCode\WireForms\Concerns\HasOptionDescriptions;
use NyonCode\WireForms\Concerns\HasOptions;
use NyonCode\WireForms\Contracts\ProvidesImplicitValidationRules;
use NyonCode\WireForms\Contracts\ProvidesItemValidationRules;
use NyonCode\WireForms\Support\FieldBounds;
use NyonCode\WireForms\Support\OptionGroups;

/**
 * Multiple checkbox list with search, bulk toggle, grouped options, and column layout.
 *
 * Groups come from {@see options()}: an entry whose value is a map renders as a
 * heading over its options, exactly as Select draws it.
 *
 * {@see segmented()} and {@see buttons()} render the same chrome as the matching
 * Radio variants — the multiple-choice half of that shared vocabulary — where the
 * list is short enough to read as a row of toggle buttons. Those variants show the
 * options alone: search, bulk toggle, grouping and columns are list chrome and do
 * not apply.
 */
class CheckboxList extends Field implements ProvidesImplicitValidationRules, ProvidesItemValidationRules
{
    use CanBeSearchable;

    // segmented()/buttons()/inline()/icons()/color()/colors() are the choice
    // vocabulary shared with Radio.
    use HasChoiceVariants;
    use HasOptionDescriptions;
    use HasOptions {
        getOptionTree as private getDeclaredOptionTree;
        hasKnownOptions as private hasKnownFlatOptions;
    }
    use HasSize;

    /** @var int|array<string|int, int|string> */
    protected int|array $columns = 1;

    protected bool $bulkToggleable = false;

    protected bool $showSelected = false;

    protected ?string $selectAllLabel = null;

    protected ?string $deselectAllLabel = null;

    protected bool $grouped = false;

    /** @var array<string, array<string, string>>|Closure */
    protected array|Closure $groups = [];

    /**
     * Number of option columns. Pass an int for a mobile-first reflow, or a
     * Filament-style per-breakpoint map, e.g. ['default' => 1, 'md' => 2, 'lg' => 3].
     *
     * @param  int|array<string|int, int|string>  $columns
     */
    public function columns(int|array $columns): static
    {
        if (is_int($columns)) {
            FieldBounds::assertPositive(static::class, 'columns', $columns);
        }

        $this->columns = $columns;

        return $this;
    }

    /** Add "select all / deselect all" toggles above the list. */
    public function bulkToggleable(bool $condition = true): static
    {
        $this->bulkToggleable = $condition;

        return $this;
    }

    /** Set the label for the "select all" toggle. */
    public function selectAllLabel(?string $label): static
    {
        $this->selectAllLabel = $label;

        return $this;
    }

    /** Set the label for the "deselect all" toggle. */
    public function deselectAllLabel(?string $label): static
    {
        $this->deselectAllLabel = $label;

        return $this;
    }

    /**
     * Render the options of {@see groups()} under headings.
     *
     * @deprecated since 2.11, pass the groups to options() instead; removed in 3.0.
     */
    public function grouped(bool $condition = true): static
    {
        Deprecation::method('CheckboxList::grouped', 'CheckboxList::options', '3.0');

        $this->grouped = $condition;

        return $this;
    }

    /**
     * Set the grouped options as a heading => [value => label] map (implies {@see grouped()}).
     *
     * An empty map leaves the flat {@see options()} in place.
     *
     * @deprecated since 2.11, pass the groups to options() instead; removed in 3.0.
     *
     * @param  array<string, array<string, string>>|Closure  $groups
     */
    public function groups(array|Closure $groups): static
    {
        Deprecation::method('CheckboxList::groups', 'CheckboxList::options', '3.0');

        $this->groups = $groups;
        $this->grouped = true;

        return $this;
    }

    /**
     * Show what is chosen as chips above the list, each one removable.
     *
     * The half a checklist gives up to a multi-select. A long list only shows
     * the options near the scroll position, and a searched one shows the
     * matches — so in both cases the answer to "what have I actually picked" is
     * somewhere off screen. The chips put it back at the top, and clicking one
     * takes it off, which is the fastest way to undo a wrong tick without
     * hunting for it in two hundred rows.
     *
     * Off by default: on a list of five options it is a second copy of the same
     * five words.
     */
    public function showSelected(bool $condition = true): static
    {
        $this->showSelected = $condition;

        return $this;
    }

    public function isShowingSelected(): bool
    {
        return $this->showSelected;
    }

    /**
     * @return int|array<string|int, int|string>
     */
    public function getColumns(): int|array
    {
        return $this->columns;
    }

    public function isBulkToggleable(): bool
    {
        return $this->bulkToggleable;
    }

    public function getSelectAllLabel(): string
    {
        return $this->selectAllLabel ?? trans('wire-forms::fields.select_all');
    }

    public function getDeselectAllLabel(): string
    {
        return $this->deselectAllLabel ?? trans('wire-forms::fields.deselect_all');
    }

    /**
     * Whether the options render under headings — the ones {@see options()}
     * groups, or the deprecated {@see groups()}.
     */
    public function isGrouped(): bool
    {
        foreach ($this->getOptionSections() as $section) {
            if ($section['label'] !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @deprecated since 2.11, use getOptionSections() instead; removed in 3.0.
     *
     * @return array<string, array<string, string>>
     */
    public function getGroups(): array
    {
        Deprecation::method('CheckboxList::getGroups', 'CheckboxList::getOptionSections', '3.0');

        return $this->legacyGroups();
    }

    /**
     * The deprecated {@see groups()} map stands in for the options while it has
     * something in it — what it always did: an empty map renders the flat list.
     *
     * @return array<string|int, string|array<string|int, string>>
     */
    protected function getOptionTree(): array
    {
        $groups = $this->legacyGroups();

        return $groups !== [] ? $groups : $this->getDeclaredOptionTree();
    }

    /**
     * A grouped list offers its groups' values as well as its flat options —
     * and its set is known only when the groups are a literal map too.
     */
    protected function hasKnownOptions(): bool
    {
        return (! $this->grouped || is_array($this->groups)) && $this->hasKnownFlatOptions();
    }

    /**
     * What the field offers: the rendered options, plus — while the deprecated
     * {@see groups()} replaces them on screen — the flat ones it always took too.
     *
     * @return array<int, string|int>
     */
    protected function allowedOptionKeys(): array
    {
        $keys = array_keys($this->getOptions());

        if ($this->legacyGroups() !== []) {
            $keys = [...$keys, ...array_keys(OptionGroups::flatten($this->getDeclaredOptionTree()))];
        }

        return $keys;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function legacyGroups(): array
    {
        if (! $this->grouped) {
            return [];
        }

        $groups = $this->evaluate($this->groups);

        return is_array($groups) ? $groups : [];
    }

    public function getStateType(): string
    {
        // A checkbox list always holds an array of selected option keys.
        return 'array';
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.checkbox-list';
    }
}
