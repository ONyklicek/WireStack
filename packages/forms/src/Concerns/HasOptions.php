<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Closure;
use Illuminate\Validation\Rule;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithReadPass;
use NyonCode\WireCore\Foundation\Support\EnumResolver;
use NyonCode\WireCore\Foundation\Support\ReadPass;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Contracts\ProvidesImplicitValidationRules;
use NyonCode\WireForms\Support\OptionGroups;
use NyonCode\WireForms\Support\OptionKey;
use NyonCode\WireForms\Validation\Rules\OfferedOption;

/**
 * Canonical option-list support for choice fields (Select, Radio, CheckboxList).
 *
 * Owners may pass a literal `[value => label]` array, a {@see Closure} that
 * returns one, or — Filament-style — the class-string of a backed/unit enum
 * (`->options(Status::class)`). Enum class-strings expand to a `[value => label]`
 * map through the canonical {@see EnumResolver::options()} owner, using each
 * case's `HasLabel` label when available.
 *
 * The trait also owns what a choice field accepts back: only a value it offers
 * ({@see implicitValidationRules()}), never one it renders disabled
 * ({@see disabledOptions()}), unless the owner says otherwise
 * ({@see allowAnyValue()}).
 *
 * @phpstan-require-extends Field
 */
trait HasOptions
{
    use InteractsWithReadPass;

    /** @var array<string|int, string|array<string|int, string>>|string|Closure */
    protected array|string|Closure $options = [];

    /** @var array<string|int>|Closure */
    protected array|Closure $disabledOptionValues = [];

    protected bool $allowsAnyValue = false;

    /**
     * Set the selectable options as a value => label map, a closure, or an enum class-string.
     *
     * An entry whose value is itself a map is a group: its key is the heading
     * and its entries the options under it (`['Invoices' => ['invoices.view' =>
     * 'View']]`). The field offers and validates grouped options exactly like
     * flat ones; the views that have room draw the headings.
     *
     * @param  array<string|int, string|array<string|int, string>>|class-string|Closure  $options
     */
    public function options(array|string|Closure $options): static
    {
        $this->options = $options;
        $this->forgetForReadPass('options');

        return $this;
    }

    /**
     * Render specific options as non-selectable — and refuse them on submit,
     * unless the record already holds one.
     *
     * @param  array<string|int>|Closure  $values  Option keys that should be rendered as disabled.
     */
    public function disabledOptions(array|Closure $values): static
    {
        $this->disabledOptionValues = $values;
        $this->forgetForReadPass('disabled_options');

        return $this;
    }

    /**
     * Accept any submitted value, not only one the field offers.
     *
     * The opt-out from the implicit membership rule — for a field whose
     * options are a suggestion rather than a closed list.
     */
    public function allowAnyValue(bool $condition = true): static
    {
        $this->allowsAnyValue = $condition;

        return $this;
    }

    /**
     * Every option as one `value => label` map, groups opened up.
     *
     * @return array<string|int, string>
     */
    public function getOptions(): array
    {
        return OptionGroups::flatten($this->getOptionTree());
    }

    /**
     * The options in the sections they render in: each group under its
     * heading, a run of ungrouped options under `null`.
     *
     * @return list<array{label: string|null, options: array<string|int, string>}>
     */
    public function getOptionSections(): array
    {
        return OptionGroups::sections($this->getOptionTree());
    }

    /**
     * The heading each grouped option sits under; an ungrouped option is absent.
     *
     * @return array<string|int, string>
     */
    public function getOptionGroupHeadings(): array
    {
        return OptionGroups::headings($this->getOptionTree());
    }

    /**
     * The options as declared, groups and all.
     *
     * @return array<string|int, string|array<string|int, string>>
     */
    protected function getOptionTree(): array
    {
        $options = EnumResolver::normalizeOptions($this->evaluatedOptions());

        return is_array($options) ? $options : [];
    }

    /**
     * The options as given, a closure called.
     *
     * One render asks for them more than once — the list, then its group
     * headings — and one validation more than once again: whether the set is
     * known up front, then the keys it allows, then each value it checks. All
     * of those read the same state, so within one {@see ReadPass} the closure
     * is called once; a closure that reads `$get` is called again in the next
     * pass, after the state it reads may have changed.
     */
    private function evaluatedOptions(): mixed
    {
        if (! $this->options instanceof Closure) {
            return $this->options;
        }

        return $this->rememberForReadPass('options', fn (): mixed => $this->evaluate($this->options));
    }

    /**
     * @return array<int, string|int>
     */
    public function getDisabledOptionValues(): array
    {
        // A list is read as it is; only a closure is worth keeping, and it is
        // asked once per option checked.
        if (! $this->disabledOptionValues instanceof Closure) {
            return $this->disabledOptionValuesFrom($this->disabledOptionValues);
        }

        return $this->rememberForReadPass(
            'disabled_options',
            fn (): array => $this->disabledOptionValuesFrom($this->evaluate($this->disabledOptionValues)),
        );
    }

    /** @return array<int, string|int> */
    private function disabledOptionValuesFrom(mixed $values): array
    {
        $values = EnumResolver::scalarDeep($values);

        return is_array($values) ? array_values($values) : [];
    }

    /** Whether the option keyed `$value` renders disabled. */
    public function isOptionDisabled(mixed $value): bool
    {
        $key = OptionKey::of($value);

        return $key !== null && isset(OptionKey::set($this->getDisabledOptionValues())[$key]);
    }

    /**
     * Whether the field offers `$value` — the question its membership rule
     * asks, for an endpoint that takes a value from the browser and must not
     * act on one the field never offered.
     */
    public function offersOption(mixed $value): bool
    {
        return $this->offersOptionValue($value);
    }

    /** Whether the field takes any value, see {@see allowAnyValue()}. */
    public function allowsAnyValue(): bool
    {
        return $this->allowsAnyValue;
    }

    /**
     * Implicit membership constraint (Filament-style): the value must be one
     * the field offers. Satisfies {@see ProvidesImplicitValidationRules}; an
     * owner rule of its own (`in:`, `Rule::in()`, `Rule::enum()`) replaces it.
     *
     * A literal or enum option list becomes `Rule::in()`. Anything the list
     * cannot say up front — options from a closure, evaluated at validation
     * time with the same state a render sees, a value outside the list the
     * field legitimately takes, a disabled option — becomes an
     * {@see OfferedOption} rule that asks the field itself.
     *
     * An optional field is paired with `nullable`, because clearing the canonical combobox
     * writes `null` (not `''`) and Laravel fails a bare `in:` on null — an owner who never
     * asked for the constraint must not have to hand-patch it back to optional.
     *
     * @return array<int, mixed>
     */
    public function implicitValidationRules(): array
    {
        // A list field's membership rule is mounted per item ({@see itemValidationRules()}),
        // and Laravel expands `field.*` to nothing for a scalar: the field's own key has
        // to say it holds a list, or a forged single value is stored in its place.
        if ($this->getStateType() === 'array') {
            return $this->isRequired() ? ['array'] : ['nullable', 'array'];
        }

        $rule = $this->optionMembershipRule();

        if ($rule === null) {
            return [];
        }

        return $this->isRequired() ? [$rule] : ['nullable', $rule];
    }

    /**
     * The item half of {@see implicitValidationRules()}: a list field (a
     * multiple select, a checkbox list) holds an array, which one rule on the
     * field's own key cannot describe — so each item gets it, mounted by the
     * resolver at `field.*`.
     *
     * @return array<int, mixed>
     */
    public function itemValidationRules(): array
    {
        if ($this->getStateType() !== 'array') {
            return [];
        }

        $rule = $this->optionMembershipRule();

        return $rule === null ? [] : [$rule];
    }

    /**
     * The one membership rule, for a single value or for each item.
     *
     * None when the owner allowed any value, or when a literal list offers
     * nothing at all — a field with no options has nothing to hold a value to.
     */
    protected function optionMembershipRule(): mixed
    {
        if ($this->allowsAnyValue) {
            return null;
        }

        if ($this->hasKnownOptions() && ! $this->acceptsValuesOutsideOptions() && $this->getDisabledOptionValues() === []) {
            $keys = $this->allowedOptionKeys();

            return $keys === [] ? null : Rule::in($keys);
        }

        return $this->offeredOptionRule();
    }

    /** The rule that asks {@see offersOptionValue()} at validation time. */
    protected function offeredOptionRule(): OfferedOption
    {
        return new OfferedOption(fn (mixed $value): bool => $this->offersOptionValue($value));
    }

    /**
     * Whether the field offers `$value`: the record already holds it, or it
     * is listed and not disabled. A field that takes values beyond its list
     * widens this.
     */
    protected function offersOptionValue(mixed $value): bool
    {
        $key = OptionKey::of($value);

        if ($key === null) {
            return false;
        }

        if ($this->holdsStoredOptionValue($key)) {
            return true;
        }

        return ! $this->isOptionDisabled($key) && $this->isListedOptionKey($key);
    }

    /** Whether `$key` is one of the field's options. */
    protected function isListedOptionKey(string $key): bool
    {
        return isset(OptionKey::set($this->allowedOptionKeys())[$key]);
    }

    /**
     * Whether the edited record already holds `$key` in this field's column.
     *
     * Keeping a saved value writes nothing new, so it passes even once the
     * option is disabled or gone from the list — an edit form must not fail
     * on a field the user never touched. Read from the record's own attributes
     * only, never through a relation.
     */
    protected function holdsStoredOptionValue(string $key): bool
    {
        $record = $this->getRecord();
        $name = $this->getName();

        if ($record === null || ! $record->exists || ! array_key_exists($name, $record->getAttributes())) {
            return false;
        }

        $stored = EnumResolver::scalarDeep($record->getAttribute($name));

        return isset(OptionKey::set(is_array($stored) ? $stored : [$stored])[$key]);
    }

    /**
     * Whether the valid value set is known up front: literal options or an
     * enum class. Options from a closure are checked too, but by asking the
     * field at validation time ({@see offersOptionValue()}).
     */
    protected function hasKnownOptions(): bool
    {
        return is_array($this->options) || EnumResolver::isEnumClass($this->evaluatedOptions());
    }

    /**
     * Every value the field offers.
     *
     * @return array<int, string|int>
     */
    protected function allowedOptionKeys(): array
    {
        return array_keys($this->getOptions());
    }

    /**
     * Whether a value outside the declared options is legitimate — a choice
     * field that searches the server or creates options says so, and widens
     * {@see offersOptionValue()} to cover those values.
     */
    protected function acceptsValuesOutsideOptions(): bool
    {
        return false;
    }
}
