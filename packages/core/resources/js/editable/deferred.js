/**
 * Editable cells that start when they are first needed, not with the page.
 *
 * A grid draws a `wireEditableCell` in every editable cell, and starting them
 * all was most of what a large editable page spent before it answered: 1 244 of
 * them on a 104-row order, a second of the main thread. The user touches a few.
 * So a table cell arrives with `x-ignore data-cell-deferred`, showing what the
 * server rendered — the input's value, the switch's position, the select's
 * label — and becomes a component on the first event inside it, or when a
 * controller has to write into it (`cellState(el, { wake: true })`).
 *
 * Until then a morph keeps it current like any other markup, and once started
 * the cell marks itself ignored for the morph, so the `x-ignore` the server
 * keeps drawing never comes back onto a live cell.
 */
export const DEFERRED = 'data-cell-deferred'

/** A cell that has not started yet. */
export const isDeferred = (el) => !! el?.hasAttribute?.(DEFERRED) && el.hasAttribute('x-ignore')

/** Start a deferred cell; a started one, or anything else, is left alone. */
export const wakeCell = (el) => {
    if (! isDeferred(el) || ! window.Alpine) return el

    window.Alpine.mutateDom(() => el.removeAttribute('x-ignore'))
    delete el._x_ignore
    window.Alpine.initTree(el)

    return el
}

/**
 * The cell's own component state, or null — never the enclosing component's,
 * which is what `Alpine.$data()` answers for an element that has none yet.
 * Reading leaves a deferred cell asleep (its sync node holds what it would
 * say); pass `wake` to write into it.
 */
export const cellState = (el, { wake = false } = {}) => {
    if (! el) return null

    if (isDeferred(el)) {
        if (! wake) return null

        wakeCell(el)
    }

    if (! el._x_dataStack) return null

    try {
        return window.Alpine.$data(el)
    } catch (e) {
        return null
    }
}

/**
 * One listener per event for every deferred cell on the page, in the capture
 * phase so the cell is a component before the event reaches its controls. A
 * press on a deferred select starts its combobox in the same go. `click`,
 * `keydown`, `input` and `change` too, not only a pointer press or a focus: an
 * event made from code (`button.click()`, a shortcut acting on the row, a value
 * set and announced by a script) brings neither.
 */
export const registerDeferredCells = () => {
    if (window.__wireDeferredCells) return
    window.__wireDeferredCells = true

    const wake = (event) => {
        const cell = event.target?.closest?.(`[${DEFERRED}][x-ignore]`)

        if (! cell) return

        // Starting binds the cell's controls to the value it was drawn with,
        // and the event that woke it may already carry a newer one: a click
        // made from code has flipped a checkbox before any listener runs, and a
        // script or a password manager filling a field sends `input` with no
        // focus first. Whatever the control holds now is what the event means,
        // so it is put back after the start for the cell's listeners to read.
        const control = event.target
        const held = control && 'value' in control ? { value: control.value, checked: control.checked } : null

        wakeCell(cell)

        if (held) {
            if (control.value !== held.value) control.value = held.value
            if (control.checked !== held.checked) control.checked = held.checked
        }

        if (event.target.closest('[data-select-deferred]')) cellState(cell)?.wakeSelect?.()
    }

    // For code outside the bundles — a driver, a devtools session — that needs
    // a cell as a component: start it as a press would, then read it.
    window.wireEditableCells = {
        isDeferred,
        wake: wakeCell,
        // `Alpine.$data()` with the cell started first: the cell holding `el`,
        // or `el` itself, so it answers for any element as `$data` would.
        state: (el) => {
            wakeCell(el?.closest?.(`[${DEFERRED}][x-ignore]`) ?? el)

            return window.Alpine.$data(el)
        },
        wakeAll: (root = document) => root.querySelectorAll(`[${DEFERRED}][x-ignore]`).forEach(wakeCell),
    }

    for (const type of ['pointerdown', 'focusin', 'click', 'keydown', 'input', 'change']) {
        document.addEventListener(type, wake, true)
    }
}
