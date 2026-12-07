/**
 * A morph that reaches a tree Alpine has already torn down initialises nothing.
 *
 * Livewire answers a request with HTML and morphs the component it came from,
 * whether or not that component is still on the page. Save a form and leave
 * before the answer is back (a `wire:navigate` hop, a link, the back button) and
 * the morph runs against the old page's elements after Alpine has destroyed
 * them: their own `x-data` scope is gone, only the scopes above it are left.
 *
 * Morphing clones every element pair through Alpine, and a clone of an element
 * that had state takes that element's scope stack and the `data-has-alpine-state`
 * mark, which tells the clone's `x-data` not to run. So the clone's children are
 * evaluated against whatever was left above it. A wheel picker's
 * `x-text="display"` throws "display is not defined", a date picker's
 * `typing ? typed : displayValue` throws "typing is not defined". Every component
 * with state on the old page can do it. Nothing is visible, because the tree is
 * no longer in the document, but the console fills with errors on an ordinary
 * save-and-leave.
 *
 * An element that has left the document is one Alpine has already cleaned up,
 * so its clone is marked to be skipped (`_x_ignore`, the same way Alpine's own
 * `x-defer` keeps a clone uninitialised) and the morph finishes with nothing to
 * evaluate. A morph of the live page is untouched: every element it clones is
 * still connected.
 *
 * Reading each binding through `$data` (13d64901) fixed this one component at a
 * time. This fixes it for all of them.
 *
 * @param {import('alpinejs').Alpine} Alpine
 */
export const registerDeadMorphGuard = (Alpine) => {
    Alpine.interceptClone((from, to) => {
        if (from?.nodeType !== 1 || to?.nodeType !== 1) return
        if (from.isConnected) return

        to._x_ignore = true
    })
}
