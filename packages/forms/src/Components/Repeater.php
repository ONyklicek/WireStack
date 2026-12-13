<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use Closure;
use Illuminate\Contracts\View\View;
use NyonCode\WireCore\Core\Support\Deprecation;
use NyonCode\WireCore\Foundation\Components\Component;
use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireCore\Foundation\Concerns\CanBeDehydrated;
use NyonCode\WireCore\Foundation\Concerns\HasDefault;
use NyonCode\WireCore\Foundation\Concerns\HasEmptyStateHeading;
use NyonCode\WireCore\Foundation\Concerns\HasItemExpansion;
use NyonCode\WireCore\Foundation\Contracts\CanBeDehydrated as CanBeDehydratedContract;
use NyonCode\WireCore\Foundation\Support\EvaluatesClosures;
use NyonCode\WireForms\Concerns\CanCloneItems;
use NyonCode\WireForms\Concerns\ClonesItemSchema;
use NyonCode\WireForms\Concerns\HasFormValidation;
use NyonCode\WireForms\Concerns\HasItemLimits;
use NyonCode\WireForms\Concerns\HasStableItemKeys;
use NyonCode\WireForms\Contracts\HasValidation;
use NyonCode\WireForms\Forms\Runtime\RelationshipSaveHandler;
use NyonCode\WireForms\Validation\NestedValidationRules;
use NyonCode\WireForms\Validation\RepeaterRowRules;

/**
 * Repeater field for HasMany / array data with inline add/remove/reorder.
 *
 * Usage:
 *   Repeater::make('contacts')
 *       ->relationship('contacts')
 *       ->schema([TextInput::make('name'), TextInput::make('email')])
 *       ->addable()
 *       ->deletable()
 *       ->reorderable()
 *       ->minItems(1)
 *       ->maxItems(10)
 */
class Repeater extends LayoutComponent implements CanBeDehydratedContract, HasValidation
{
    use CanBeDehydrated {
        dehydrated as private declareDehydrated;
        isDehydrated as isDehydratedByDeclaration;
    }
    use CanCloneItems;
    use ClonesItemSchema;
    use EvaluatesClosures;
    use HasDefault;
    use HasEmptyStateHeading;
    use HasFormValidation;

    // Not CanBeCollapsed: this brings it in, plus the positional policies a list
    // needs (expandFirst/expandLast). Using both would bind the wrong collapsed().
    use HasItemExpansion;
    use HasItemLimits;
    use HasStableItemKeys;

    protected ?string $relationship = null;

    protected bool $addable = true;

    protected bool $deletable = true;

    protected bool $reorderable = false;

    protected bool $table = false;

    protected ?string $orderColumn = null;

    protected string $itemKeyName = 'id';

    // $emptyStateHeading comes from Foundation\Concerns\HasEmptyStateHeading.

    protected ?string $addButtonLabel = null;

    /** @var string|Closure|null static label, or fn(array, int): ?string */
    protected string|Closure|null $itemLabel = null;

    protected bool|Closure $isDisabled = false;

    /** Whether the owner called {@see dehydrated()} rather than leaving the default. */
    protected bool $dehydratedExplicitly = false;

    /** @var Closure|null fn(array): array — mutate item data before saving */
    protected ?Closure $mutateRelationshipDataBeforeSaveUsing = null;

    public function __construct(?string $name = null)
    {
        parent::__construct($name);
    }

    // ─── Configuration ─────────────────────────────────────────────

    /** Bind the repeater to a hasMany or belongsToMany relationship (rows saved through the model). */
    public function relationship(?string $name): static
    {
        $this->relationship = $name;

        return $this;
    }

    /**
     * A relationship repeater's key names a relation, not a column: its rows are
     * written by {@see RelationshipSaveHandler} after the parent record, and
     * writing the key itself would fatal on a column that does not exist. Stated
     * here rather than enumerated by the save handler, and still overridable —
     * an owner may switch a column-backed repeater off as well.
     */
    public function isDehydrated(): bool
    {
        return $this->relationship === null && $this->isDehydratedByDeclaration();
    }

    /**
     * Whether the rows are written on save. Said explicitly, it also lets a
     * disabled repeater's rows be taken from the browser.
     */
    public function dehydrated(bool|Closure $condition = true): static
    {
        $this->dehydratedExplicitly = true;

        return $this->declareDehydrated($condition);
    }

    /** Whether {@see dehydrated()} was called on this repeater. */
    public function isDehydratedExplicitly(): bool
    {
        return $this->dehydratedExplicitly;
    }

    /** Whether the user can add rows. */
    public function addable(bool $condition = true): static
    {
        $this->addable = $condition;

        return $this;
    }

    /** Whether the user can remove rows. */
    public function deletable(bool $condition = true): static
    {
        $this->deletable = $condition;

        return $this;
    }

    /** Whether rows can be drag-reordered. */
    public function reorderable(bool $condition = true): static
    {
        $this->reorderable = $condition;

        return $this;
    }

    /**
     * Persist the rows' order into this column on the related model.
     *
     * Reordering is otherwise only true of the array in the browser: a HasMany
     * comes back in whatever order the database returns, so a drag survived until
     * the next load and no further. With a column named, each row is written with
     * its zero-based position before it is saved (a pivot column, for a
     * BelongsToMany).
     *
     * Writing the order is this package's half. Reading it back is the caller's:
     * the form is filled from data you pass it, so order the relation yourself —
     * `$record->contacts()->orderBy('sort_order')->get()`, or an `orderBy` on the
     * relation method — or the rows return in the database's order and the column
     * looks broken while being written correctly.
     */
    public function orderColumn(?string $column = 'sort_order'): static
    {
        $this->orderColumn = $column;

        return $this;
    }

    /**
     * The per-row key that identifies an existing child record.
     *
     * Only {@see cloneable()} reads it, to strip the key from a copy. It defaults
     * to `id` rather than being derived from the relation because a component
     * never sees the model — the record reaches the save handler, not the schema
     * — and every other consumer of the key already resolves it there.
     */
    public function itemKeyName(string $name): static
    {
        $this->itemKeyName = $name;

        return $this;
    }

    /**
     * What to show in place of the rows when there are none.
     *
     * @deprecated since 2.11, use emptyStateHeading() instead; removed in 3.0.
     */
    public function emptyLabel(?string $label): static
    {
        Deprecation::method('Repeater::emptyLabel', 'Repeater::emptyStateHeading', '3.0');

        return $this->emptyStateHeading($label);
    }

    /** Set the add-row button label. */
    public function addButtonLabel(?string $label): static
    {
        $this->addButtonLabel = $label;

        return $this;
    }

    /**
     * Give each repeater item a name shown next to its number in the header.
     *
     * Pass a static string, or a closure that receives the item's state and its
     * (zero-based) index and returns a label — e.g. derive it from a field:
     *
     *   Repeater::make('contacts')
     *       ->schema([TextInput::make('name')])
     *       ->itemLabel(fn (array $state) => $state['name'] ?? null);
     *
     * @param  string|Closure|null  $label  string | fn(array $state, int $index): ?string
     */
    public function itemLabel(string|Closure|null $label): static
    {
        $this->itemLabel = $label;

        return $this;
    }

    /** Disable the repeater (a bool or a live-state Closure). */
    public function disabled(bool|Closure $condition = true): static
    {
        $this->isDisabled = $condition;

        return $this;
    }

    /** Transform each rows data before it is saved to the relationship. */
    public function mutateRelationshipDataBeforeSaveUsing(?Closure $callback): static
    {
        $this->mutateRelationshipDataBeforeSaveUsing = $callback;

        return $this;
    }

    // ─── Getters ───────────────────────────────────────────────────

    public function getRelationship(): ?string
    {
        return $this->relationship;
    }

    public function isAddable(): bool
    {
        return $this->addable && ! $this->isDisabled();
    }

    public function isDeletable(): bool
    {
        return $this->deletable && ! $this->isDisabled();
    }

    public function isReorderable(): bool
    {
        return $this->reorderable && ! $this->isDisabled();
    }

    public function getOrderColumn(): ?string
    {
        return $this->orderColumn;
    }

    public function getItemKeyName(): string
    {
        return $this->itemKeyName;
    }

    /**
     * Where an item keeps its fields' state: the item itself, for a repeater
     * row. A Builder keeps it under the item's `data`.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function getItemState(array $item): array
    {
        return $item;
    }

    /**
     * The item with its fields' state replaced — the inverse of
     * {@see getItemState()}.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function withItemState(array $item, array $state): array
    {
        return $state;
    }

    /**
     * The schema that edits this item, unbound — the one schema of a repeater;
     * a Builder's depends on the item's block.
     *
     * @param  array<string, mixed>  $item
     * @return array<int, Component|LayoutComponent>
     */
    public function getItemTemplate(array $item): array
    {
        return $this->schema;
    }

    /**
     * @deprecated since 2.11, use getEmptyStateHeading() instead; removed in 3.0.
     */
    public function getEmptyLabel(): string
    {
        Deprecation::method('Repeater::getEmptyLabel', 'Repeater::getEmptyStateHeading', '3.0');

        return (string) $this->getEmptyStateHeading();
    }

    protected function getDefaultEmptyStateHeading(): ?string
    {
        return __('No items yet');
    }

    /**
     * Lay the items out as table rows: one column per schema field, headed once,
     * instead of a stacked card per item.
     *
     * Suited to short, uniform rows (an invoice line, a key/value pair) where a
     * card per item wastes vertical space. Per-item collapsing does not apply to
     * a row, so {@see collapsible()} is ignored in this layout.
     */
    public function table(bool $condition = true): static
    {
        $this->table = $condition;

        return $this;
    }

    public function isTable(): bool
    {
        return $this->table;
    }

    /**
     * Column headings for the table layout, taken from the schema's own labels.
     *
     * Reads the template schema (not a per-item clone): the heading is the same
     * for every row, so it must not depend on one item's state.
     *
     * @return array<int, string>
     */
    public function getTableHeadings(): array
    {
        $headings = [];

        foreach ($this->schema as $component) {
            $headings[] = (string) $component->getLabel();
        }

        return $headings;
    }

    public function getAddButtonLabel(): string
    {
        return $this->addButtonLabel ?? __('Add item');
    }

    /**
     * Resolve the per-item label (see {@see itemLabel()}). Returns null when no
     * label is configured or the closure yields an empty value.
     *
     * @param  array<string, mixed>  $itemState
     */
    public function getItemLabel(array $itemState, int $index): ?string
    {
        $label = $this->itemLabel instanceof Closure
            ? ($this->itemLabel)($itemState, $index)
            : $this->itemLabel;

        return ($label === null || $label === '') ? null : (string) $label;
    }

    /**
     * Whether a name was configured at all — which is not the same as one
     * resolving. The table layout heads a whole column with it, so it has to know
     * before it reaches the first row whether that column exists; a closure that
     * happens to return null for row 1 must not remove the heading.
     */
    public function hasItemLabel(): bool
    {
        return $this->itemLabel !== null;
    }

    public function isDisabled(): bool
    {
        return $this->evaluate($this->isDisabled) === true;
    }

    public function getMutateRelationshipDataBeforeSaveUsing(): ?Closure
    {
        return $this->mutateRelationshipDataBeforeSaveUsing;
    }

    // ─── State path ────────────────────────────────────────────────

    public function getStatePath(): string
    {
        $prefix = $this->getResolvedStatePath();

        if ($prefix !== null && $prefix !== '') {
            return "{$prefix}.{$this->getName()}";
        }

        return $this->getName();
    }

    public function getWireModelAttribute(): string
    {
        return $this->getStatePath();
    }

    /**
     * Get the item state path for a specific index.
     */
    public function getItemStatePath(int $index): string
    {
        return "{$this->getStatePath()}.{$index}";
    }

    // ─── Schema for items ──────────────────────────────────────────

    /**
     * Get a cloned schema with state paths set for a specific item index.
     *
     * @return array<int, Component|LayoutComponent>
     */
    public function getItemSchema(int $index): array
    {
        return $this->cloneSchemaForItem($this->schema, $this->getItemStatePath($index));
    }

    /**
     * The schema of the row stored under `$key` — an index, or whatever key the
     * submitted rows carry — bound to that row's state path.
     *
     * @return array<int, Component|LayoutComponent>
     */
    public function getRowSchema(int|string $key): array
    {
        return $this->cloneSchemaForItem($this->schema, "{$this->getStatePath()}.{$key}");
    }

    /**
     * The schema that edits the row stored under `$key`, given what that row
     * holds — the one question a caller walking into a row should ask.
     *
     * A repeater's rows share one schema, so the row is not looked at here; a
     * {@see Builder} answers from the block the row's type names, and nothing
     * for a type no block declares. Asking {@see getItemSchema()} instead leaves
     * a Builder without its block: every field inside it unreachable.
     *
     * @return array<int, Component|LayoutComponent>
     */
    public function getItemSchemaFor(int|string $key, mixed $item): array
    {
        return $this->getRowSchema($key);
    }

    /**
     * The repeater binds a whole subtree: report its own path plus a wildcard
     * covering every per-item child, so error-bag keys like
     * `data.contacts.0.email` map back to this layout.
     *
     * @return array<int, string>
     */
    public function getDescendantFieldStatePaths(): array
    {
        $path = $this->getStatePath();

        return [$path, "{$path}.*"];
    }

    // ─── Validation ────────────────────────────────────────────────

    /**
     * @return array<int, mixed>
     */
    public function getRules(): array
    {
        return $this->itemCountRules();
    }

    public function getValidationAttribute(): ?string
    {
        return $this->getLabel() ?? $this->getName();
    }

    /**
     * Validation rules for the repeater container itself (array + min/max + required),
     * keyed at the repeater's own state path. Used by the form validation resolver.
     *
     * @return array<int, mixed>
     */
    public function getContainerValidationRules(): array
    {
        $rules = $this->getRules();

        if ($this->isRequired()) {
            if (! in_array('array', $rules, true)) {
                array_unshift($rules, 'array');
            }
            if (! in_array('required', $rules, true)) {
                array_unshift($rules, 'required');
            }
        }

        return $rules;
    }

    /**
     * Per-item child validation rules keyed by child field name, e.g.
     * ['label' => ['required'], 'email' => ['email']]. A repeater or builder
     * nested in the row brings its own items' rules, keyed under its name
     * ({@see NestedValidationRules::forSchema()}).
     *
     * @return array<string, mixed>
     */
    public function getItemValidationRules(): array
    {
        return NestedValidationRules::forSchema($this->schema);
    }

    /**
     * Child rules for every row the repeater holds, keyed by absolute path and
     * built in each row's own context ({@see RepeaterRowRules}) — what the form
     * validates. `$shown` false: the repeater is hidden, its rows' values are
     * kept but nothing is required of them.
     *
     * @return array<string, array<int, mixed>>
     */
    public function getRowValidationRules(bool $shown = true): array
    {
        return app(RepeaterRowRules::class)->for($this, $shown);
    }

    /**
     * The template's child rules at the wildcard path (`items.*.child`) — for a
     * repeater whose rows cannot be read one by one.
     *
     * @return array<string, array<int, mixed>>
     */
    public function getTemplateValidationRules(bool $shown = true): array
    {
        $rules = [];
        $path = $this->getStatePath();

        foreach ($this->getItemValidationRules() as $childName => $childRules) {
            $rules["{$path}.*.{$childName}"] = $shown ? $childRules : ['nullable'];
        }

        return $rules;
    }

    /**
     * Every rule below the repeater, keyed relative to its own path: each row
     * the same, at `*.{child}`. {@see NestedValidationRules::forContainer()}
     * mounts the result, at the top level and inside another container alike.
     *
     * @return array<string, mixed>
     */
    public function getNestedValidationRules(): array
    {
        $rules = [];

        foreach ($this->getItemValidationRules() as $childName => $childRules) {
            $rules["*.{$childName}"] = $childRules;
        }

        return $rules;
    }

    // ─── Rendering ─────────────────────────────────────────────────

    protected function viewName(): string
    {
        return $this->table
            ? 'wire-forms::components.repeater-table'
            : 'wire-forms::components.repeater';
    }

    public function render(): View
    {
        return view($this->viewName(), ['field' => $this]);
    }
}
