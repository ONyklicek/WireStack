/**
 * Save a form by itself, a moment after the person stops typing.
 *
 * The server half is `InteractsWithAutosave`; this decides *when*. "Changed" is
 * the form's state against what was last saved — the same comparison
 * `wireUnsavedChanges` warns with — so typing a value and deleting it again
 * sends nothing, and a field that writes state without a DOM event is seen like
 * any other. A change starts a quiet period (`delay`); every further change
 * restarts it; when it ends, the state is sent once. One save at a time: a
 * change made while one is in flight is sent after it.
 *
 * What the server answers becomes `status`, which the indicator shows:
 * `idle` → `pending` (changed, waiting for the quiet period) → `saving` →
 * `saved` | `invalid` (the form shows its errors; the next change tries again) |
 * `conflict` (somebody else saved the record — autosave stops until the page is
 * reloaded, and nothing more is written) | `error` (the request failed; the next
 * change tries again).
 *
 * A save made by the page's own button moves the baseline too, and both tell
 * an enclosing `wireUnsavedChanges` that the form is saved
 * (`wire-autosave:saved`), so leaving after an autosave warns about nothing. The
 * other outcomes are dispatched too (`wire-autosave:conflict`, `…:invalid`,
 * `…:error`) for a page that shows more than the indicator.
 */
const wireAutosave = (config = {}) => ({
    path: config.path ?? 'data',
    method: config.method ?? 'autosave',
    saveMethod: config.saveMethod ?? 'save',
    delay: config.delay ?? 2000,
    status: 'idle',
    savedAt: null,
    baseline: null,
    inFlight: false,
    timer: null,

    init() {
        this.baseline = this.snapshot()

        this.stopWatching = this.$wire.$watch(this.path, () => this.changed())

        // The page's own save button: success is a save like any other.
        this.stopIntercepting = this.$wire.$intercept(this.saveMethod, ({ onSuccess }) => {
            onSuccess(() => this.markSaved(this.snapshot()))
        })
    },

    destroy() {
        clearTimeout(this.timer)
        this.stopWatching?.()
        this.stopIntercepting?.()
    },

    snapshot() {
        return JSON.stringify(this.$wire.$get(this.path) ?? null)
    },

    isDirty() {
        return this.snapshot() !== this.baseline
    },

    changed() {
        if (this.status === 'conflict') return

        clearTimeout(this.timer)

        if (! this.isDirty()) {
            if (! this.inFlight && this.status === 'pending') this.status = this.savedAt ? 'saved' : 'idle'
            return
        }

        if (! this.inFlight) this.status = 'pending'
        this.timer = setTimeout(() => this.flush(), this.delay)
    },

    async flush() {
        if (this.inFlight || this.status === 'conflict' || ! this.isDirty()) return

        const sent = this.snapshot()
        this.inFlight = true
        this.status = 'saving'

        let answer = null

        try {
            answer = await this.$wire.$call(this.method)
        } catch (e) {
            answer = { status: 'error' }
        }

        this.inFlight = false

        const status = answer?.status ?? 'error'

        if (status === 'saved') {
            this.markSaved(sent)
        } else {
            this.status = status
            this.$dispatch(`wire-autosave:${status}`, { path: this.path })
        }

        // Typed while the save was in flight: that is still unsaved.
        if (status !== 'conflict' && this.isDirty()) this.changed()
    },

    markSaved(snapshot) {
        this.baseline = snapshot
        this.savedAt = new Date()
        this.status = 'saved'
        this.$dispatch('wire-autosave:saved', { path: this.path, snapshot })
    },
})

export default wireAutosave
