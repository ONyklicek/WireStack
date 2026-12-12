/**
 * The calls of a table with lean rows (`Table::leanRows()`).
 *
 * A lean row's action buttons and menu items carry no `wire:click`; they carry
 * what they stand for as data — `data-wire-action` (the action's name),
 * `data-wire-record` (the row's key), `data-wire-modal` when the action opens a
 * modal — and `data-wire-seal`. This listener turns a click on one into the
 * call `wire:click` would have made: `openActionModal(record, action)` aimed at
 * the modal island, or `executeTableAction(record, action)`.
 *
 * What it will not do, because these are attributes and HTML that reaches the
 * page from elsewhere — rich content, an HTML column, a notification — may
 * carry `data-*` attributes a sanitizer lets through:
 *
 *  - make any other call. The method is chosen here from a fixed pair, never
 *    read from the page, and the arguments are two strings;
 *  - act for an element its table did not render. Each table registers a seal
 *    when it starts (`x-init` on an element of its own, which sanitized HTML
 *    cannot carry): a keyed hash of the component's id, which changes with
 *    every mount and which no content stored before the page was drawn can
 *    know. An element whose seal is not its component's is ignored — so is one
 *    in a component that registered nothing.
 *
 * One document listener rather than one per table, because a row's menus are
 * teleported to <body>: the element is traced back through the teleport to the
 * component it belongs to, the way Livewire traces it.
 */

const seals = () => (window.__wireLeanRowSeals ??= {})

/** The Livewire component root an element belongs to, through teleports. */
function componentRoot(el) {
    let node = el

    while (node) {
        if (node.hasAttribute?.('wire:id')) return node

        node = node._x_teleportBack ?? node.parentElement
    }

    return null
}

/** The call a sealed element stands for, or null. */
export function leanCall(el) {
    const root = componentRoot(el)
    if (! root) return null

    const id = root.getAttribute('wire:id')
    const seal = seals()[id]
    if (! seal || el.getAttribute('data-wire-seal') !== seal) return null

    const action = el.getAttribute('data-wire-action')
    const record = el.getAttribute('data-wire-record')
    if (! action || record === null) return null

    return {
        id,
        method: el.hasAttribute('data-wire-modal') ? 'openActionModal' : 'executeTableAction',
        args: [record, action],
        modal: el.hasAttribute('data-wire-modal'),
    }
}

export function registerLeanRowCalls() {
    // Once per page, not once per bundle copy: two listeners would call twice.
    if (window.__wireLeanRowCalls) return
    window.__wireLeanRowCalls = true

    document.addEventListener('click', (event) => {
        const el = event.target?.closest?.('[data-wire-action]')

        // A disabled <button> gets no click at all; anything else marked
        // disabled is asked, the way a menu row is.
        if (! el || el.matches(':disabled, [aria-disabled="true"]')) return

        const call = leanCall(el)
        const $wire = call && window.Livewire?.find(call.id)
        if (! $wire) return

        // The origin, exactly as Livewire's own click directive sets it: the
        // island the element is in answers, and the element wears data-loading.
        $wire.__instance?.addActionContext?.({ el })
        $wire[call.method](...call.args)
    })

    // After Livewire's own island interceptor, which only knows `wire:island`
    // and would aim a modal's call at the island the button sits in. Only for
    // an origin this listener validated: nothing else carries the seal.
    const watchIslands = () => {
        window.Livewire.interceptAction(({ action }) => {
            const el = action.origin?.el
            if (! el?.hasAttribute?.('data-wire-modal') || ! leanCall(el)) return

            action.mergeMetadata({ island: { name: 'action-modals', mode: 'morph' } })
        })
    }

    if (window.Livewire?.interceptAction) watchIslands()
    else document.addEventListener('livewire:init', watchIslands, { once: true })
}
