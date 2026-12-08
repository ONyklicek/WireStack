/**
 * Layers for what is teleported to `<body>`: a floating panel, a bottom sheet
 * and its backdrop.
 *
 * Teleporting lets them escape an ancestor's overflow, and it is also why they
 * need this: on `<body>` they compete in the root stacking context, where a
 * stacked action modal wears `ModalStack::zIndexForDepth()` (60 at depth 1) and
 * their own `z-50` class loses to it.
 */

/**
 * How far a teleported panel sits above the surface that owns its trigger.
 * Deliberately +1, not +10: it must clear its own modal without ever reaching
 * the next modal depth (ModalStack::Z_INDEX_STEP), so a modal opened on top of
 * an open panel still covers it.
 */
export const LAYER_OFFSET = 1

/**
 * The z-index a panel needs to clear the surface its `reference` lives in, or
 * null when the trigger sits on the page itself (no explicit layer → the view's
 * own `z-50` class is right).
 *
 * Teleporting to <body> is what lets a panel escape an ancestor's overflow, but
 * it also means the panel competes in the ROOT stacking context rather than its
 * trigger's local one — the wrapper the panel lands in is `position: static`, so
 * it establishes no stacking context of its own. A panel inside a stacked action
 * modal therefore renders *behind* it: the panel's `z-50` class loses to the
 * modal's `ModalStack::zIndexForDepth()` inline z-index (60 at depth 1).
 *
 * Takes the OUTERMOST explicit z-index on the trigger's ancestor chain, not the
 * nearest: the nearest match for a trigger inside a modal's sticky header would
 * be that header's `z-10`, which would pin the panel under the modal itself.
 * Only the root-level layer is comparable to where the panel actually lands.
 */
export const layerAbove = (reference) => {
    let layer = null

    for (let el = reference.parentElement; el && el !== document.body; el = el.parentElement) {
        const z = parseInt(getComputedStyle(el).zIndex, 10)

        if (! Number.isNaN(z)) {
            layer = z
        }
    }

    return layer === null ? null : layer + LAYER_OFFSET
}

/**
 * The layer a sheet and its backdrop are drawn on by their class (`z-50`,
 * {@see MobileSheet::BACKDROP}). A resolved layer only ever raises them.
 */
const SHEET_FLOOR = 50

/**
 * The element a teleported node was written beside — Alpine leaves it on the
 * teleported root as `_x_teleportBack` — or null for a node never teleported.
 */
const teleportOrigin = (el) => {
    for (let node = el; node; node = node.parentElement) {
        if (node._x_teleportBack) return node._x_teleportBack
    }

    return null
}

/**
 * `x-sheet-layer` — on a teleported sheet's backdrop and panel, so a sheet
 * opened inside a stacked modal is drawn above that modal rather than behind
 * it, and the backdrop dims the modal instead of sliding under it.
 *
 * The layer is worked out whenever the element is shown, not once: the same
 * field can sit on the page and, a moment later, in a modal. A Livewire morph
 * strips the inline style (it is absent from the server's HTML), so a change
 * to `style` — `x-show` toggling `display` is one — resolves it again. Outside
 * a modal, and on a node that was never teleported, it leaves the class alone.
 */
export const registerSheetLayer = (Alpine) => {
    Alpine.directive('sheet-layer', (el, _directive, { cleanup }) => {
        const apply = () => {
            if (el.style.display === 'none') return

            const origin = teleportOrigin(el)
            const layer = origin ? layerAbove(origin) : null
            const next = layer !== null && layer > SHEET_FLOOR ? String(layer) : ''

            // Only a change is written, so the observer's own echo ends here.
            if (el.style.zIndex !== next) el.style.zIndex = next
        }

        const observer = new MutationObserver(apply)
        observer.observe(el, { attributes: true, attributeFilter: ['style'] })
        apply()

        cleanup(() => observer.disconnect())
    })
}
