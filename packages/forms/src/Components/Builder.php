<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use Illuminate\Validation\Rule;
use NyonCode\WireCore\Foundation\Components\Component;
use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Validation\NestedValidationRules;
use NyonCode\WireForms\Validation\RepeaterRowRules;

/**
 * Block builder for heterogeneous content: a list of items where each item picks
 * its own {@see Block} type and is edited with that block's schema.
 *
 * Where a Repeater repeats one schema, a Builder chooses among several — the
 * shape behind a page builder or a rich content field. Each stored item is
 * `['type' => <block name>, 'data' => [...]]`, and the item's fields bind under
 * `<statePath>.<index>.data`, so a block's schema needs no knowledge of its
 * position.
 *
 * It *is* a Repeater — same add/remove/reorder endpoints, same per-item cloning,
 * and the same treatment by the form runtime (reactivity, flattening, save) —
 * specialised on where an item's schema comes from. Only `relationship()` does
 * not apply: mixed block types have no single related model, so a builder is
 * stored as an array (a JSON column).
 *
 * Usage:
 *   Builder::make('content')
 *       ->blocks([
 *           Block::make('heading')->icon('h1')->schema([TextInput::make('text')]),
 *           Block::make('paragraph')->schema([Textarea::make('body')]),
 *       ])
 *       ->reorderable()
 */
class Builder extends Repeater
{
    /** @var array<int, Block> */
    protected array $blocks = [];

    /**
     * Declare the block types this builder can place.
     *
     * @param  array<int, Block>  $blocks
     */
    public function blocks(array $blocks): static
    {
        $this->blocks = $blocks;

        return $this;
    }

    /**
     * @return array<int, Block>
     */
    public function getBlocks(): array
    {
        return $this->blocks;
    }

    /**
     * The blocks the add picker offers: every declared one but those marked
     * `addable(false)`.
     *
     * @return array<int, Block>
     */
    public function getAddableBlocks(): array
    {
        return array_values(array_filter($this->blocks, static fn (Block $block): bool => $block->isAddable()));
    }

    public function getBlock(string $name): ?Block
    {
        foreach ($this->blocks as $block) {
            if ($block->getName() === $name) {
                return $block;
            }
        }

        return null;
    }

    public function getAddButtonLabel(): string
    {
        return $this->addButtonLabel ?? __('Add block');
    }

    /**
     * The stored type of the item at this index, or null when it has none.
     *
     * @param  array<string, mixed>|mixed  $item
     */
    public function getItemType(mixed $item): ?string
    {
        $type = is_array($item) ? ($item['type'] ?? null) : null;

        return is_string($type) && $type !== '' ? $type : null;
    }

    /**
     * A block keeps its fields under the item's `data`, beside its `type`.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function getItemState(array $item): array
    {
        return is_array($item['data'] ?? null) ? $item['data'] : [];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function withItemState(array $item, array $state): array
    {
        $item['data'] = $state;

        return $item;
    }

    /**
     * The schema of the block the item's type names, unbound; empty for a type
     * no block declares.
     *
     * @param  array<string, mixed>  $item
     * @return array<int, Component|LayoutComponent>
     */
    public function getItemTemplate(array $item): array
    {
        $type = $this->getItemType($item);

        return ($type !== null ? $this->getBlock($type)?->getSchema() : null) ?? [];
    }

    /**
     * State path of one item's block data.
     *
     * The fields live under `.data` so the item's `type` discriminator cannot
     * collide with a field named `type` inside a block.
     */
    public function getItemStatePath(int $index): string
    {
        return "{$this->getStatePath()}.{$index}.data";
    }

    /**
     * The block schema for one item, bound to that item's state path.
     *
     * An item whose stored type names no declared block yields an empty schema
     * rather than throwing: stored content outlives the code that declared it,
     * and a renamed or removed block must not make the whole form unrenderable.
     *
     * @return array<int, Component|LayoutComponent>
     */
    public function getItemSchema(int $index, ?string $blockName = null): array
    {
        return $this->getBlockRowSchema($index, $blockName);
    }

    /**
     * The block schema of the row stored under `$key` — an index, or whatever
     * key the submitted rows carry — bound to that row's `data`, the way
     * {@see Repeater::getRowSchema()} binds one schema to a row. Empty for a
     * type no block declares.
     *
     * @return array<int, Component|LayoutComponent>
     */
    public function getBlockRowSchema(int|string $key, ?string $blockName): array
    {
        $block = $blockName !== null ? $this->getBlock($blockName) : null;

        if ($block === null) {
            return [];
        }

        return $this->cloneSchemaForItem($block->getSchema(), "{$this->getStatePath()}.{$key}.data");
    }

    /**
     * The block the row's stored type names, bound to the row's `data`; empty
     * for a missing or undeclared type, so a forged type reaches no field.
     *
     * @return array<int, Component|LayoutComponent>
     */
    public function getItemSchemaFor(int|string $key, mixed $item): array
    {
        return $this->getBlockRowSchema($key, $this->getItemType($item));
    }

    /**
     * Not per-row rules built from one schema: a row's fields depend on its
     * block. The rows still pass the key check {@see RepeaterRowRules::template()}
     * makes, then get {@see getTemplateValidationRules()}.
     *
     * @return array<string, mixed>
     */
    public function getRowValidationRules(bool $shown = true): array
    {
        return app(RepeaterRowRules::class)->template($this, $shown);
    }

    /**
     * One rule per item at `<path>.*`, resolved against the item it checks
     * ({@see getNestedValidationRules()}), so each item is held to the block its
     * type names. `$shown` false: the same keys, each only `nullable`.
     *
     * @return array<string, mixed>
     */
    public function getTemplateValidationRules(bool $shown = true): array
    {
        $path = $this->getStatePath();

        if (! $shown) {
            return ["{$path}.*" => Rule::forEach(fn (mixed $item): array => array_map(
                fn (): array => ['nullable'],
                $this->getItemValidationRulesFor($item),
            ))];
        }

        $rules = [];

        foreach ($this->getNestedValidationRules() as $suffix => $nestedRules) {
            $rules["{$path}.{$suffix}"] = $nestedRules;
        }

        return $rules;
    }

    /**
     * The rules every item shares, whatever its block: a `type` that names a
     * declared block. What an item's `data` must hold depends on that type —
     * {@see getItemValidationRulesFor()}.
     *
     * @return array<string, mixed>
     */
    public function getItemValidationRules(): array
    {
        // The discriminator needs a rule of its own: validate() returns only the
        // keys that have one, and an item that reaches the save without its
        // type names no block — so nothing could dehydrate its data, and the
        // save keeps none of it.
        return ['type' => ['required', 'string', Rule::in(array_map(fn (Block $block): string => $block->getName(), $this->blocks))]];
    }

    /**
     * The rules of one item: its `type`, and the rules of the block that type
     * names, keyed under the item's `data` envelope (`data.<field>`). A
     * repeater or builder inside the block brings its own items' rules,
     * however deep.
     *
     * Only that block's rules: two blocks may declare a field of the same name
     * with different rules — a required `text` on one and an optional one on
     * another, a `style` select with different options — and an item is held to
     * its own block's. An item whose type names no declared block — unknown,
     * missing, or not an item at all — gets no data rules: its type fails, and
     * nothing of its data is validated, so nothing of it reaches the save.
     *
     * A repeater or builder in the block whose rows arrive under a key no
     * repeater makes is refused the way a top-level one is
     * ({@see RepeaterRowRules::refusedContainer()}): its path gets the refusal
     * and the item's data gets no other rule.
     *
     * @return array<string, mixed>
     */
    public function getItemValidationRulesFor(mixed $item): array
    {
        $rules = $this->getItemValidationRules();
        $type = $this->getItemType($item);
        $block = $type !== null ? $this->getBlock($type) : null;

        if ($block === null) {
            return $rules;
        }

        $refused = RepeaterRowRules::refusedContainer($block->getSchema(), is_array($item) ? ($item['data'] ?? null) : null);

        if ($refused !== null) {
            return [...$rules, "data.{$refused}" => RepeaterRowRules::refusal()];
        }

        foreach (NestedValidationRules::forSchema($block->getSchema()) as $field => $fieldRules) {
            $rules["data.{$field}"] = $fieldRules;
        }

        return $rules;
    }

    /**
     * Every rule below the builder, keyed relative to its own path: one rule
     * per item that the validator resolves against the item it checks, so each
     * item is validated by the block its type names. Error keys stay the
     * item's own path (`<path>.<index>.data.<field>`), where the field's
     * `wire:model` reads them.
     *
     * @return array<string, mixed>
     */
    public function getNestedValidationRules(): array
    {
        return ['*' => Rule::forEach(fn (mixed $item): array => $this->getItemValidationRulesFor($item))];
    }

    /**
     * The table layout does not apply: it lays one schema out as columns, and a
     * builder's items each carry a different block's schema, so there is no
     * shared set of columns to head. Inherited from Repeater, this would have
     * accepted the flag and rendered the builder view regardless.
     */
    public function table(bool $condition = true): static
    {
        throw FormConfigurationException::builderHasNoTableLayout($this->getName());
    }

    protected function viewName(): string
    {
        return 'wire-forms::components.builder';
    }
}
