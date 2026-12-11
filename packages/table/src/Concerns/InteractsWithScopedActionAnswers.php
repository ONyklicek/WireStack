<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Concerns;

use Closure;
use Illuminate\Support\Arr;
use NyonCode\WireCore\Actions\Support\ModalIslandHook;
use NyonCode\WireCore\Foundation\Support\IslandRenderSkip;
use NyonCode\WireTable\Support\ScopedActionAnswer;
use NyonCode\WireTable\Support\TablePartials;

/**
 * Answer a row action, a row's modal submit or a bulk action with the rows it
 * acted on, when the table asked for row partials.
 *
 * An action that changes the records it names and nothing else moved only
 * those rows: their cells, their actions, their cards, their groups' subtotals
 * and the totals. A full render re-draws all of the page to show that. With
 * `Table::rowPartials()` on, the action's answer is those regions instead — and
 * the modal, when the action closed or replaced one.
 *
 * Only where it is the same page a full render would draw. The page is read
 * before the action runs and again after, and the answer falls back to the full
 * render whenever {@see ScopedActionAnswer} says something else moved: a row
 * arrived, left, changed place or group, the total or the page changed, or the
 * action changed table state or a property of the page. A header action names
 * no rows and always renders; so does a halt, which forces its own render.
 *
 * The rule a write's answer follows elsewhere holds here too: a row the action
 * did not name, but a listener or an observer changed, shows on the next full
 * render.
 */
trait InteractsWithScopedActionAnswers
{
    /** The "before" of the action this request is running, when it may be scoped. */
    protected ?ScopedActionAnswer $scopedAction = null;

    /** How deep the action entry points are nested in this call: submit → *WithData. */
    protected int $scopedActionDepth = 0;

    /** Whether the action this request ran reached its success handling. */
    protected bool $scopedActionSucceeded = false;

    /**
     * Run an action entry point, and answer it with the rows it named when
     * nothing else moved.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $run
     * @param  Closure(array<array-key, mixed>): (array<int, string>|null)  $affected  The keys the
     *                                                                                 action names, given the page before it
     *                                                                                 runs; null when it names none.
     * @return TResult
     */
    protected function runScopedAction(Closure $run, Closure $affected): mixed
    {
        // An entry point calling another one — a submit running the action
        // with its form data — is the outer one's action.
        if ($this->scopedActionDepth > 0) {
            return $run();
        }

        $this->scopedAction = $this->beginScopedAction($affected);
        $this->scopedActionSucceeded = false;
        $this->scopedActionDepth++;

        try {
            $result = $run();
        } finally {
            $this->scopedActionDepth--;
        }

        if ($this->scopedAction !== null) {
            if ($this->scopedActionSucceeded) {
                $this->answerScopedAction($this->scopedAction);
            } else {
                // The page was read for a "before" that is not needed; the
                // render reads it as it always did.
                $this->cachedRecords = null;
                $this->forgetResultSetStats();
            }
        }

        $this->scopedAction = null;

        return $result;
    }

    /** Called from the action's success handling: the answer may be scoped. */
    protected function markScopedActionSucceeded(): void
    {
        $this->scopedActionSucceeded = true;
    }

    /**
     * Read the page as it stands before the action, when its answer may be
     * scoped at all.
     *
     * @param  Closure(array<array-key, mixed>): (array<int, string>|null)  $affected
     */
    private function beginScopedAction(Closure $affected): ?ScopedActionAnswer
    {
        $table = $this->getTable();

        // Facet counts sit in the filter panel, outside every region a row
        // moves — and a write may move them.
        if (! $table->usesRowPartials() || ! method_exists($this, 'renderPartial') || $table->hasFilterFacets() || ! $this->isTableReady()) {
            return null;
        }

        $page = $this->pageRecordsByKey();
        $keys = $affected($page);

        if ($keys === null) {
            return null;
        }

        return ScopedActionAnswer::before(
            $page,
            $this->getTableRecords(),
            $table->getGroupColumn(),
            $this->tableState->all(),
            $this->scopedActionProperties(),
            $this->scopedActionModalState(),
            $keys,
        );
    }

    /** Queue the rows the action named, or leave the full render standing. */
    private function answerScopedAction(ScopedActionAnswer $before): void
    {
        if ($this->tableStateChangedThisRequest) {
            return;
        }

        $table = $this->getTable();
        $page = $this->pageRecordsByKey();
        $shape = ScopedActionAnswer::shape($page, $this->getTableRecords(), $table->getGroupColumn());

        if (! $before->holds($shape, ScopedActionAnswer::view($this->tableState->all(), $this->scopedActionProperties()))) {
            return;
        }

        // The named rows may decide whether the page draws an expander column
        // at all, which lives in the header and the footer too.
        if ($before->affected !== [] && ! $this->rowPartialsKeepExpanderColumn($page, $before->affected)) {
            return;
        }

        // The action closed, opened or replaced a modal: its island is part of
        // the answer, and only an island the page has rendered can be sent.
        $modal = $this->scopedActionModalState() !== $before->modal;

        if ($modal && ! $this->hasRenderedIsland(ModalIslandHook::ISLAND)) {
            return;
        }

        $partials = TablePartials::for($table, $this, $this->tableRenderPlan());
        $moved = array_intersect_key($page, array_flip($before->affected));

        $queued = [
            ...$partials->rows($page, $before->affected),
            // The totals move with any write, named rows on this page or not.
            ...($moved === [] ? $partials->summaries() : $partials->satellites($moved)),
        ];

        // Nothing on this page to send: the full render says so as it always has.
        if ($queued === []) {
            return;
        }

        foreach ($queued as $name => $html) {
            $this->renderPartial($name, $html);
        }

        // What the browser sent with the action — the modal's form, a selection
        // it committed with the click — is answered by the modal island and the
        // totals above, so it does not need the page either.
        $this->coverUpdatesWithPartials('tableState.modal', 'tableState.selection');

        // A row's button sits in the data region and aims its call there, and
        // Livewire renders a targeted island whatever the call decided.
        IslandRenderSkip::decline($this, 'data-region');

        if ($modal) {
            $this->triggerImplicitIslandRender(name: ModalIslandHook::ISLAND);
        }
    }

    /**
     * The host's public properties, the table state left out — a property an
     * action sets is drawn by the page around the table.
     *
     * @return array<string, mixed>
     */
    private function scopedActionProperties(): array
    {
        return method_exists($this, 'all') ? Arr::except($this->all(), ['tableState']) : [];
    }

    /** The modal stack, as one value: a frame opened, closed or replaced changes it. */
    private function scopedActionModalState(): string
    {
        $frames = $this->tableState->get('modal.actions', []);

        return hash('xxh128', serialize([
            is_array($frames) ? array_map(fn (mixed $frame): mixed => is_array($frame) ? Arr::except($frame, ['data']) : $frame, $frames) : [],
            (bool) $this->tableState->get('modal.halt.show'),
        ]));
    }

    /** Whether the page holds an island of this name that can be sent alone. */
    private function hasRenderedIsland(string $name): bool
    {
        foreach ($this->getIslands() as $island) {
            if (($island['name'] ?? null) === $name && ! empty($island['token'])) {
                return true;
            }
        }

        return false;
    }
}
