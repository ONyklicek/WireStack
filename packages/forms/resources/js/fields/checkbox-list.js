import { searchMatcher } from '../../../../core/resources/js/support/search'

/**
 * CheckboxList's controller: the search box, the two bulk toggles, and the chips
 * that say what is currently chosen.
 *
 * Selecting everything writes the option values straight to the field's state
 * rather than clicking N boxes — one Livewire update instead of one per option,
 * which is what keeps "select all" usable on a long list.
 *
 * **The bulk toggles act on what the search left.** They used to act on every
 * option regardless, on the grounds that the values come from PHP and the
 * browser should never derive them from the DOM — which is still true, and is
 * why `matching` filters the PHP list rather than reading the rendered rows. But
 * the behaviour that grew out of it was wrong: filtering a permission list to
 * `invoices` and pressing "Select all" granted every permission in the system,
 * and pressing "Deselect all" revoked them. A control that acts outside what it
 * is pointed at is the oldest way a bulk action becomes an accident.
 *
 * So both toggles work against the matches, and both leave the rest of the
 * selection alone: select adds, deselect removes. With no search typed the
 * matches *are* every option, so an unfiltered list behaves exactly as it did —
 * one code path, no special case.
 *
 * `state` is entangled and comes in from the x-data expression, because
 * `@entangle` compiles to an Alpine magic and magics are in scope only there.
 * The chips read it rather than the checkboxes: the DOM only holds the options
 * near the scroll position and, with a search typed, only the matches — so
 * counting ticked boxes would under-report exactly when the chips are worth
 * having.
 */
const wireCheckboxList = (config = {}) => ({
    statePath: config.statePath ?? '',
    // Strings throughout: a ticked checkbox writes its `value` attribute, which
    // is a string, while a PHP key that looks like a number arrives as one. Mixed,
    // `[1, 2].includes('1')` is false — the chips and the bulk toggles lost
    // every option keyed by a number.
    values: (config.values ?? []).map(String),
    labels: config.labels ?? {},
    // What the search reads per option: label, description and group heading.
    // Absent on a list that is not searchable, and then the label alone.
    terms: config.terms ?? {},
    // Options rendered disabled: the bulk toggles leave them as they are, the
    // same way a click cannot change them. The server refuses them anyway.
    disabled: (config.disabled ?? []).map(String),
    // Absent unless the chips were asked for; the getter treats that as nothing
    // selected rather than reaching for a binding that was never made.
    state: config.state ?? null,

    search: '',
    _matcherTerm: null,
    _matcher: null,

    /**
     * The chosen options, in the order the list offers them.
     *
     * Not in the order they were ticked: a chip row that reshuffles itself as
     * somebody works down a list is harder to read than the list it summarises.
     */
    get selected() {
        const chosen = Array.isArray(this.state) ? this.state.map(String) : []

        return this.values
            .filter((value) => chosen.includes(value))
            .map((value) => ({ value, label: this.labels[value] ?? value }))
    },

    /** Take one off, from the chip rather than from the row it belongs to. */
    remove(value) {
        if (! Array.isArray(this.state)) return

        this.state = this.state.filter((selected) => String(selected) !== String(value))
    },

    /**
     * The option values the current search leaves standing.
     *
     * Matched by {@link shows}, the same rule the rows filter themselves by —
     * two rules would drift, and the one in Blade is the one nobody can test.
     * With nothing typed this is every option that is not disabled.
     */
    get matching() {
        const toggleable = this.values.filter((value) => ! this.disabled.includes(value))

        if (this.search.trim() === '') return toggleable

        return toggleable.filter((value) => this.shows(value))
    },

    /**
     * Whether the option keyed `value` survives the search: every word typed,
     * found in its label, its description or its group's heading.
     */
    shows(value) {
        return this.matches(this.terms[value] ?? this.labels[value] ?? value)
    },

    /** Whether any of a group's options survives the search. */
    showsAny(values) {
        return values.some((value) => this.shows(value))
    },

    /**
     * Whether a text survives the search — every word typed, in any order,
     * ignoring case and accents (`support/search.js`, the rule every list in
     * the stack filters by).
     *
     * The rows and the group headings ask this through {@link shows}, once per
     * option per keystroke, so the term is folded once and the matcher kept
     * until it changes.
     */
    matches(label) {
        if (this._matcherTerm !== this.search) {
            this._matcherTerm = this.search
            this._matcher = searchMatcher(this.search)
        }

        return this._matcher(label)
    },

    /**
     * Whether any of a group's labels survives the search.
     *
     * Kept for a published view written against it; the shipped one asks
     * {@link showsAny} with the option keys.
     */
    matchesAny(labels) {
        return labels.some((label) => this.matches(label))
    },

    /** What is selected right now, whether or not the chips entangled it. */
    current() {
        const selected = this.$wire.get(this.statePath)

        return Array.isArray(selected) ? selected.map(String) : []
    },

    /** Add the matches, keeping whatever is selected outside the filter. */
    selectAll() {
        const matching = this.matching
        const current = this.current()

        // Filtered from `values` rather than concatenated, so the stored order
        // is the order the options were declared in however they were added.
        this.$wire.set(
            this.statePath,
            this.values.filter((value) => current.includes(value) || matching.includes(value))
        )
    },

    /** Take the matches off, and only them. */
    deselectAll() {
        const matching = this.matching

        this.$wire.set(this.statePath, this.current().filter((value) => ! matching.includes(value)))
    },
})

export default wireCheckboxList
