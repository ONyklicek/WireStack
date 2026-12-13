import { computePosition, autoUpdate, flip, shift, offset, size } from '@floating-ui/dom'
import { registerScrollLock } from './scroll-lock.js'
import { registerSheetGesture } from './sheet.js'
import { layerAbove, registerSheetLayer } from './support/layer.js'
import { registerDeadMorphGuard } from './support/dead-morph.js'
import { registerCancelledTransitionGuard } from './support/cancelled-transition.js'

import { syncNodeOf } from './editable/sync'
import { registerDeferredCells } from './editable/deferred'
import { registerErrorRoom, syncErrorRoom } from './editable/error-room'
import { laneKey, runInLane } from './editable/lanes'
import { guardCell } from './editable/leave-guard'
import { targeting } from './support/island'
import './support/partials'
import './support/island-scope'
import './support/island-coordination'
import wireSearchableSelect from './select/controller'
import wireRecordPreview from './record-preview'

/**
 * Canonical "Teleport + Floating UI" primitive for every floating surface in the
 * project (action menus, table toolbars, form select/date/tag panels, widgets).
 *
 * Panels are teleported to <body> so a parent's overflow (table horizontal
 * scroll, modal clipping) can never cut them off, then pinned to their trigger
 * with Floating UI. autoUpdate keeps them aligned through scroll/resize/layout
 * shifts until they close.
 */

/**
 * Position `floating` next to `reference` and keep it there until cleanup.
 *
 * When `sheetOnMobile` is set the panel becomes a viewport-pinned bottom sheet
 * below `sheetBreakpoint` (default 640px): Floating UI positioning is skipped so
 * the panel's own `max-sm:` sheet classes (fixed, bottom-0, full width) take
 * over, and it flips back to a trigger-anchored floating panel from sm up. The
 * mode is re-evaluated when the viewport crosses the breakpoint.
 *
 * @param {Element} reference  the trigger element
 * @param {Element} floating   the panel element (already visible)
 * `sameWidth` pins the panel to exactly its trigger's width — never wider, unlike
 * `matchWidth`, which only sets a floor. Written in `size`, which runs on every
 * reposition, so a morph that strips the inline style gets it back with the
 * coordinates instead of leaving a panel as wide as its text.
 *
 * @param {{placement?: string, offset?: number, matchWidth?: boolean, sameWidth?: boolean, sheetOnMobile?: boolean, sheetBreakpoint?: number}} config
 * @returns {() => void} cleanup function that stops the auto-updater
 */
export const floatingAnchor = (reference, floating, config = {}) => {
    if (! reference || ! floating) {
        return () => {}
    }

    const placement = config.placement || 'bottom-end'
    const gap = config.offset ?? 6
    const matchWidth = config.matchWidth ?? false
    const sameWidth = config.sameWidth ?? false
    const sheetBreakpoint = config.sheetBreakpoint ?? 640
    const sheetQuery = config.sheetOnMobile
        ? window.matchMedia(`(max-width: ${sheetBreakpoint - 0.02}px)`)
        : null

    // Capture any design-intended max-height (e.g. a `max-h-80` class) before we
    // write inline styles, so the viewport-aware cap below only ever *shrinks*
    // the panel and never overrides a smaller intentional cap.
    const naturalMax = parseFloat(getComputedStyle(floating).maxHeight)
    const cappedMax = Number.isNaN(naturalMax) ? Infinity : naturalMax
    const naturalMaxWidth = parseFloat(getComputedStyle(floating).maxWidth)
    const cappedMaxWidth = Number.isNaN(naturalMaxWidth) ? Infinity : naturalMaxWidth

    // Likewise capture the view's own layer (its `z-50` class) before any inline
    // write, so the resolved layer below can only ever *raise* the panel. A
    // trigger on the page can sit inside a low-z ancestor (a table's sticky
    // toolbar at `z-10`); without this floor the panel would drop from 50 to 11
    // and slide under unrelated page chrome.
    const naturalZ = parseInt(getComputedStyle(floating).zIndex, 10)
    const floorZ = Number.isNaN(naturalZ) ? -Infinity : naturalZ

    // `size` runs after flip/shift, so `availableHeight` is the room left on the
    // chosen side. Capping to it (with overflow) means a tall panel — a calendar,
    // a long option list — scrolls inside itself on a short (e.g. landscape phone)
    // viewport instead of spilling off-screen. `matchWidth` panels also grow to
    // their trigger's width here. The width is capped to the viewport (less the
    // shift padding on both sides), not to `availableWidth`: `shift` can still
    // slide a panel that fits, but nothing can save one wider than a phone — a
    // long option label would otherwise push it off the edge.
    const middleware = [
        offset(gap),
        flip(),
        shift({ padding: 8 }),
        size({
            padding: 8,
            apply({ availableHeight, rects, elements }) {
                const style = elements.floating.style
                const exact = `${Math.round(rects.reference.width)}px`
                // Each value written once, and only when it changed: every write
                // is a mutation the morph observer below answers with another
                // reposition, so a value written twice per pass (a width cap,
                // then the exact width over it) repositioned for ever.
                const next = {
                    maxHeight: `${Math.round(Math.min(availableHeight, cappedMax))}px`,
                    overflowY: 'auto',
                    maxWidth: sameWidth ? exact : `${Math.round(Math.min(document.documentElement.clientWidth - 16, cappedMaxWidth))}px`,
                    ...(matchWidth ? { minWidth: `${rects.reference.width}px` } : {}),
                    ...(sameWidth ? { width: exact } : {}),
                }

                for (const [key, value] of Object.entries(next)) {
                    if (style[key] !== value) style[key] = value
                }
            },
        }),
    ]

    // The layer this panel must clear, resolved when it opens (see layerAbove).
    let panelZ = null
    // The coordinates last written, so the observer below can tell our own
    // style write from a morph that stripped it.
    let pinned = null

    const reposition = () => {
        // A Livewire morph can detach/replace the trigger; positioning against a
        // node that is no longer in the document collapses to (0,0) and throws the
        // panel into the top-left corner. Wait until both ends are reconnected.
        if (! reference.isConnected || ! floating.isConnected) {
            return
        }

        computePosition(reference, floating, { placement, middleware }).then(({ x, y }) => {
            pinned = { left: `${x}px`, top: `${y}px` }
            Object.assign(floating.style, pinned)
            // Re-assert the layer here, not just on open: a morph strips the whole
            // inline style attribute (it is absent from the server HTML), which
            // would drop the panel back to its `z-50` class and behind its modal.
            if (panelZ !== null) {
                floating.style.zIndex = `${panelZ}`
            }
        })
    }

    let stopAutoUpdate = null
    let observer = null
    let resized = null
    let resizeFrame = 0

    // An element resize repositions in the next frame, not inside the observer.
    // Repositioning writes maxHeight / maxWidth / overflowY onto the panel (the
    // `size` middleware above), and when that changes the panel's own size — a
    // scrollbar appearing, a cap kicking in — the browser has to report the
    // panel again within the same frame. It gives up and fires "ResizeObserver
    // loop completed with undelivered notifications" as a window error, which
    // is what a picked filter option or a growing option list ran into now and
    // then. One frame of delay on a resize is invisible; scrolling and the
    // window resizing still reposition at once through autoUpdate.
    const repositionNextFrame = () => {
        if (resizeFrame) return
        resizeFrame = requestAnimationFrame(() => {
            resizeFrame = 0
            reposition()
        })
    }

    // Below the sheet breakpoint the panel is a CSS bottom sheet (max-sm: classes
    // in the view), so Floating UI must not run — clear any inline positioning it
    // left behind so those classes win.
    const isSheet = () => !! sheetQuery && sheetQuery.matches

    const startFloating = () => {
        if (isSheet()) {
            // A bottom sheet is viewport-pinned by its own `max-sm:` classes, so
            // hand every inline style back — all but the layer: a sheet opened
            // from a stacked modal must still clear it, as its backdrop does
            // (`x-sheet-layer`). On the page itself the class keeps it.
            const resolved = layerAbove(reference)
            Object.assign(floating.style, { position: '', top: '', left: '', maxHeight: '', maxWidth: '', overflowY: '', minWidth: '', width: '' })
            floating.style.zIndex = (resolved !== null && resolved > floorZ) ? `${resolved}` : ''
            panelZ = null

            return
        }

        // Float above any stacking context now that we live on <body>.
        const resolved = layerAbove(reference)
        panelZ = (resolved !== null && resolved > floorZ) ? resolved : null
        Object.assign(floating.style, { position: 'absolute', top: '0', left: '0' })

        if (panelZ !== null) {
            floating.style.zIndex = `${panelZ}`
        }

        stopAutoUpdate = autoUpdate(reference, floating, reposition, { elementResize: false })

        if (typeof ResizeObserver === 'function') {
            resized = new ResizeObserver(repositionNextFrame)
            resized.observe(reference)
            resized.observe(floating)
        }

        // Livewire DOM morphs strip the inline left/top Floating UI writes (they
        // are absent from the server HTML), so any re-render while the panel is
        // open drops it into the top-left corner until the next scroll/resize.
        // Re-pin on every morph that touches the panel, ignoring our own style
        // writes to avoid a loop. A morph that changes nothing BUT the style
        // attribute (a poll tick re-rendering an open modal) is a style-only
        // mutation too — so "ours" means the coordinates we wrote are still there,
        // never merely "only the style changed".
        observer = new MutationObserver((mutations) => {
            const onlyOurStyle = mutations.every(
                (m) => m.target === floating && m.type === 'attributes' && m.attributeName === 'style',
            ) && pinned !== null
                && floating.style.left === pinned.left
                && floating.style.top === pinned.top

            if (! onlyOurStyle) {
                reposition()
            }
        })

        observer.observe(floating, { childList: true, subtree: true, attributes: true })
    }

    const stopFloating = () => {
        if (stopAutoUpdate) {
            stopAutoUpdate()
            stopAutoUpdate = null
        }
        if (observer) {
            observer.disconnect()
            observer = null
        }
        if (resized) {
            resized.disconnect()
            resized = null
        }
        if (resizeFrame) {
            cancelAnimationFrame(resizeFrame)
            resizeFrame = 0
        }
    }

    // Re-evaluate the mode when the viewport crosses the sheet breakpoint.
    const onBreakpointChange = () => {
        stopFloating()
        startFloating()
    }
    sheetQuery?.addEventListener('change', onBreakpointChange)

    startFloating()

    return () => {
        stopFloating()
        sheetQuery?.removeEventListener('change', onBreakpointChange)
    }
}

/**
 * Is `target` inside `container`, following teleports?
 *
 * Every floating panel here is teleported to <body>, so a panel opened from
 * inside another panel becomes a DOM *sibling* of it rather than a descendant.
 * A plain `contains()` outside-check therefore reads a click in the inner panel
 * as "outside" the outer one and closes it — picking an option in a select
 * filter used to shut the whole table Filters panel before the choice applied.
 *
 * Walk the ancestor chain, hopping from a teleported subtree back to the
 * `<template x-teleport>` it was cloned from (Alpine links the clone via
 * `_x_teleportBack`), so containment follows the nesting the author wrote
 * rather than the flattened DOM.
 */
const containsThroughTeleports = (container, target) => {
    if (!container || !target) return false

    let node = target
    while (node) {
        if (node === container) return true
        node = node._x_teleportBack ?? node.parentElement
    }

    return false
}

/**
 * Self-contained dropdown for simple owner menus (ActionGroup, x-wire::dropdown,
 * toolbar buttons). Expects x-ref="trigger" and x-ref="panel" in scope.
 */
const wireDropdown = (config = {}, items = null) => ({
    open: false,
    _cleanup: null,

    // Lazy menu (ActionGroup::lazyMenu()): the item spec is rendered client-side on
    // first open, so the row ships no menu markup. null when the group renders eagerly.
    items,
    _wire: null,

    init() {
        // Remember the host Livewire component id while the trigger is still in its
        // live DOM position — the panel teleports to <body>, where a $wire lookup no
        // longer finds a [wire:id] ancestor. We store the id (a plain string) and
        // resolve the component fresh at click time, NOT the $wire proxy itself:
        // assigning $wire into Alpine reactive state wraps it in a @vue/reactivity
        // proxy that corrupts its methods — `$wire.call` collapses to the native
        // Function.prototype.call and `$wire[method]` reads as undefined, so a lazy
        // menu's actions silently no-op'd (Delete never opened its modal).
        this._wireId = (this.$root ?? this.$el)?.closest('[wire\\:id]')?.getAttribute('wire:id') ?? null
    },

    // Invoke a lazy menu item's action as $wire.call(method, ...args). The method +
    // args are pre-split server-side, so nothing is evaluated from a string
    // (CSP-safe). Resolving through Livewire.find() gives the raw component whose
    // call() is the real Livewire method — mirroring what the eager path's
    // wire:click does server-side.
    runAction(item) {
        if (! item || ! item.method || ! this._wireId) {
            return
        }

        const component = window.Livewire?.find(this._wireId)

        if (component && typeof component.call === 'function') {
            component.call(item.method, ...(item.args || []))
        }
    },

    toggle() {
        this.open ? this.close() : this.show()
    },

    show() {
        this.open = true
        this.$nextTick(() => {
            this._cleanup = floatingAnchor(this.$refs.trigger, this.$refs.panel, config)
        })
    },

    close() {
        this.open = false
        this.stop()
    },

    // Escape, bound on the window (`@keydown.escape.window="dismiss($event)"`).
    // A panel nested inside this one — a select's touch sheet, a picker — takes
    // the key first, on its own element, and says so with preventDefault(); the
    // window hears it afterwards and must leave this panel open, or one Escape
    // shuts both. Focus goes back to the trigger the panel was opened from, so a
    // keyboard user is not left on <body>.
    dismiss(event) {
        if (! this.open || event?.defaultPrevented) {
            return
        }

        event?.preventDefault()
        this.close()
        this.$refs.trigger?.focus({ preventScroll: true })
    },

    stop() {
        if (this._cleanup) {
            this._cleanup()
            this._cleanup = null
        }
    },

    // Alpine calls destroy() when the host element is removed (e.g. a row morph),
    // so the autoUpdate listeners never leak.
    destroy() {
        this.stop()
    },
})

/**
 * A floating panel opened by *pointing* at its trigger rather than clicking it —
 * the collapsed sidebar's tooltip and its submenu popover, and any other surface
 * where hovering has to reveal what a narrow column had no room to draw.
 *
 * Where the panel goes is entirely {@see wireDropdown}'s: same teleport to
 * `<body>`, same Floating UI anchor, same layer resolution. What hover needs on
 * top of that is four things, and none of them can be written as attributes:
 *
 *   - opening is deferred, so a pointer merely *crossing* the trigger on its way
 *     somewhere else never opens anything. Without it, reaching past a collapsed
 *     sidebar for the edge of the page throws a panel over the page every time.
 *   - closing is deferred, so the crossing to the panel has a moment to land —
 *     the panel is teleported, so the pointer travelling from trigger to panel
 *     *leaves the trigger's subtree*, and a bare `mouseleave → close()` shuts the
 *     panel the user is reaching for, every time.
 *   - the panel's own `enter()` **cancels** that pending close.
 *   - `dismiss()` closes and means it. This is the one that is easy to leave out
 *     until Escape appears to do nothing: on a hover surface, closing and handing
 *     focus back to the trigger is closing and immediately reopening.
 *
 * Alpine's `.debounce` modifier can express the delays and cannot express the
 * cancellation — a debounced close still fires after the panel says it was
 * entered — which is why this is a controller and not four attributes.
 *
 * The wait is charged **once per visit to the surface, not once per trigger**:
 * with one panel already open, moving to the next trigger is a deliberate walk
 * along a menu, and re-earning the delay at every row is what makes a menu feel
 * like it is resisting. `openFlyout` also keeps that walk to one open panel,
 * rather than leaving the one behind showing for the length of its close delay.
 *
 * `enter()` takes the condition rather than reading one: whether hover should do
 * anything at all belongs to the surface (the sidebar asks its own rail store),
 * and a controller that reached for that store would only work in a sidebar.
 *
 *     <div x-data="wireFlyout({ placement: 'right-start', offset: 0 })"
 *          x-on:mouseenter="enter($store.wireAdmin?.railed)"
 *          x-on:mouseleave="leave()">
 *         <button x-ref="trigger">…</button>
 *         <template x-teleport="body">
 *             <div x-ref="panel" x-show="open"
 *                  x-on:mouseenter="enter()" x-on:mouseleave="leave()">…</div>
 *         </template>
 *     </div>
 */

/** How long a pointer must rest on a trigger before its panel appears. */
const HOVER_OPEN_DELAY = 220

/** How long a panel outlives the pointer, so the crossing to it can land. */
const HOVER_CLOSE_DELAY = 160

// The one flyout currently showing, across every instance on the page. Two of
// them open at once is not a state any surface wants, and it is the state a
// close delay produces on its own.
let openFlyout = null

const wireFlyout = (config = {}) => {
    const base = wireDropdown(config)
    const openDelay = config.openDelay ?? HOVER_OPEN_DELAY
    const closeDelay = config.closeDelay ?? HOVER_CLOSE_DELAY

    return {
        ...base,

        _hoverTimer: null,

        // Set by dismiss(), cleared only when the pointer or the focus really
        // does go away. See dismiss() for what it is for.
        _dismissed: false,

        /**
         * Point at it. A pending close is cancelled first, which is what makes
         * the trigger→panel crossing survivable; `when` false leaves the panel
         * shut, so the same markup is a flyout in a collapsed menu and inert in
         * an expanded one instead of being written twice.
         */
        enter(when = true) {
            this._cancelHover()

            if (! when || this.open || this._dismissed) {
                return
            }

            // Already inside the surface — the wait was paid on the way in.
            const wait = openFlyout && openFlyout !== this ? 0 : openDelay

            this._hoverTimer = setTimeout(() => {
                this._hoverTimer = null
                this.show()
            }, wait)
        },

        /**
         * Stop pointing at it — after a moment, in case the panel is next.
         *
         * The delay is also where a dismissal is forgiven: reaching the end of
         * it means the pointer (or the focus) genuinely left, rather than
         * crossing to the panel. `enter()` cancels this timer, so coming back
         * inside the window keeps a dismissal standing.
         */
        leave() {
            this._cancelHover()

            this._hoverTimer = setTimeout(() => {
                this._dismissed = false
                this.close()
            }, closeDelay)
        },

        /** Close it, and mean it — Escape, rather than the pointer moving on. */
        dismiss() {
            this._dismissed = true
            this.close()
        },

        // Cancels a pending open as well as a pending close: leaving a trigger
        // during the wait must call the visit off, not merely postpone it.
        _cancelHover() {
            if (this._hoverTimer) {
                clearTimeout(this._hoverTimer)
                this._hoverTimer = null
            }
        },

        show() {
            if (openFlyout && openFlyout !== this) {
                openFlyout.close()
            }

            openFlyout = this
            base.show.call(this)
        },

        // Closing for any other reason — a click, a link being followed — must
        // also drop the pending timer, or it fires into a closed panel and the
        // next open is undone a fifth of a second later.
        close() {
            this._cancelHover()

            if (openFlyout === this) {
                openFlyout = null
            }

            base.close.call(this)
        },

        destroy() {
            this._cancelHover()

            if (openFlyout === this) {
                openFlyout = null
            }

            base.destroy.call(this)
        },
    }
}


/**
 * `x-focus-trap="<openExpression>"` — accessibility for a mobile bottom sheet.
 * While the sheet is open below its breakpoint it behaves like a modal dialog:
 * focus moves inside, Tab cycles within the panel (both directions), the panel
 * is announced with aria-modal, and focus returns to the trigger on close. On
 * desktop (floating panel) it is a no-op, so normal dropdown tabbing is intact.
 */
const FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])'

const registerFocusTrap = (Alpine) => {
    Alpine.directive('focus-trap', (el, { expression }, { evaluateLater, effect, cleanup }) => {
        const getOpen = evaluateLater(expression)
        const isMobile = () => window.matchMedia(`(max-width: ${parseFloat(el.dataset.sheetBp) || 639.98}px)`).matches
        const focusables = () => [...el.querySelectorAll(FOCUSABLE)].filter((n) => n.offsetParent !== null)

        let restoreTo = null
        let onKeydown = null
        let active = false

        const activate = () => {
            if (active || ! isMobile()) return
            active = true
            restoreTo = document.activeElement
            el.setAttribute('aria-modal', 'true')
            const items = focusables()
            ;(items[0] ?? el).focus({ preventScroll: true })

            onKeydown = (e) => {
                if (e.key !== 'Tab') return
                const list = focusables()
                if (list.length === 0) { e.preventDefault(); return }
                const first = list[0]
                const last = list[list.length - 1]
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus() } else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus() }
            }
            el.addEventListener('keydown', onKeydown)
        }

        const deactivate = () => {
            if (! active) return
            active = false
            el.removeAttribute('aria-modal')
            if (onKeydown) { el.removeEventListener('keydown', onKeydown); onKeydown = null }
            // Defer a frame so the restore wins over the browser resetting focus
            // to <body> as x-show hides the (still-focused) panel.
            const target = restoreTo
            restoreTo = null
            if (target && typeof target.focus === 'function') {
                requestAnimationFrame(() => target.focus({ preventScroll: true }))
            }
        }

        effect(() => {
            getOpen((open) => {
                // Wait a frame so x-show has made the panel focusable before we move focus in.
                open ? requestAnimationFrame(activate) : deactivate()
            })
        })

        cleanup(deactivate)
    })
}

/**
 * wireTabs — client-side state for the standalone <x-wire::tabs> tag. Panels
 * self-register their label on init (in DOM order) and the tablist renders a
 * button per registered tab; `active` drives which panel is shown.
 */
const wireTabs = (initial = 0) => ({
    tabs: [],
    active: initial,
    registerTab(label) {
        this.tabs.push(label)

        return this.tabs.length - 1
    },
})

/**
 * wireWizard — client-side state for the standalone <x-wire::wizard> tag. Steps
 * self-register on init; the indicator and Back/Next controls read `current`.
 */
const wireWizard = (initial = 0) => ({
    steps: [],
    current: initial,
    registerStep(label) {
        this.steps.push(label)

        return this.steps.length - 1
    },
    get isFirst() {
        return this.current === 0
    },
    get isLast() {
        return this.current >= this.steps.length - 1
    },
    next() {
        if (! this.isLast) this.current++
    },
    prev() {
        if (! this.isFirst) this.current--
    },
})

/*
 * wireEditableCell — canonical inline-editable table cell.
 *
 * The cell switches its own appearance optimistically and reconciles with the
 * server:
 *
 *  - commit(next): optimistic value → $wire.updateTableCell(key, col, next, ver);
 *    on failure it rolls back to the last server-confirmed value, and on an
 *    optimistic-lock conflict it adopts the server's current value + version.
 *  - while its own write is out the cell is locked — readonly, never disabled,
 *    so it keeps the focus — and nothing else on the page waits for it
 *    (see commit()).
 *  - writes of one record queue behind each other and read their version when
 *    they leave, not when they are made (see editable/lanes.js), so a second
 *    cell of the row is never refused for the first cell's write.
 *  - a MutationObserver on the cell's sync node (data-server-value /
 *    data-record-version — see editable/sync.js) reconciles the cell when a
 *    poll, a modal write or any other re-render changes the row underneath it.
 *
 * recordKey / columnName are read from data-* attributes (never interpolated
 * into this JS), so a primary key containing a quote can't break out. Text-style
 * cells layer save-on-blur/enter, escape-to-revert, dirty tracking and live
 * validation on top via config flags.
 */
// A multiple select's value is a list, and two lists are never `===`: compared
// by reference the cell would read as unsaved forever (and the leave guard would
// stop every navigation) and every render would count as a change from the server.
const sameCellValue = (a, b) => {
    if (Array.isArray(a) && Array.isArray(b)) {
        return a.length === b.length && a.every((v, i) => String(v) === String(b[i]))
    }

    return a === b
}

const wireEditableCell = (config = {}) => ({
    value: config.value,
    serverValue: config.value,
    recordVersion: config.recordVersion ?? '0',
    // Livewire methods the cell commits/validates against. Default to the table
    // host so existing editable columns are unchanged; other surfaces (e.g. an
    // editable infolist) point these at their own host methods with the same
    // (recordKey, name, value, version) contract.
    commitMethod: config.commitMethod ?? 'updateTableCell',
    // The island this cell's writes belong to, or null for a surface that has
    // none (an editable panel entry). See support/island.js: a $wire call from
    // Alpine has no DOM origin, so Livewire cannot work this out for itself.
    //
    // Kept inside a row partial too: where the server answers with the row, it
    // declines the island itself (WithTable::queueRowPartial()), and where it
    // cannot — the write took the row off the page — the island is the answer.
    island: config.island ?? null,
    validateMethod: config.validateMethod ?? 'validateTableCell',
    recordKey: null,
    columnName: null,
    // Livewire component id of the host, used to scope sibling version syncing to
    // cells of the same table row / same panel record (see below).
    componentId: null,
    // A write of this cell is queued or in flight. What a poll and a re-render
    // ask before touching the cell, and what the spinner shows.
    saving: false,
    // The write is on the wire right now — its answer is about to carry the
    // authoritative version, so nothing else may set one meanwhile.
    inFlight: false,
    error: null,
    // Lines the validation message takes (see measureError()); 0 with none up.
    errorLines: 0,
    _errorSize: null,
    success: false,
    focused: false,

    // Declared, not just assigned in init(). Alpine resolves `this` inside a
    // component method to the MERGED scope stack, and its setter writes a name no
    // scope owns yet to the OUTERMOST one — here the table root that wraps every
    // cell. So `this._x = …` in init() did not give each cell its own `_x`; it
    // gave all of them one shared slot on the table, and the last cell to
    // initialise won. Every other cell then held the last cell's sync node,
    // observer and listener: a cell reconciled itself from a different column's
    // value, and destroy() disconnected an observer that was never its own while
    // its real one leaked. Naming them here puts the write back on the component.
    _sync: null,
    _observer: null,
    _onSiblingCommit: null,
    _unguard: null,
    // The write under way and the value it carries, so a refused second commit
    // can still be awaited and a refused change put back (see change()).
    _writing: null,
    _sending: undefined,
    // Pending live-validation timer and the number of the newest check, so an
    // answer for a value already typed over is dropped (see validate()).
    _validateTimer: null,
    _validateSeq: 0,
    // The state markup has been put into this cell (see decorate()), and the
    // cell's root — `$el` is the event target inside a handler-called method.
    _decorated: false,
    _deferredSelect: null,
    _root: null,
    // The input bound by bindInput(), its effect, and the state colours the
    // column's template names (read in decorate()).
    _input: null,
    _inputEffect: null,
    _stateClasses: null,

    get dirty() {
        return ! sameCellValue(this.value, this.serverValue)
    },

    parse(raw) {
        return config.parse ? config.parse(raw) : raw
    },

    /**
     * How many lines the validation message takes, for the row to make room.
     *
     * The message of a table cell lies out of the flow, under the input, so
     * that showing it moves nothing; the row then grows by exactly its height
     * in every cell at once (`tables.partials.cell-error-styles` in wire-table,
     * keyed on the `data-error-lines` this feeds). A count rather than a
     * height, because the row can only be told through a selector, and a
     * selector matches values, not measurements. Capped where the stylesheet
     * stops; a message longer than that runs over what is below it.
     *
     * Measured, not derived from the text: the message wraps inside the input,
     * so the same sentence is one line in a wide column and three in a narrow.
     */
    measureError() {
        const message = this.$refs.error
        if (! this.error || ! message || message.offsetHeight === 0) {
            this.errorLines = 0
            syncErrorRoom(this.$el.closest('tr'), this.$el, 0)

            return
        }

        const line = parseFloat(getComputedStyle(message).lineHeight) || 16
        this.errorLines = Math.max(1, Math.min(6, Math.round(message.offsetHeight / line)))
        // Told now, with the count, rather than after Alpine writes the cell's
        // attribute a tick later (editable/error-room).
        syncErrorRoom(this.$el.closest('tr'), this.$el, this.errorLines)
    },

    /**
     * Keep the count current while the message is up: the column can be
     * resized, toggled or re-rendered under it. Started on the first error,
     * because in init() the message is not a ref yet — a component's init()
     * runs before its children are walked.
     */
    watchErrorSize() {
        if (this._errorSize || ! this.$refs.error || ! window.ResizeObserver) return

        this._errorSize = new ResizeObserver(() => this.measureError())
        this._errorSize.observe(this.$refs.error)
    },

    messages: {},

    /**
     * Put the spinner, the success check and the message into this cell — the
     * first time it needs one of them, never before.
     *
     * A table draws that markup once per column, inside a <template> beside the
     * rows (`data-cell-decor-template`), and leaves an empty slot in each cell
     * (`data-cell-decor`): most cells of a grid are never saved, and drawing
     * the three in every one of them cost a measured 0.6 s of Alpine start-up on
     * a hundred-row page. Called right before `saving`, `success` or `error`
     * becomes true, so the elements are there when their `x-show` first reads it.
     *
     * The filled slot is marked as Livewire marks a `wire:ignore` element, so
     * neither a render nor a row partial puts the server's empty slot back over
     * it — the attribute itself would cost a component lookup per cell at
     * start-up. A cell drawn without a slot (an editable panel entry, a view
     * published before the slot existed) carries its markup inline already.
     */
    decorate() {
        // Whatever the cell is about to show (saving, a tick, an error) is bound
        // inside a deferred combobox too, so that starts here as well.
        this.wakeSelect()
        if (this._decorated) return
        this._decorated = true

        const root = this._root ?? this.$el
        const slot = root.querySelector('[data-cell-decor]')
        if (! slot || slot.firstChild) return

        const id = slot.getAttribute('data-cell-decor')
        const template = root.closest('[wire\\:id]')
            ?.querySelector(`template[data-cell-decor-template="${CSS.escape(id)}"]`)
        if (! template) return

        const classes = (name) => (template.getAttribute(name) ?? '').split(/\s+/).filter(Boolean)
        this._stateClasses = { error: classes('data-error-class'), success: classes('data-success-class') }

        slot.__livewire_ignore = true
        slot.append(template.content.cloneNode(true))

        // Initialised now rather than by Alpine's observer a microtask later:
        // the caller is about to set the state these elements show.
        for (const child of slot.children) window.Alpine.initTree(child)
    },

    /**
     * Bind the text input of a table cell — what `x-model`, `:readonly`,
     * `:aria-busy`, `:class`, `@focus`, `@blur`, `@keydown.enter.prevent`,
     * `@keydown.escape` and `x-ref` did, as native listeners and ONE effect.
     *
     * Nine directives per cell were measured at half a second of Alpine
     * start-up on a hundred-row grid; the listeners and the effect do the same
     * work for a fraction of it. Only for an input marked `data-cell-input`:
     * a view that still says the directives (an editable panel entry, a view
     * published before this) keeps them, and is left to them.
     *
     * Each binding does what its directive did: the value is written to the
     * input only when it differs (the caret stays put while typing), the lock
     * is the `readonly` attribute and `aria-busy="true"`, which goes away when
     * the write ends, and a state's colours are removed before the other
     * state's are added, as Alpine's class object does.
     */
    bindInput(input) {
        this._input = input

        input.addEventListener('input', () => { this.value = input.value })
        input.addEventListener('focus', () => this.onFocus())
        input.addEventListener('blur', () => this.onBlur())
        // A focused number input steps its value under the mouse wheel, so
        // scrolling the grid past the cell the user had clicked into edited it —
        // and the blur after saved it. Let go of it instead: the page scrolls,
        // the value stays.
        if (input.type === 'number') {
            input.addEventListener('wheel', () => {
                if (document.activeElement === input) input.blur()
            }, { passive: true })
        }
        // A cell that starts on the focus that brought the user here (Tab from
        // the previous cell, editable/deferred.js) is bound after that `focus`
        // went by: say so now, or a sync arriving while the user types would be
        // free to replace what they are typing.
        if (document.activeElement === input) this.onFocus()
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault()
                this.onEnter()
            } else if (event.key === 'Escape') {
                this.onEscape()
            }
        })

        this._inputEffect = window.Alpine.effect(() => {
            const next = this.value === null || this.value === undefined ? '' : String(this.value)
            if (input.value !== next) input.value = next

            const saving = !! this.saving
            input.toggleAttribute('readonly', saving)
            if (saving) input.setAttribute('aria-busy', 'true')
            else input.removeAttribute('aria-busy')

            const states = this._stateClasses
            if (! states) return

            const on = [], off = []
            ;(this.error ? on : off).push(...states.error)
            ;(this.success ? on : off).push(...states.success)
            input.classList.remove(...off.filter((c) => ! on.includes(c)))
            input.classList.add(...on)
        })
    },

    /**
     * Start the combobox a select cell drew with `x-ignore`: on the first press
     * or focus, or when the cell has something to show (saving, an error). A
     * grid draws a combobox in every select cell and the user opens a handful,
     * so starting them all with the page was most of a row's start-up work.
     *
     * Once started, the combobox is the cell's to draw: the label follows
     * `value`, which the sync node keeps current, so the morph is told to leave
     * it alone — it would otherwise put `x-ignore` back from the server's copy.
     * Until then the morph keeps the label the server wrote up to date.
     */
    wakeSelect() {
        const el = this._deferredSelect
        if (! el || el._wireWoken || ! window.Alpine) return
        el._wireWoken = true
        window.Alpine.mutateDom(() => el.removeAttribute('x-ignore'))
        delete el._x_ignore
        el.__livewire_ignore = true
        window.Alpine.initTree(el)
    },

    init() {
        // Read record identity + messages from data-* on the root here, where $el
        // is reliably the x-data element (inside event-triggered methods $el can be
        // the event target instead).
        this._root = this.$el
        // What `wire:ignore.self` on the root used to say, said as the property
        // Livewire's morph and the row-partial applier both read. As an attribute
        // it was a Livewire directive, and every element carrying one costs
        // Livewire a walk back over each ancestor's earlier siblings at start-up
        // to find its component — per cell, over every row above it: half a
        // second on a 104-row editable grid. The cell is keyed by its `id` for
        // the same reason; both morphs fall back to it when no `wire:key` is set.
        this.$el.__livewire_ignore_self = true
        const input = this.$el.querySelector('input[data-cell-input]')
        if (input) this.bindInput(input)
        const deferred = this.$el.querySelector('[data-select-deferred]')
        if (deferred) {
            this._deferredSelect = deferred
            const wake = () => this.wakeSelect()
            // Capture, so the combobox's own handlers are bound before the event
            // reaches them. `click` and `keydown` as well as a press and a focus:
            // a click made from code (`trigger.click()`, a shortcut acting on the
            // row) brings neither of the first two.
            for (const type of ['pointerdown', 'focusin', 'click', 'keydown']) {
                deferred.addEventListener(type, wake, { once: true, capture: true })
            }
        }
        this.recordKey = this.$el.dataset.recordKey
        this.columnName = this.$el.dataset.columnName

        // Off the DOM, not off `this.messages` — reading the property back into
        // itself left all three undefined, so a save that failed without a server
        // reply (offline, a 500) set `error` to undefined and the cell reported
        // nothing at all: the value rolled back with no explanation.
        //
        // The nearest element carrying them: a panel entry says them itself, a
        // table says them once on its wrapper for every cell in it. Falls back to
        // English rather than to undefined for a view that says them nowhere (a
        // table view published before they moved there).
        const said = this.$el.closest('[data-msg-error]')?.dataset ?? {}
        this.messages = {
            error: said.msgError ?? 'Error',
            saveFailed: said.msgSaveFailed ?? 'Save failed',
            invalid: said.msgInvalid ?? 'Invalid',
        }

        // Each check is a request to the host, and requests of one component
        // queue behind each other — so a check is never sent for a value that
        // is already being written (the write validates it anyway), and one
        // still waiting is cancelled the moment a write starts (commit()).
        this.$watch('error', () => this.$nextTick(() => {
            this.watchErrorSize()
            this.measureError()
        }))

        if (config.liveValidation) {
            this.$watch('value', () => {
                clearTimeout(this._validateTimer)
                this._validateTimer = setTimeout(() => {
                    if (this.dirty && ! this.saving) this.validate()
                }, config.debounce ?? 500)
            })
        }

        // The channel the server keeps current: a child node, because this root
        // is ignored by the morph and Livewire therefore stops refreshing its
        // own attributes after the first render. See editable/sync.js.
        this._sync = syncNodeOf(this.$el)

        // A cell that started late (editable/deferred.js) may have been written
        // while it slept — a fill moves only its sync node — so it starts from
        // the node rather than from the x-data the page was drawn with.
        if (this._sync) {
            const held = this.parse(this._sync.dataset.serverValue)

            if (! sameCellValue(held, this.serverValue)) {
                this.value = held
                this.serverValue = held
            }

            if (this._sync.dataset.recordVersion) this.recordVersion = this._sync.dataset.recordVersion
        }

        const observer = new MutationObserver((mutations) => {
            for (const m of mutations) {
                if (m.attributeName === 'data-server-value' || m.attributeName === 'data-record-version') {
                    const next = this.parse(this._sync.dataset.serverValue)
                    if (! sameCellValue(next, this.serverValue)) {
                        this.syncFromServer(next, this._sync.dataset.recordVersion)

                        continue
                    }

                    // The value is what we already hold, but the record moved —
                    // somebody wrote another column of this row, or we did from a
                    // modal. Adopt the version anyway, or our next write goes out
                    // with a stale one and is refused as somebody else's edit.
                    //
                    // Not while a write of ours is in flight: that response is
                    // about to hand back the authoritative version, and this
                    // render was generated before our write landed.
                    if (! this.inFlight) {
                        this.setRecordVersion(this._sync.dataset.recordVersion)
                    }
                }
            }
        })
        observer.observe(this._sync, { attributes: true, attributeFilter: ['data-server-value', 'data-record-version'] })
        this._observer = observer

        // Sibling version sync. Every editable cell captures the record's
        // optimistic-lock version at render time. When one cell commits, the host
        // skips re-rendering (to preserve Alpine state), so sibling cells bound to
        // the SAME record keep a now-stale version and would falsely conflict on
        // their next write — invisible in tables (one record per row) but the
        // common case for a panel (many fields of one record). On a successful
        // commit we broadcast the new version; siblings of the same host component
        // and record adopt it. A genuine external change still never dispatches
        // this event, so real cross-client conflicts are still caught.
        //
        // Adopted even by a cell the user is typing into, and by one whose own
        // write is queued: the version moved because of the user's own write
        // to another column, which changes nothing about this cell's value —
        // and the queued write is exactly the one that must leave with it.
        // Only a write already on the wire is left alone; its answer brings
        // the version after it.
        this.componentId = this.$el.closest('[wire\\:id]')?.getAttribute('wire:id') ?? null
        this._onSiblingCommit = (e) => {
            const d = e.detail || {}
            if (d.componentId !== this.componentId) return
            if (String(d.recordKey) !== String(this.recordKey)) return
            if (d.column === this.columnName) return   // that was us
            if (this.inFlight) return
            this.setRecordVersion(d.version)
        }
        window.addEventListener('wire-editable-committed', this._onSiblingCommit)

        // Leaving the page while this cell still has something to write — see
        // editable/leave-guard.js.
        this._unguard = guardCell(this, this.$el)
    },

    destroy() {
        if (this._inputEffect) window.Alpine.release(this._inputEffect)
        this._errorSize?.disconnect()
        this._observer?.disconnect()
        window.removeEventListener('wire-editable-committed', this._onSiblingCommit)
        this._unguard?.()
    },

    /**
     * The one place a new optimistic-lock version is adopted: this cell's own
     * commit, the conflict branch of it, a sibling cell's broadcast, and the
     * server→client attribute channel all come through here.
     *
     * State ONLY — it deliberately does not write `data-record-version` back.
     * The sync node belongs to the server: it says what the last render knew,
     * and the component says what has happened since. Whoever needs the live
     * version asks the component first (see `versionOf()` in editable/sync.js).
     *
     * Writing the attribute here looks like the tidier fix and is a trap: that
     * node is the one the MutationObserver above watches. Touching
     * `data-record-version` alone wakes it with `data-server-value` still on the
     * previous render's value, and the cell "syncs" itself back to it — the edit
     * reaches the database and vanishes off the screen a moment later. Keeping
     * the pair honest means writing BOTH or neither, which is exactly what the
     * fill handle's applyValue()/applyVersion() do.
     */
    setRecordVersion(version) {
        if (! version) return

        this.recordVersion = version
    },

    syncFromServer(next, version) {
        if (this.saving) return                 // never stomp an in-flight save
        if (this.focused && this.dirty) return  // nor a field the user is editing
        this.value = next
        this.serverValue = next
        this.setRecordVersion(version)
        this.error = null
    },

    onFocus() {
        this.focused = true
    },
    onBlur() {
        this.focused = false
        if (config.saveOnBlur && this.dirty) this.save()
    },
    onEnter() {
        if (config.saveOnEnter && this.dirty) this.save()
    },
    onEscape() {
        // Nothing to revert while a write is out: the cell is only readonly and
        // keeps the focus, so Escape still lands here. Putting serverValue back
        // would show the old value over the one being saved (the answer updates
        // serverValue alone, and syncFromServer() waits for the save), and leave
        // the cell dirty, so the next blur or Enter would write the old one back.
        if (this.saving) return

        this.value = this.serverValue
        this.error = null
        ;(this._input ?? this.$refs.input)?.blur()
    },

    save() {
        if (this.dirty) this.commit(this.value)
    },

    /**
     * Write `next`. The cell is locked until the write has settled.
     *
     * Locked, not disabled: the views make the control `readonly` (a select, a
     * toggle and a checkbox refuse the change instead) while `saving` is true.
     * A disabled control drops the focus — after Enter the next keystroke and
     * the next Tab went nowhere — and a readonly one keeps it, so the user stays
     * where they were and the cell simply does not take input until the server
     * has answered. Nothing else on the page waits for it: other cells stay
     * editable, and a second cell of the same row queues its write behind this
     * one (see write()).
     *
     * A commit asked for while one is out is refused here too, which is what
     * a forged or scripted call would otherwise slip past the views with.
     */
    commit(next) {
        if (this.saving) return this._writing ?? Promise.resolve()

        this._sending = next
        this.value = next                       // optimistic
        this.error = null
        clearTimeout(this._validateTimer)
        this._validateSeq++                     // an answer still out is stale now
        this.decorate()
        this.saving = true

        this._writing = this.write(next).finally(() => {
            this.saving = false
            this._writing = null
        })

        return this._writing
    },

    /**
     * A select, toggle or checkbox changed. Commits, unless the cell's write is
     * still out — then the change is put back.
     *
     * Those controls have no `readonly`, and `disabled` would take the focus
     * away, so the lock is enforced here instead: the control the user touched
     * shows the value being written again, which is also what the server will
     * hold once it answers.
     */
    change(next, event = null) {
        if (! this.saving) return this.commit(next)

        this.value = this._sending
        const target = event?.target
        if (target?.type === 'checkbox') target.checked = !! this._sending
        else if (target && 'value' in target) target.value = this._sending ?? ''

        return this._writing ?? Promise.resolve()
    },

    /**
     * Where this cell's row is drawn on the page, for a write answered by that
     * row alone (`rowPartials()`): the server redraws the row where it stands,
     * not where the new value would sort it — its stripe, the grid's tab stop
     * and its ARIA row index are counted from it. Read when the write leaves,
     * from the row's own anchor, and only from the row this cell's record owns:
     * a sub-row's cell sits inside its parent's row. Nothing on a surface with
     * no such row, so a host whose method takes four arguments gets four.
     */
    drawnAt() {
        const row = (this._root ?? this.$el).closest('tr[data-row-index]')

        return row && row.dataset.rowKey === this.recordKey ? [Number(row.dataset.rowIndex)] : []
    },

    /**
     * One write, queued behind the record's other writes. True when it landed.
     *
     * The version is read inside the lane — when the write actually leaves —
     * because the write before it may have moved it. See editable/lanes.js.
     */
    async write(next) {
        let r
        try {
            r = await runInLane(laneKey(this.componentId, this.recordKey), async () => {
                this.inFlight = true
                try {
                    return await targeting(this.$wire, this.island)[this.commitMethod](
                        this.recordKey,
                        this.columnName,
                        next,
                        this.recordVersion,
                        ...this.drawnAt(),
                    )
                } finally {
                    this.inFlight = false
                }
            })
        } catch (e) {
            this.value = this.serverValue       // rollback
            this.decorate()
            this.error = this.messages.saveFailed

            return false
        }

        if (r?.success === false) {
            this.value = this.serverValue       // rollback to last confirmed
            this.decorate()
            this.error = r.message || r.errors?.[0] || this.messages.error
            if (r?.conflict) {                  // someone else won the race
                this.value = this.parse(r.currentValue)
                this.serverValue = this.value
                this.setRecordVersion(r.currentVersion)
            }

            return false
        }

        this.serverValue = next
        this.setRecordVersion(r?.version)
        this.decorate()
        this.success = true
        setTimeout(() => { this.success = false }, 1500)
        // Tell sibling cells of the same record their optimistic-lock
        // version just advanced, so the next field edited on the same
        // record does not falsely conflict.
        if (r?.version) {
            window.dispatchEvent(new CustomEvent('wire-editable-committed', {
                detail: {
                    componentId: this.componentId,
                    recordKey: this.recordKey,
                    column: this.columnName,
                    version: r.version,
                },
            }))
        }

        return true
    },

    async validate() {
        const seq = ++this._validateSeq
        const checked = this.value
        try {
            const r = await this.$wire[this.validateMethod](
                this.recordKey,
                this.columnName,
                checked,
            )
            // Typed over, or a write started meanwhile: this answer is about a
            // value nobody is looking at any more.
            if (seq !== this._validateSeq || this.saving || this.value !== checked) return
            const error = (r && !r.valid) ? (r.errors?.[0] || this.messages.invalid) : null
            if (error) this.decorate()
            this.error = error
        } catch (e) {}
    },
})

/**
 * Right-click context menu for a table row. Unlike wireDropdown (anchored to a
 * trigger via Floating UI), this pins a teleported, `position: fixed` panel at
 * the pointer coordinates and clamps it inside the viewport. Opened from a
 * `@contextmenu.prevent="openAt($event)"` on the row; closes on outside click,
 * Escape, or scroll.
 */
// Module-level handle to the single open context menu, so opening one (or
// right-clicking another row) always closes any other first.
let openContextMenu = null

const wireContextMenu = () => ({
    open: false,
    x: 0,
    y: 0,

    openAt(event) {
        if (openContextMenu && openContextMenu !== this) openContextMenu.close()
        openContextMenu = this
        this.x = event.clientX
        this.y = event.clientY
        this.open = true
        this.$nextTick(() => this.place())
    },

    // Position the panel at the cursor, nudged back inside the viewport so it is
    // never clipped at the right/bottom edge.
    place() {
        const panel = this.$refs.panel
        if (! panel) return
        const pad = 8
        const { width, height } = panel.getBoundingClientRect()
        let x = this.x
        let y = this.y
        if (x + width + pad > window.innerWidth) x = window.innerWidth - width - pad
        if (y + height + pad > window.innerHeight) y = window.innerHeight - height - pad
        panel.style.left = `${Math.max(pad, x)}px`
        panel.style.top = `${Math.max(pad, y)}px`
    },

    close() {
        this.open = false
        if (openContextMenu === this) openContextMenu = null
    },
})

// ─── Self-registration ──────────────────────────────────────────
// `alpine:init` fires exactly once per document, so a bundle that only listens
// for it registers nothing when it arrives after a `wire:navigate` — the event
// has already fired and never fires again. Register straight away when Alpine
// is already running; keep the listener for the first, cold load. Data, magics
// and directives all share the one-shot problem, so all of them live in here.
//
// The `registered` guard is load-bearing: the same src can be emitted twice
// (a per-surface partial plus the layout tag), and the browser will run it
// twice.
let registered = false

const registerWireCoreDropdown = () => {
    if (registered || ! window.Alpine) return
    registered = true

    // $float(reference, panel, config) → cleanup. For components that own their
    // open-state and want Floating UI positioning on a teleported panel.
    window.Alpine.magic('float', () => floatingAnchor)

    // $clickedInside($event) → true when the event came from inside this element
    // *or* from a panel nested in it through a teleport. Guards `@click.outside`
    // on any panel that can host another floating panel — and its twin,
    // `@contextmenu.outside`: a right click fires no `click`, so without it a
    // panel stays open under the row menu the right click opens.
    //     @click.outside="$clickedInside($event) || close()"
    //     @contextmenu.outside="$clickedInside($event) || close()"
    window.Alpine.magic('clickedInside', (el) => (event) => containsThroughTeleports(el, event?.target))

    window.Alpine.data('wireDropdown', wireDropdown)
    window.Alpine.data('wireFlyout', wireFlyout)
    window.Alpine.data('wireContextMenu', wireContextMenu)
    window.Alpine.data('wireTabs', wireTabs)
    window.Alpine.data('wireWizard', wireWizard)
    window.Alpine.data('wireEditableCell', wireEditableCell)
    // The searchable-select combobox is core's because seven surfaces across
    // forms and table include `wire-core::partials.searchable-select`.
    window.Alpine.data('wireSearchableSelect', wireSearchableSelect)
    // <x-wire::record-preview>: the device switcher and the reload after a save.
    window.Alpine.data('wireRecordPreview', wireRecordPreview)
    registerSheetGesture(window.Alpine)
    registerDeferredCells()
    registerErrorRoom()
    registerSheetLayer(window.Alpine)
    registerFocusTrap(window.Alpine)
    registerScrollLock(window.Alpine)
    // Every page loads this bundle, so the one guard over every component lives here.
    registerDeadMorphGuard(window.Alpine)
    // Alpine's own cancelled-transition rejection, caught a tick too late.
    registerCancelledTransitionGuard(window)
}

if (window.Alpine) {
    // Alpine already started (e.g. the script loaded after a Livewire navigation).
    registerWireCoreDropdown()
} else {
    document.addEventListener('alpine:init', registerWireCoreDropdown)
}
