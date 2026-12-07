/*
 * Runs the shared combobox controller (resources/js/select/controller.js) in
 * Node, without a browser, and prints what each pick and clear did as JSON.
 *
 *   node select-controller.mjs <path to controller.js>
 *
 * The source imports its siblings without an extension, as esbuild allows and
 * Node does not, so the imports are pointed at the files before it loads. Only
 * `window.Alpine.evaluate` is stood in: it reads back what the enclosing
 * component holds, which is all a hand-off asks of Alpine.
 */
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const file = process.argv[2]
const source = readFileSync(file, 'utf8').replace(
    /from '(\.[^']+)'/g,
    (_, path) => `from '${pathToFileURL(resolve(dirname(file), path + '.js')).href}'`,
)
const { default: wireSearchableSelect } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'))

// What the enclosing component holds; a cell's commit writes it.
let held = null
globalThis.window = { Alpine: { evaluate: () => held } }

const scenarios = {
    // A form Select bound to a Livewire property: `$wire.entangle()`, no commit key.
    entangled: { config: {}, multiple: false },
    // An Alpine parent holds the state and gives no hand-off.
    'parent without commit': { config: { commit: null, stateKey: 'value' }, multiple: false },
    // A multiple select hands nothing on per pick, with or without a commit.
    'entangled multiple': { config: {}, multiple: true },
    // An editable table cell: it owns the value and decides whether a pick stands.
    cell: { config: { stateKey: 'value' }, multiple: false, cell: true },
    // A cell that refuses the change keeps the value it had.
    'refusing cell': { config: { stateKey: 'value' }, multiple: false, cell: true, refuse: true },
}

const report = {}

for (const [name, scenario] of Object.entries(scenarios)) {
    const handed = []
    const config = { ...scenario.config }
    held = scenario.refuse ? 'b' : null
    if (scenario.cell) {
        config.commit = (value) => {
            handed.push(value)
            if (! scenario.refuse) held = value
        }
    }

    const select = wireSearchableSelect(config)
    select.multiple = scenario.multiple
    select.seed([['a', 'A'], ['b', 'B']])
    select.selected = scenario.multiple ? [] : held

    const steps = []
    for (const [step, run] of [['pick', () => select.select('a')], ['clear', () => select.clear()]]) {
        try {
            run()
            steps.push({ step, error: null, selected: select.selected })
        } catch (error) {
            steps.push({ step, error: String(error), selected: select.selected })
        }
    }

    report[name] = { steps, handed }
}

process.stdout.write(JSON.stringify(report))
