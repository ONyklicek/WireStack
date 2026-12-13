<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Livewire\Component;
use NyonCode\WireCore\Core\State\StateContainer;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;
use NyonCode\WireForms\Support\RepeaterItemCloner;

/**
 * Livewire action endpoints backing the Repeater field's add / clone / remove /
 * move / reorder buttons (see resources/views/components/repeater.blade.php).
 *
 * Repeaters are rendered by any host that embeds a form — both standalone form
 * components ({@see WithForms}) and table action
 * modals. The mutation logic is identical, so it lives here as the single
 * canonical owner instead of being duplicated per host.
 *
 * Reads use data_get, which traverses both plain array properties and the
 * ArrayAccess StateContainer used by table action modals. Writes go through
 * writeRepeaterItems(), which delegates through any StateContainer encountered
 * on the path — data_set() alone cannot modify an overloaded ArrayAccess
 * element by reference.
 *
 * @phpstan-require-extends Component
 */
trait InteractsWithRepeaters
{
    public function addRepeaterItem(string $statePath): void
    {
        $repeater = $this->resolveRepeaterForEndpoint($statePath);

        if ($repeater === null || ! $this->canAddRepeaterItem($repeater, $statePath)) {
            return;
        }

        $items = data_get($this, $statePath, []);
        if (! is_array($items)) {
            $items = [];
        }

        $items[] = $this->newRepeaterItem($statePath);

        $this->writeRepeaterItems($repeater, $statePath, $items);
    }

    /**
     * What a new row starts with: its fields' declared `->default()`s, from
     * whichever of the host's forms holds the repeater.
     *
     * Without it a row's defaults were promised and never given — a required
     * `Select` with a default arrived empty and the save failed on it, so a
     * host had to override this endpoint to put them in by hand.
     *
     * @return array<string, mixed>
     */
    private function newRepeaterItem(string $statePath, ?string $block = null): array
    {
        $states = array_filter(array_map(
            static fn (Form $form): ?array => $form->newRepeaterItemState($statePath, $block),
            $this->fieldActionForms(),
        ));

        return reset($states) ?: [];
    }

    /**
     * Append one Builder block: the same array append, carrying the chosen block
     * type so the item knows which schema edits it, and starting from that
     * block's declared defaults.
     */
    public function addBuilderItem(string $statePath, string $block): void
    {
        $builder = $this->resolveRepeaterForEndpoint($statePath);

        if (! $builder instanceof Builder || ! $builder->getBlock($block)?->isAddable() || ! $this->canAddRepeaterItem($builder, $statePath)) {
            return;
        }

        $items = data_get($this, $statePath, []);
        if (! is_array($items)) {
            $items = [];
        }

        $items[] = ['type' => $block, 'data' => $this->newRepeaterItem($statePath, $block)];

        $this->writeRepeaterItems($builder, $statePath, $items);
    }

    /**
     * Duplicate one row and put the copy directly below its original.
     *
     * The repeater's {@see Repeater::itemKeyName()} is stripped from the copy,
     * because a relationship repeater's rows carry the child's primary key and
     * the save handler matches on it: two rows holding the same key would both
     * `fill()` the same record, the second overwriting the first, and one of the
     * two would be gone on reload. The name is the component's; `$keyName` is
     * accepted for compatibility and not used — taken from the request, it
     * would let the copy keep the key.
     *
     * What else a copy must not share — `cloneResets()`, `cloneUsing()`, a new
     * stable key, the same for the rows nested in it — is
     * {@see RepeaterItemCloner}'s.
     *
     * A non-array row is copied as-is: there is nothing to strip, and refusing it
     * would make the button silently do nothing on data the repeater does render.
     */
    public function cloneRepeaterItem(string $statePath, int $index, string $keyName = 'id'): void
    {
        $repeater = $this->resolveRepeaterForEndpoint($statePath);

        if ($repeater === null || ! $repeater->isCloneable() || ! $this->canAddRepeaterItem($repeater, $statePath)) {
            return;
        }

        $items = data_get($this, $statePath, []);
        if (! is_array($items) || ! array_key_exists($index, $items)) {
            return;
        }

        $form = $this->endpointForm($statePath);
        $copy = app(RepeaterItemCloner::class)->clone(
            $repeater,
            $items[$index],
            $index,
            fn (array $components): array => $form?->defaultStateFor($components) ?? [],
        );

        array_splice($items, $index + 1, 0, [$copy]);

        $this->writeRepeaterItems($repeater, $statePath, $items);
    }

    /**
     * Move one row to another position — the keyboard's half of reordering.
     *
     * The up/down buttons a reorderable repeater renders call this, and they
     * exist because a drag handle is not operable without a pointer. Out-of-range
     * targets are clamped rather than rejected: the buttons are hidden at the
     * ends, but a re-render racing a click can still send `-1`, and a silently
     * clamped move is a no-op where a thrown error is a broken form.
     */
    public function moveRepeaterItem(string $statePath, int $from, int $to): void
    {
        $repeater = $this->resolveRepeaterForEndpoint($statePath);

        if ($repeater === null || ! $repeater->isReorderable()) {
            return;
        }

        $items = data_get($this, $statePath, []);
        if (! is_array($items) || ! array_key_exists($from, $items)) {
            return;
        }

        $items = array_values($items);
        $to = max(0, min($to, count($items) - 1));

        if ($to === $from) {
            return;
        }

        $moved = array_splice($items, $from, 1);
        array_splice($items, $to, 0, $moved);

        $this->writeRepeaterItems($repeater, $statePath, $items);
    }

    public function removeRepeaterItem(string $statePath, int $index): void
    {
        $repeater = $this->resolveRepeaterForEndpoint($statePath);

        if ($repeater === null || ! $repeater->isDeletable()) {
            return;
        }

        $items = data_get($this, $statePath, []);
        if (! is_array($items)) {
            return;
        }

        unset($items[$index]);

        $this->writeRepeaterItems($repeater, $statePath, array_values($items));
    }

    /**
     * @param  array<int, int>  $order
     */
    public function reorderRepeaterItems(string $statePath, array $order): void
    {
        $repeater = $this->resolveRepeaterForEndpoint($statePath);

        if ($repeater === null || ! $repeater->isReorderable()) {
            return;
        }

        $items = data_get($this, $statePath, []);
        if (! is_array($items)) {
            return;
        }

        $reordered = [];
        foreach ($order as $oldIndex) {
            if (isset($items[$oldIndex])) {
                $reordered[] = $items[$oldIndex];
                unset($items[$oldIndex]);
            }
        }

        // Preserve any items the order array didn't mention (a partial/stale order
        // must reorder, never silently drop rows). They keep their relative order.
        foreach ($items as $leftover) {
            $reordered[] = $leftover;
        }

        $this->writeRepeaterItems($repeater, $statePath, $reordered);
    }

    /**
     * The repeater (or builder) an endpoint call names — one of the host's
     * forms holds it at that path and the user can see it — or null.
     *
     * The path arrives from the browser and the write goes through
     * {@see StateContainer::writeInto()}, which reaches any property of the
     * host. So the path is never trusted as a location: it must name a
     * repeater, and one that is not disabled, before anything is read or
     * written there.
     */
    private function resolveRepeaterForEndpoint(string $statePath): ?Repeater
    {
        $repeater = $this->endpointForm($statePath)?->findShownRepeaterByStatePath($statePath);

        return $repeater === null || $repeater->isDisabled() ? null : $repeater;
    }

    /**
     * The first of the host's forms that shows a repeater at this path.
     */
    private function endpointForm(string $statePath): ?Form
    {
        foreach ($this->fieldActionForms() as $form) {
            if ($form->findShownRepeaterByStatePath($statePath) !== null) {
                return $form;
            }
        }

        return null;
    }

    /**
     * Whether one more row fits: the repeater takes new rows and is below its
     * `maxItems()` — the same two conditions the add button renders on.
     */
    private function canAddRepeaterItem(Repeater $repeater, string $statePath): bool
    {
        if (! $repeater->isAddable()) {
            return false;
        }

        $max = $repeater->getMaxItems();
        $items = data_get($this, $statePath, []);

        return $max === null || count(is_array($items) ? $items : []) < $max;
    }

    /**
     * Provided by {@see InteractsWithFieldActions}, which every forms host also
     * composes: the live forms whose repeaters these endpoints serve.
     *
     * @return array<int, Form>
     */
    abstract protected function fieldActionForms(): array;

    /**
     * Write the items array back to the host at the given dot-notation path.
     *
     * Every write gives the items their stable keys when the repeater declares
     * them ({@see Repeater::stableItemKey()}): rows loaded without one get theirs
     * on the first change to the list, and keep it from then on.
     *
     * Delegates to the canonical {@see StateContainer::writeInto()}: when a
     * StateContainer sits on the path (e.g. the table's `tableState` bag) the
     * write is routed through its set(), because data_set() cannot write through
     * an overloaded ArrayAccess element by reference. Plain array properties fall
     * through to data_set().
     *
     * @param  array<int, mixed>  $items
     */
    private function writeRepeaterItems(Repeater $repeater, string $statePath, array $items): void
    {
        StateContainer::writeInto($this, $statePath, $repeater->withStableItemKeys($items));
    }
}
