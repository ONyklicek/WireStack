<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Support;

use Closure;
use NyonCode\WireCore\Foundation\Support\IslandViewScope;
use NyonCode\WireTable\Contracts\SummarisesTable;
use NyonCode\WireTable\Table;

/**
 * Everything a set of changed rows moves, as a map of partial name to markup.
 *
 * A write to one cell does not only move that row. It moves the row's card on
 * the width where the table is hidden, the group subtotal the row belongs to,
 * and the grand totals — each of which lives outside the row and has to be
 * re-rendered on its own or go stale while the row beside it updates.
 *
 * Deciding *which* of those a change touches is a question about the table, not
 * about Livewire, and this answers it. Handing the answers back as a map rather
 * than queueing them is what keeps it that way: the host loops the map through
 * its own `renderPartial()`, and everything up to that point can be exercised
 * without a browser — which is where this logic used to be reachable only.
 *
 * The markup is closures, so a partial the host decides not to send costs
 * nothing to have been offered.
 *
 * A stacked table whose response carried only one half
 * ({@see Table::getClientLayout()}) is answered for that half alone: the rows,
 * group subtotals and desktop totals only where the table is in the document,
 * the cards and the card totals only where the cards are. The other half has no
 * anchor in that browser, so rendering it would be work the client discards.
 */
final class TablePartials
{
    /**
     * @param  SummarisesTable  $host  The Livewire component; typed `object` natively
     *                                 so a consumer's component needs no `implements`.
     */
    private function __construct(
        private readonly Table $table,
        private readonly object $host,
        private readonly TableRenderPlan $plan,
    ) {}

    /**
     * Render one region the way a partial of it is rendered, wherever it is
     * rendered from.
     *
     * A partial is morphed over what the full render left on the page, pairing
     * children by position, so the two have to be the same nodes. They were not:
     * the full render runs inside Livewire's pass, where every block `@if` of a
     * cell view emits `[if BLOCK]` comments, and the partial runs after it, where
     * none do. A comment meeting the input's wrapper made the morph swap the
     * wrapper — and the input the user had just clicked into lost the focus the
     * moment the previous cell's save came back. Rendering both outside the pass
     * makes them one render rather than two that are kept in step.
     *
     * Only on a table that sends partials: one that does not has nothing to keep
     * in step, and keeps rendering exactly as it did.
     *
     * @param  Closure(): string  $render
     */
    public static function region(Table $table, Closure $render): string
    {
        return $table->usesRowPartials()
            ? IslandViewScope::outsideLivewireRender($render)
            : $render();
    }

    /** @param  SummarisesTable  $host */
    public static function for(Table $table, object $host, TableRenderPlan $plan): self
    {
        return new self($table, $host, $plan);
    }

    /**
     * The rows themselves, keyed `row-{key}`.
     *
     * Position matters and travels with the record: a row renders differently
     * depending on where it sits — striping, and the first/last row's chrome —
     * so it is the position on the page, not the position among the changed.
     *
     * @param  array<array-key, mixed>  $page  Every record on the page, in order.
     * @param  array<int, array-key>  $changed  Keys whose contents moved.
     * @return array<string, callable(): string>
     */
    public function rows(array $page, array $changed): array
    {
        if ($this->table->getClientLayout() === 'cards') {
            return [];
        }

        $rows = RowRenderer::for($this->table, $this->host, $this->plan);
        $partials = [];
        $position = 0;

        foreach ($page as $recordKey => $record) {
            $index = $position++;

            if (! in_array($recordKey, $changed, true)) {
                continue;
            }

            $partials['row-'.$recordKey] = fn (): string => $rows->render($record, $index);
        }

        return $partials;
    }

    /**
     * Everything else the changed records move: their cards, their groups'
     * subtotals, and the table's totals.
     *
     * @param  array<array-key, mixed>  $records  The changed records only.
     * @return array<string, callable(): string>
     */
    public function satellites(array $records): array
    {
        if ($records === []) {
            return [];
        }

        $partials = [];
        $layout = $this->table->getClientLayout();
        $cards = $this->table->isStackedOnMobile() && $layout !== 'table';
        $desktop = $layout !== 'cards';

        if ($cards) {
            $renderer = CardRenderer::for($this->table, $this->host, $this->plan);

            foreach ($records as $recordKey => $record) {
                $partials['card-'.$recordKey] = fn (): string => $renderer->render($record);
            }
        }

        $summaries = SummaryRenderer::for($this->table, $this->host, $this->plan);

        // A group's subtotal is moved by a write to any of its members, and it
        // is a sibling row rather than part of one — so each changed record's
        // group is re-rendered, once however many of its rows moved.
        if ($desktop && $this->host->tableHasGroupSummaries()) {
            foreach ($this->changedGroups($records) as $groupValue) {
                foreach ($summaries->group($groupValue) as $name => $html) {
                    $partials[$name] = fn (): string => $html;
                }
            }
        }

        return [...$partials, ...$this->summaries()];
    }

    /**
     * The table's totals, on whichever widths this response draws them.
     *
     * On their own as well as with the rows a write moved: a selection moves
     * nothing the server draws but these — the scope toggle and the selection's
     * totals — so a selection change is answered with them alone.
     *
     * @return array<string, callable(): string>
     */
    public function summaries(): array
    {
        if (! $this->host->tableHasSummaries()) {
            return [];
        }

        $partials = [];
        $layout = $this->table->getClientLayout();
        $summaries = SummaryRenderer::for($this->table, $this->host, $this->plan);

        if ($layout !== 'cards') {
            $partials['summary'] = fn (): string => $summaries->desktop();
        }

        if ($this->table->isStackedOnMobile() && $layout !== 'table') {
            $partials['summary-mobile'] = fn (): string => $summaries->mobile();
        }

        return $partials;
    }

    /**
     * The distinct groups the changed records belong to.
     *
     * Keyed by the string form so two records of one group collapse to one
     * subtotal render, while the value keeps its original type — the renderer
     * matches groups by that, not by its string.
     *
     * @param  array<array-key, mixed>  $records
     * @return array<string, mixed>
     */
    private function changedGroups(array $records): array
    {
        $groups = [];

        foreach ($records as $record) {
            $value = $this->table->getGroupComparisonKey($record);
            $groups[(string) $value] ??= $value;
        }

        return $groups;
    }
}
