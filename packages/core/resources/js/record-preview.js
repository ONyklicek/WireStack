/**
 * wireRecordPreview — the switcher and the reload of `<x-wire::record-preview>`.
 *
 * Holds the device the frame is drawn at (`device`, a key of `widths`), and
 * reloads the frame on demand and after the host's save.
 *
 * The reload reads the URL off the root's `data-preview-src`, not the frame's
 * own `src`: the frame is `wire:ignore`, so its `src` is whatever it was first
 * drawn with, while the root is morphed on every render and carries the URL the
 * server built last — an application that signs its preview URL with an expiry
 * gets a fresh one. Assigning `src` navigates the frame even when the value is
 * unchanged, and is the one way to reload a sandboxed, cross-origin frame: its
 * `contentWindow.location` is not ours to call.
 *
 * "After the host's save" is Livewire's action interceptor on each method named
 * in `refreshOn` — the same hook `wireUnsavedChanges` moves its baseline on. Its
 * `onSuccess` runs after the response is morphed in (so `data-preview-src` is
 * already the new URL), and not at all for a save that failed validation.
 * Outside a Livewire component `$wire` answers every call with a no-op, so the
 * tag works on a plain page and simply never reloads by itself.
 */
const wireRecordPreview = (config = {}) => ({
    device: config.device ?? 'desktop',
    widths: config.widths ?? {},
    refreshOn: config.refreshOn ?? [],
    stops: [],

    init() {
        this.stops = this.refreshOn.map((method) =>
            this.$wire.$intercept(method, ({ onSuccess }) => {
                onSuccess(() => this.reload())
            }),
        )
    },

    destroy() {
        // The interceptors are global to Livewire: one left behind by a closed
        // slide-over would reload a frame that no longer exists on every save.
        this.stops.forEach((stop) => {
            if (typeof stop === 'function') stop()
        })
        this.stops = []
    },

    reload() {
        const frame = this.$refs.frame
        const src = this.$root.dataset.previewSrc

        if (! frame || ! src) return

        frame.src = src
    },
})

export default wireRecordPreview
