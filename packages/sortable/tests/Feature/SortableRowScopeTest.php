<?php

declare(strict_types=1);

use NyonCode\WireSortable\WireSortableServiceProvider;

/*
 * What the drag controller treats as a row, and what it pauses.
 *
 * Pest cannot drag, so the behaviour itself is the browser gate's
 * (workbench/scripts/verify-sortable-subrows.mjs). What is pinned here is the
 * shipped bundle's side of the contract, so a rebuild that drops it fails here
 * rather than in production:
 *
 * - a record row is a direct `tr[data-row-key]` of the table's own <tbody> —
 *   not every `tr[wire:key]` below it, which took in the sub-row panel
 *   (`sub-rows-5`) and the nested table's rows and sent their keys as records;
 * - a poll is matched by prefix, because `[wire:poll]` never matches
 *   `wire:poll.10s`;
 * - the column drag leaves the resize grip alone.
 */
function srsBundle(): string
{
    return (string) file_get_contents(WireSortableServiceProvider::ASSETS_PATH.'/wire-sortable.js');
}

function srsSource(): string
{
    return (string) file_get_contents(dirname(WireSortableServiceProvider::ASSETS_PATH).'/resources/js/sortable.js');
}

it('reads record keys from the body\'s own record rows', function () {
    expect(srsSource())
        ->toContain("draggable: '>tr[data-row-key]'")
        ->toContain("table.querySelector(':scope > tbody')")
        ->toContain('row.dataset.rowKey')
        ->not->toContain("replace('row-', '')")
        ->and(srsBundle())->toContain('>tr[data-row-key]');
});

it('pauses every poll on the component, interval or not', function () {
    expect(srsSource())
        ->toContain("attr.startsWith('wire:poll.')")
        ->not->toContain("wrapper.querySelector('[wire\\\\:poll]')")
        ->and(srsBundle())->toContain('wire:poll.');
});

it('keeps the resize grip out of a column drag', function () {
    expect(srsSource())->toContain("filter: '[data-column-resize]'")
        ->and(srsBundle())->toContain('[data-column-resize]');
});

it('moves a row from the keyboard', function () {
    expect(srsBundle())->toContain('onHandleKeydown')->toContain('ArrowUp');
});
