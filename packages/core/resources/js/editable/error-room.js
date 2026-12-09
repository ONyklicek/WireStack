/**
 * The row makes room for a cell's validation message — told by an attribute,
 * not found by `:has()`.
 *
 * The message of an editable table cell lies out of the flow, under its input,
 * and the row grows by the message's height in every cell at once
 * (`tables.partials.cell-error-styles` in wire-table). The row used to find out
 * through `tr:has([data-error-lines]) > td::after`. That selector is cheap on
 * its own, but `:has()` anchors are re-checked together: once an application
 * adds any rule of its own that a mutation can trigger (`body:has(…)`, a
 * `:has([style*=…])`), every DOM insertion and every inline-style change on the
 * page re-evaluated it for every row — 25–30 ms of style recalculation per
 * `x-show`, per animation frame, per opened modal on a 104-row page.
 *
 * So the cell tells its row: `data-row-error-lines` on the `<tr>`, the longest
 * message of the row's cells. A morph rewrites the row's attributes from the
 * server's markup, which has none, so it is written again after Livewire morphs
 * a row (`morph.updated`) and after a row partial is applied, which morphs
 * without Livewire's hooks (`wire:partials-applied`).
 */

const CELL = '[data-error-lines]'

/**
 * Write the longest message of the row's cells onto the row, or clear it.
 *
 * A cell that has just measured its message passes itself and its count: its
 * own attribute is bound to that count and Alpine writes it a tick later, and
 * waiting for it would let the message lie over the row below for a frame —
 * `:has()` used to answer in the same frame, and so does this.
 */
export const syncErrorRoom = (row, cell = null, cellLines = 0) => {
    if (! row || row.tagName !== 'TR') return

    let lines = cell ? cellLines : 0
    for (const other of row.querySelectorAll(CELL)) {
        if (other === cell || other.closest('tr') !== row) continue
        lines = Math.max(lines, parseInt(other.getAttribute('data-error-lines'), 10) || 0)
    }

    if (lines > 0) {
        if (row.getAttribute('data-row-error-lines') !== String(lines)) row.setAttribute('data-row-error-lines', String(lines))
    } else if (row.hasAttribute('data-row-error-lines')) {
        row.removeAttribute('data-row-error-lines')
    }
}

let registered = false

export function registerErrorRoom() {
    if (registered) return
    registered = true

    const hook = () => window.Livewire.hook('morph.updated', ({ el }) => {
        if (el.tagName === 'TR' && (el.hasAttribute('data-row-error-lines') || el.querySelector(CELL))) syncErrorRoom(el)
    })

    if (window.Livewire?.hook) hook()
    else document.addEventListener('livewire:init', hook)

    document.addEventListener('wire:partials-applied', (event) => {
        for (const el of event.detail?.elements ?? []) {
            if (el.tagName === 'TR') syncErrorRoom(el)
            else el.querySelectorAll?.(CELL).forEach((cell) => syncErrorRoom(cell.closest('tr')))
        }
    })
}
