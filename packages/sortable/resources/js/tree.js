/**
 * wireSortableTree — the drag and keyboard controller behind a tree
 * (`wire-sortable::tree.tree`, hosted by WithTree).
 *
 * The tree is one flat list, a node per `<li>` with its depth, so a single
 * SortableJS instance moves a node up and down; how far it is dragged sideways
 * decides its level, the way a menu editor indents. On a drop the controller
 * works out the new parent and the position among that parent's children from
 * the rows around the drop, and sends them; the server checks the move
 * (loops, depth, a tree that changed since) and renders the tree again. It is
 * the server's render that is kept, never the browser's guess: a refused move
 * comes back in its old place.
 *
 * The keyboard follows the ARIA tree pattern — one tab stop, the arrows move
 * the focus, Left/Right close and open — and Shift with an arrow moves the
 * focused node one step, worked out on the server from the whole tree.
 */

import Sortable from 'sortablejs';

// One pair of morph hooks for the page, however many trees there are. Same
// shape and the same reasons as wireSortable's: Livewire.hook() has no off
// switch, and Alpine calls destroy() with a proxy, so the controllers are
// keyed by their root element.
const controllers = new Map();
let morphGuardsInstalled = false;

const eachController = (run) => {
    controllers.forEach((controller, root) => {
        if (!root.isConnected) {
            controllers.delete(root);
            return;
        }

        run(controller);
    });
};

const installMorphGuards = () => {
    if (morphGuardsInstalled || !window.Livewire) return;

    morphGuardsInstalled = true;

    window.Livewire.hook('morph.updating', ({ el, skip }) => {
        eachController((controller) => controller.onMorphUpdating(el, skip));
    });

    window.Livewire.hook('morph.updated', ({ el }) => {
        eachController((controller) => controller.onMorphUpdated(el));
    });
};

const STEPS = { ArrowUp: 'up', ArrowDown: 'down', ArrowRight: 'indent', ArrowLeft: 'outdent' };

export function wireSortableTree(config = {}) {
    return {
        sortable: null,
        isDragging: false,
        drag: null,
        activeKey: null,
        restoreFocus: false,
        settleQueued: false,
        config: {
            reorderable: config.reorderable ?? true,
            maxDepth: config.maxDepth ?? null,
            animation: config.animation ?? 150,
        },

        init() {
            controllers.set(this.$root, this);
            installMorphGuards();

            this._onKeydown = (event) => this.onKeydown(event);
            this._onFocusIn = (event) => this.onFocusIn(event);
            this._onPointerMove = (event) => this.onPointerMove(event);
            this.$root.addEventListener('keydown', this._onKeydown);
            this.$root.addEventListener('focusin', this._onFocusIn);

            this.setup();
        },

        list() {
            return this.$root.querySelector('[data-tree-list]');
        },

        /** The rows on screen, in order — a dragged node's hidden children are not among them. */
        rows() {
            const list = this.list();
            if (!list) return [];

            return Array.from(list.children).filter((el) => el.matches('li[data-tree-node]') && !el.hidden);
        },

        row(key) {
            return this.rows().find((el) => el.dataset.key === key) ?? null;
        },

        depthOf(el) {
            return Number(el.dataset.depth);
        },

        /** Bind SortableJS to the list, once per list element: a morph keeps the <ul>, so it keeps the instance. */
        setup() {
            const list = this.list();

            if (!this.config.reorderable || !list) return;
            if (this.sortable && this.sortable.el === list) return;

            this.sortable?.destroy();
            this.sortable = Sortable.create(list, {
                handle: '[data-tree-handle]',
                draggable: '>li[data-tree-node]',
                animation: this.config.animation,
                easing: 'cubic-bezier(0.25, 1, 0.5, 1)',
                forceFallback: true,
                fallbackOnBody: true,
                fallbackTolerance: 3,
                ghostClass: 'wire-tree-ghost',
                chosenClass: 'wire-tree-chosen',
                fallbackClass: 'wire-tree-fallback',
                scrollSensitivity: 80,
                onStart: (evt) => this.onDragStart(evt),
                onChange: () => this.project(),
                onEnd: (evt) => this.onDragEnd(evt),
            });
        },

        onDragStart(evt) {
            const item = evt.item;
            const depth = this.depthOf(item);
            const hidden = [];

            // A node is dragged with its children: hide them, and put them
            // back under it on the drop.
            for (let next = item.nextElementSibling; next && next.matches('li[data-tree-node]') && this.depthOf(next) > depth; next = next.nextElementSibling) {
                hidden.push(next);
            }

            hidden.forEach((el) => { el.hidden = true; });

            const x = evt.originalEvent?.clientX ?? null;

            this.drag = { item, key: item.dataset.key, depth, hidden, startX: x, x, projected: depth, valid: true };
            this.isDragging = true;
            document.addEventListener('pointermove', this._onPointerMove);
            document.addEventListener('mousemove', this._onPointerMove);
            document.addEventListener('touchmove', this._onPointerMove, { passive: true });
            document.body.classList.add('wire-sortable-active');
        },

        onPointerMove(event) {
            if (!this.drag) return;

            const x = event.touches?.[0]?.clientX ?? event.clientX;
            if (x === undefined) return;

            if (this.drag.startX === null) this.drag.startX = x;
            this.drag.x = x;
            this.project();
        },

        /** One level of indentation in pixels — what a sideways drag has to cover to change level. */
        indent() {
            const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;

            return rem * 1.5;
        },

        /**
         * The level the dragged node would take where it is now: as far in as
         * the pointer has moved, but never deeper than one below the row above
         * it, never shallower than the row below it, and never so deep that its
         * own children pass `maxDepth`.
         */
        project() {
            if (!this.drag) return;

            const { item } = this.drag;
            const rows = this.rows();
            const index = rows.indexOf(item);
            const prev = rows[index - 1];
            const next = rows[index + 1];

            let max = prev ? this.depthOf(prev) + 1 : 0;
            const min = next ? this.depthOf(next) : 0;

            if (this.config.maxDepth !== null) {
                max = Math.min(max, this.config.maxDepth - 1 - Number(item.dataset.height));
            }

            const moved = this.drag.startX === null ? 0 : Math.round((this.drag.x - this.drag.startX) / this.indent());
            const wanted = this.drag.depth + moved;

            this.drag.valid = min <= max;
            this.drag.projected = Math.max(min, Math.min(max, wanted));

            item.style.setProperty('--wire-tree-depth', String(this.drag.valid ? this.drag.projected : this.drag.depth));
            item.classList.toggle('wire-tree-invalid', !this.drag.valid);
        },

        onDragEnd(evt) {
            document.removeEventListener('pointermove', this._onPointerMove);
            document.removeEventListener('mousemove', this._onPointerMove);
            document.removeEventListener('touchmove', this._onPointerMove);
            document.body.classList.remove('wire-sortable-active');

            if (!this.drag) return;

            this.project();

            const drag = this.drag;
            this.drag = null;
            this.isDragging = false;

            // The children go back under their node, in the order they had.
            let anchor = drag.item;
            drag.hidden.forEach((el) => {
                anchor.after(el);
                el.hidden = false;
                anchor = el;
            });

            this.keepWithinMorphMarkers();
            drag.item.classList.remove('wire-tree-invalid');

            const target = drag.valid ? this.dropTarget(drag.item, drag.projected) : null;
            const unchanged = target
                && target.parent === drag.item.dataset.parent
                && target.position === Number(drag.item.getAttribute('aria-posinset')) - 1;

            if (unchanged) {
                drag.item.style.setProperty('--wire-tree-depth', String(drag.depth));
                return;
            }

            this.activeKey = drag.key;
            this.restoreFocus = drag.item.contains(document.activeElement) || document.activeElement === drag.item;

            if (!target) {
                // Nowhere it may go: the server's render puts it back.
                this.$wire.$refresh();
                return;
            }

            this.$wire.moveTreeNode(drag.key, target.parent, target.position, drag.item.dataset.parent);
        },

        /**
         * The parent and position a node at `depth` takes where it now sits:
         * the nearest row above one level up is the parent, and the rows at
         * the same level between the two are the siblings before it. Walking
         * up a depth-first list a level drops by at most one per row, so the
         * first row above that is shallower is exactly one level up.
         */
        dropTarget(item, depth) {
            const rows = this.rows();
            let position = 0;

            for (let i = rows.indexOf(item) - 1; i >= 0; i--) {
                const rowDepth = this.depthOf(rows[i]);

                if (rowDepth === depth) position++;

                if (rowDepth < depth) return { parent: rows[i].dataset.key, position };
            }

            return { parent: '', position };
        },

        /**
         * SortableJS appends a node dropped at the very end after Livewire's
         * closing morph marker of the loop, where the next morph would not
         * find it. Put the marker back after the last node — the same repair
         * Livewire makes for its own wire:sort.
         */
        keepWithinMorphMarkers() {
            const list = this.list();
            if (!list) return;

            const end = Array.from(list.childNodes).find((node) => node.nodeType === Node.COMMENT_NODE && node.textContent.trim() === '[if ENDBLOCK]><![endif]');
            const last = list.lastElementChild;

            if (end && last && (end.compareDocumentPosition(last) & Node.DOCUMENT_POSITION_FOLLOWING)) {
                list.appendChild(end);
            }
        },

        onKeydown(event) {
            const item = event.target.closest?.('li[data-tree-node]');
            if (!item || event.target !== item || this.isDragging) return;
            if (event.altKey || event.ctrlKey || event.metaKey) return;

            const key = item.dataset.key;

            if (event.shiftKey) {
                const step = STEPS[event.key];
                if (!step || !this.config.reorderable) return;

                event.preventDefault();
                this.activeKey = key;
                this.restoreFocus = true;
                this.$wire.moveTreeNodeBy(key, step, item.dataset.parent);

                return;
            }

            const rows = this.rows();
            const index = rows.indexOf(item);
            const expanded = item.getAttribute('aria-expanded');

            const go = (target) => {
                event.preventDefault();
                if (target) this.focusRow(target);
            };

            switch (event.key) {
                case 'ArrowDown': return go(rows[index + 1]);
                case 'ArrowUp': return go(rows[index - 1]);
                case 'Home': return go(rows[0]);
                case 'End': return go(rows[rows.length - 1]);
                case 'ArrowRight':
                    if (expanded === 'false') return this.toggle(event, key);
                    return go(expanded === 'true' ? rows[index + 1] : null);
                case 'ArrowLeft':
                    if (expanded === 'true') return this.toggle(event, key);
                    return go(item.dataset.parent ? this.row(item.dataset.parent) : null);
                case 'Enter': {
                    const link = item.querySelector('a[href]');
                    if (link) {
                        event.preventDefault();
                        link.click();
                    }
                    return;
                }
                default:
            }
        },

        toggle(event, key) {
            event.preventDefault();
            this.activeKey = key;
            this.restoreFocus = true;
            this.$wire.toggleTreeNode(key);
        },

        /** Roving tab stop: the focused node is the one Tab comes back to. */
        focusRow(row) {
            this.rows().forEach((el) => el.setAttribute('tabindex', el === row ? '0' : '-1'));
            this.activeKey = row.dataset.key;
            row.focus();
        },

        onFocusIn(event) {
            const item = event.target.closest?.('li[data-tree-node]');
            if (!item || this.isDragging) return;

            this.activeKey = item.dataset.key;
            this.rows().forEach((el) => el.setAttribute('tabindex', el === item ? '0' : '-1'));
        },

        /** Mid-drag the list holds an order the server has not seen yet: no morph lands on it. */
        onMorphUpdating(el, skip) {
            if (this.isDragging && this.$root.contains(el)) skip();
        },

        /**
         * After a render: bind the list again if the morph replaced it, give
         * the tab stop back to the node that had it — the server draws it on
         * the first — and put the focus back on a node that moved or opened,
         * since moving a focused element blurs it. Coalesced, because the hook
         * fires once per patched element.
         */
        onMorphUpdated(el) {
            if (this.isDragging || !this.$root.contains(el) || this.settleQueued) return;

            this.settleQueued = true;
            queueMicrotask(() => {
                this.settleQueued = false;
                this.settle();
            });
        },

        settle() {
            this.setup();

            const row = this.activeKey ? this.row(this.activeKey) : null;
            if (!row) return;

            this.rows().forEach((el) => el.setAttribute('tabindex', el === row ? '0' : '-1'));

            // Only where the focus was lost — to the body, or still in the
            // tree — never taken from something the user has moved on to.
            const active = document.activeElement;

            if (this.restoreFocus && (!active || active === document.body || this.$root.contains(active))) {
                row.focus();
            }

            this.restoreFocus = false;
        },

        destroy() {
            controllers.delete(this.$root);
            this.$root.removeEventListener('keydown', this._onKeydown);
            this.$root.removeEventListener('focusin', this._onFocusIn);
            document.removeEventListener('pointermove', this._onPointerMove);
            this.sortable?.destroy();
            this.sortable = null;
        },
    };
}
