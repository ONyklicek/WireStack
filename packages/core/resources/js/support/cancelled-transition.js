/**
 * A transition that was cut short is not an error.
 *
 * Hiding an `x-show` element with `x-transition` makes Alpine a promise that
 * resolves when the leave transition ends. Show the element again before it
 * ends, and Alpine cancels the transition and rejects that promise with
 * `{ isFromCancelledTransition: true }`, a value its own code then catches and
 * drops on purpose. It attaches that catch a tick later, though. A panel closed
 * and reopened inside that tick (a click outside followed by a click on the
 * trigger, a picker toggled twice quickly) rejects the promise first, and the
 * browser reports an "Uncaught (in promise)" error for something Alpine never
 * meant to surface. The console shows the error, nothing breaks, and a
 * console-error check fails on a perfectly ordinary interaction.
 *
 * The rejection is marked as handled when its reason is exactly Alpine's
 * cancelled-transition marker. Every other unhandled rejection is left to
 * the browser.
 *
 * @param {Window} target
 */
export const registerCancelledTransitionGuard = (target = window) => {
    if (target.__wireCancelledTransitionGuard) return
    target.__wireCancelledTransitionGuard = true

    target.addEventListener('unhandledrejection', (event) => {
        if (event.reason?.isFromCancelledTransition === true) event.preventDefault()
    })
}
