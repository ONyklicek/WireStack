/**
 * The application's own TipTap extensions, as the browser half of
 * `RichContentExtensions::allowNode()` / `allowMark()`.
 *
 * The server can be told that a `nexusLink` node is allowed; the editor in the
 * browser cannot be told the same thing from PHP, because a TipTap node is code
 * (its schema, its parseHTML, its renderHTML). An editor that does not know a
 * node drops it while parsing — and the next save stores the document without
 * it. This registry is where an application hands that code over:
 *
 *     window.WireTiptapExtensions.register('nexusLink', ({ Node, mergeAttributes }) =>
 *         Node.create({ name: 'nexusLink', ... }))
 *
 * The factory is handed the editor's own `@tiptap/core` (Node, Mark, Extension,
 * mergeAttributes) so the application bundles no second copy of it — two
 * ProseMirror cores on one page do not recognise each other's schema objects.
 *
 * Order does not matter. An application script may run before the editor bundle
 * (it then finds no registry and writes an array the registry adopts), after it,
 * or — on a `wire:navigate` visit or a cached Back — well after the editor's
 * `x-data` has initialised. The editor therefore never reads this once: it asks
 * for the names its field declared and waits for them (`whenRegistered`).
 *
 * Registered unconditionally, at module evaluation, never inside `alpine:init`:
 * a bundle that arrives with a navigated page would otherwise register nothing.
 */

const MARKER = Symbol.for('wire.tiptap.extensions')

export function installExtensionRegistry(target = window) {
    const existing = target.WireTiptapExtensions

    if (existing && existing[MARKER] === true) return existing

    const entries = new Map()
    const listeners = new Set()

    const registry = {
        [MARKER]: true,

        /**
         * @param {string} name      The name a field declares in ->extensions().
         * @param {Function} factory ({ Node, Mark, Extension, mergeAttributes, config }) => extension | extension[]
         * @param {{ command?: Function, isActive?: Function }} options  What a toolbar button named after it runs.
         */
        register(name, factory, options = {}) {
            if (typeof name !== 'string' || name === '') {
                throw new TypeError('WireTiptapExtensions.register(): the name must be a non-empty string.')
            }

            if (typeof factory !== 'function') {
                throw new TypeError(`WireTiptapExtensions.register('${name}'): the factory must be a function.`)
            }

            entries.set(name, {
                factory,
                command: typeof options.command === 'function' ? options.command : null,
                isActive: typeof options.isActive === 'function' ? options.isActive : null,
            })

            listeners.forEach((listener) => listener())

            return registry
        },

        /** The array form an application may have used before this bundle ran. */
        push(...items) {
            for (const item of items) registry.register(...item)

            return entries.size
        },

        has(name) {
            return entries.has(name)
        },

        get(name) {
            return entries.get(name) ?? null
        },

        names() {
            return [...entries.keys()]
        },

        /**
         * Resolve once every name is registered, or when the time is up — with
         * the names still missing, so the caller decides what an absent
         * extension means (the editor locks itself; see tiptap-editor.js).
         */
        whenRegistered(names, timeout = 5000) {
            const missing = () => names.filter((name) => ! entries.has(name))

            if (missing().length === 0) return Promise.resolve([])

            return new Promise((resolve) => {
                let timer = null

                const listener = () => {
                    if (missing().length > 0) return

                    finish()
                }

                const finish = () => {
                    listeners.delete(listener)
                    clearTimeout(timer)
                    resolve(missing())
                }

                listeners.add(listener)
                timer = setTimeout(finish, timeout)
            })
        },
    }

    // An application that ran first wrote `(window.WireTiptapExtensions ??= []).push([...])`.
    if (Array.isArray(existing)) {
        for (const item of existing) {
            try {
                registry.register(...item)
            } catch (error) {
                console.error(error)
            }
        }
    }

    target.WireTiptapExtensions = registry

    return registry
}

/**
 * Build the declared extensions for one editor.
 *
 * A factory that throws is reported and counted as missing, exactly like one
 * that never arrived: either way the editor does not know the node, and must
 * not be allowed to save without it.
 *
 * @returns {{ extensions: object[], missing: string[] }}
 */
export function buildDeclaredExtensions(registry, names, core, config) {
    const extensions = []
    const missing = []

    for (const name of names) {
        const entry = registry.get(name)

        if (! entry) {
            missing.push(name)
            continue
        }

        try {
            const built = entry.factory({ ...core, config })
            const list = (Array.isArray(built) ? built : [built]).filter(Boolean)

            if (list.length === 0) throw new Error(`WireTiptapExtensions: the factory for '${name}' returned no extension.`)

            extensions.push(...list)
        } catch (error) {
            console.error(error)
            missing.push(name)
        }
    }

    return { extensions, missing }
}

/**
 * Node and mark types a stored JSON document uses that this editor's schema
 * does not have. TipTap would drop each of them while parsing.
 */
export function unknownTypes(doc, schema) {
    const unknown = new Set()

    const walk = (node) => {
        if (! node || typeof node !== 'object') return

        if (typeof node.type === 'string' && ! schema.nodes[node.type]) unknown.add(node.type)

        for (const mark of Array.isArray(node.marks) ? node.marks : []) {
            if (typeof mark?.type === 'string' && ! schema.marks[mark.type]) unknown.add(mark.type)
        }

        for (const child of Array.isArray(node.content) ? node.content : []) walk(child)
    }

    walk(doc)

    return [...unknown]
}
