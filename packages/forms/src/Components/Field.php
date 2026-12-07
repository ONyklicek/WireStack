<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Components;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Traits\Macroable;
use NyonCode\WireCore\Foundation\Components\Component;
use NyonCode\WireCore\Foundation\Concerns\CanBeDehydrated;
use NyonCode\WireCore\Foundation\Concerns\CanBeLive;
use NyonCode\WireCore\Foundation\Concerns\CanBeReadOnly;
use NyonCode\WireCore\Foundation\Concerns\FormatsStateUsing;
use NyonCode\WireCore\Foundation\Concerns\HasAfterStateUpdated;
use NyonCode\WireCore\Foundation\Concerns\HasDebounce;
use NyonCode\WireCore\Foundation\Concerns\HasPlaceholder;
use NyonCode\WireCore\Foundation\Concerns\HasPrefixAndSuffix;
use NyonCode\WireCore\Foundation\Concerns\HasTooltip;
use NyonCode\WireCore\Foundation\Contracts\CanBeDehydrated as CanBeDehydratedContract;
use NyonCode\WireCore\Foundation\Contracts\HasFieldActions;
use NyonCode\WireCore\Foundation\Contracts\HasStateAccessors;
use NyonCode\WireCore\Foundation\Contracts\HasStateUpdatedCallback;
use NyonCode\WireForms\Concerns\BelongsToRecord;
use NyonCode\WireForms\Concerns\CanBeAutofocused;
use NyonCode\WireForms\Concerns\DispatchesStateUpdates;
use NyonCode\WireForms\Concerns\HasFormValidation;
use NyonCode\WireForms\Concerns\InteractsWithFormState;
use NyonCode\WireForms\Contracts\HasValidation;
use NyonCode\WireForms\Support\StateAccess;

/**
 * Base class for all wire-forms input field components.
 *
 * Extends core Component with validation, live bindings, prefix/suffix,
 * placeholder, read-only, autofocus, and the two owner-facing state hooks that
 * bracket a save: {@see FormatsStateUsing} on the way in from the record and
 * {@see CanBeDehydrated} on the way back out to it.
 */
abstract class Field extends Component implements CanBeDehydratedContract, HasFieldActions, HasStateAccessors, HasStateUpdatedCallback, HasValidation
{
    use BelongsToRecord;
    use CanBeAutofocused;
    use CanBeDehydrated {
        dehydrated as private declareDehydrated;
    }
    use CanBeLive;
    use CanBeReadOnly;
    use FormatsStateUsing;
    use HasAfterStateUpdated;
    use HasDebounce;
    use HasFormValidation;
    use HasPlaceholder;
    use HasPrefixAndSuffix;
    use HasTooltip;
    use InteractsWithFormState;

    /**
     * Macroable, for the reason `Table` and `BaseAction` already are: an
     * application or a package adds vocabulary to a class it does not own,
     * applied where the component is built. ADR 0030 named this as the missing
     * half of the extension story — the second-best path was absent everywhere
     * the first one was.
     */
    use Macroable;

    /**
     * Default debounce for live text fields (ms) — prevents DOM morph from
     * overwriting a partially-typed value when a Livewire response arrives
     * mid-keystroke.
     */
    protected int $defaultLiveDebounce = 250;

    /** Whether the owner called {@see dehydrated()} rather than leaving the default. */
    protected bool $dehydratedExplicitly = false;

    /**
     * Whether this field's value is written to the record on save.
     *
     * Saying so explicitly is also what lets a disabled or read-only field be
     * written at all: without it, the value of a field the user could not edit
     * is never taken from the browser (see {@see StateAccess}).
     */
    public function dehydrated(bool|\Closure $condition = true): static
    {
        $this->dehydratedExplicitly = true;

        return $this->declareDehydrated($condition);
    }

    /** Whether {@see dehydrated()} was called on this field. */
    public function isDehydratedExplicitly(): bool
    {
        return $this->dehydratedExplicitly;
    }

    /**
     * Register a reactive callback that runs after this field's value changes.
     *
     * Overrides the canonical {@see HasAfterStateUpdated::afterStateUpdated()} to
     * auto-enable live() — without a server roundtrip the hook could never fire.
     */
    public function afterStateUpdated(?\Closure $callback): static
    {
        if ($callback !== null) {
            $this->live();
        }

        $this->afterStateUpdated = $callback;

        return $this;
    }

    /**
     * Validate this field on every change during the reactive roundtrip.
     *
     * Enables live() so the server sees each change, and marks the field so the
     * host validates just this field and refreshes its error bag entry (see
     * {@see DispatchesStateUpdates}).
     */
    public function validateLive(bool $condition = true): static
    {
        $this->validatesLive = $condition;

        if ($condition) {
            $this->live();
        }

        return $this;
    }

    /**
     * Validate this field when it loses focus, rather than on every keystroke.
     */
    public function validateOnBlur(bool $condition = true): static
    {
        $this->validatesLive = $condition;

        if ($condition) {
            $this->liveOnBlur();
        }

        return $this;
    }

    /**
     * A reactive field debounces by default, so `live()` does not mean a commit
     * per keystroke. The modifier itself is composed by `HasDebounce` in core.
     */
    protected function defaultLiveDebounce(): ?int
    {
        return $this->defaultLiveDebounce;
    }

    /**
     * A field validates against the record the form runtime handed it, so
     * `unique()` can exclude the row an edit form is editing.
     */
    protected function validationRecord(): ?Model
    {
        return $this->getRecord();
    }

    /**
     * Return the StateHydrator type hint for this field.
     *
     * Used when hydrating incoming state so raw request values are cast
     * to the correct PHP type before being stored in the StateContainer.
     */
    public function getStateType(): string
    {
        return 'string';
    }

    /**
     * The type-correct empty value this field's state key holds before any
     * value is filled.
     *
     * This is the structural seed the form applies to every field up front so a
     * key always exists in Livewire state. Array fields (CheckboxList, Tags,
     * KeyValue, multi-select…) MUST start as `[]` — a missing or null key makes
     * Livewire collapse grouped array inputs into a single shared value. It is
     * derived from {@see getStateType()} so each field declares its blank shape
     * in one place; override only when a field needs a different empty than its
     * cast implies.
     */
    public function getBlankState(): mixed
    {
        return match ($this->getStateType()) {
            'array' => [],
            'bool', 'boolean' => false,
            default => null,
        };
    }
}
