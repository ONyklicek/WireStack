/**
 * The call a delegated action button stands for — one listener for the page.
 *
 * A host whose click resolver is a `DelegatesActionClick` renders its buttons
 * with `data-wire-click="method('a', 'b')"` instead of `wire:click`, and an
 * action that opens a modal with `data-wire-island="action-modals"` instead of
 * `wire:island`. Livewire looks up the component of every element carrying a
 * `wire:` attribute while it starts, walking back over the element's previous
 * siblings at every level on the way; in a table that is a walk over every row
 * before the button's own, so start-up grew with the square of the rows. A
 * `data-` attribute costs nothing until it is clicked.
 *
 * What a click here has to reproduce is what `wire:click` does, and no more:
 *
 *  - the same call, read with the grammar the server checked before it chose
 *    this markup (`ClickExpression::isPlainCall()`) — never an evaluated string;
 *  - on the component the button belongs to, found through teleports the way
 *    Livewire finds it (a menu item lives in a panel teleported to <body>);
 *  - with the button as the call's origin, so the island it is inside is the
 *    one the server renders and the button wears `data-loading` meanwhile;
 *  - and the island the button names, which `wire:island` would have set.
 *
 * Not an Alpine component, for the reason copy.js is not one: a document
 * listener needs no per-row binding, survives every morph, and is installed
 * when the script runs rather than on an `alpine:init` that may have fired.
 */

const CALL = /^(\w+)\(([\s\S]*)\)$/
const ARGUMENT = /'([^']*)'/g

/** `method('a', 'b')` → { method, args }, or null for any other shape. */
export function readCall(expression) {
    const call = CALL.exec(expression ?? '')
    if (! call) return null

    return { method: call[1], args: [...call[2].matchAll(ARGUMENT)].map((m) => m[1]) }
}

/** The Livewire component an element belongs to, following teleports. */
export function componentOf(el) {
    let node = el

    while (node) {
        if (node.hasAttribute?.('wire:id')) return window.Livewire?.find(node.getAttribute('wire:id')) ?? null

        node = node._x_teleportBack ?? node.parentElement
    }

    return null
}

/** Make the call a delegated button stands for. */
export function callFrom(el) {
    const call = readCall(el.getAttribute('data-wire-click'))
    const $wire = call && componentOf(el)
    if (! $wire) return false

    // The origin, exactly as Livewire's own click directive sets it.
    $wire.__instance?.addActionContext?.({ el })
    $wire[call.method](...call.args)

    return true
}

export function registerDelegatedClicks() {
    // Once per page, not once per bundle: more than one bundle carries this
    // module, and two listeners would make every call twice.
    if (window.__wireDelegatedClicks) return
    window.__wireDelegatedClicks = true

    document.addEventListener('click', (event) => {
        const el = event.target?.closest?.('[data-wire-click]')

        // A disabled <button> gets no click at all; anything else marked
        // disabled is asked, the way a menu row is.
        if (! el || el.matches(':disabled, [aria-disabled="true"]')) return

        callFrom(el)
    })

    const watchIslands = () => {
        // After Livewire's own island interceptor, which only knows `wire:island`
        // and would otherwise aim the call at the island the button sits in.
        window.Livewire.interceptAction(({ action }) => {
            const island = action.origin?.el?.getAttribute?.('data-wire-island')

            if (island) action.mergeMetadata({ island: { name: island, mode: 'morph' } })
        })
    }

    if (window.Livewire?.interceptAction) watchIslands()
    else document.addEventListener('livewire:init', watchIslands, { once: true })
}
