<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Panels\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Core\Support\Deprecation;
use NyonCode\WireCore\Foundation\Contracts\DehydratesState;
use NyonCode\WireCore\Foundation\Support\RecordVersion;
use NyonCode\WireCore\Foundation\View\CellSync;
use NyonCode\WireCore\Infolists\Components\Entry;
use NyonCode\WireCore\Panels\Concerns\WithEditablePanel;
use ReflectionMethod;

/**
 * Base class for panel entries that write back to the bound record.
 *
 * Editable entries are the write-side counterpart to read-only infolist
 * {@see Entry}s (which they extend, so both mix freely in one panel schema):
 * they render an inline control (switch, checkbox, select, text input) that
 * commits directly to the Eloquent record through the shared `wireEditableCell`
 * Alpine engine and the host {@see WithEditablePanel}
 * trait — the same optimistic-UI + optimistic-lock contract as editable table
 * columns, so both surfaces share one write path.
 *
 * Being an {@see EditableEntry} is the server-side write whitelist: the host
 * only accepts a write for an entry that is declared editable in the schema, so
 * a read-only entry name (or any arbitrary attribute) can never be persisted.
 *
 * Editing requires a Model-bound record (it needs a primary key and, for
 * optimistic locking, an `updated_at` version). When bound to a plain array the
 * control renders disabled.
 *
 * @phpstan-consistent-constructor
 */
abstract class EditableEntry extends Entry implements DehydratesState
{
    /** Client-facing control type consumed by the entry view / Alpine engine. */
    protected string $editableType = 'text';

    protected bool|Closure $disabled = false;

    /** @var array<int, mixed>|Closure */
    protected array|Closure $rules = [];

    // permission() / getPermission() are HasAuthorization's: an entry the user
    // may not see is one a request may not write either.

    protected ?Closure $saveUsing = null;

    protected ?Closure $afterStateUpdated = null;

    public function getEditableType(): string
    {
        return $this->editableType;
    }

    /** Disable inline editing; a Closure receives ($state, $record) per row. */
    public function disabled(bool|Closure $disabled = true): static
    {
        $this->disabled = $disabled;

        return $this;
    }

    /**
     * Whether the control is disabled for the currently bound record. A Closure
     * receives ($state, $record) via the shared entry evaluator.
     */
    public function isDisabled(): bool
    {
        return (bool) $this->evaluateForState($this->disabled);
    }

    /**
     * Server-side edit guard consulted by the host before a write.
     *
     * The client-side disabled state is only cosmetic (a forged request could
     * still reach the host), so a per-record disabled entry must be rejected
     * here too. The same goes for visibility: an entry the panel does not draw
     * for this record is not one a request may write. The record is rebound
     * first so a Closure visible()/disabled() rule sees the freshly locked record.
     */
    public function canEdit(Model $record): bool
    {
        $this->record($record);

        return $this->isVisible() && ! $this->isDisabled();
    }

    /**
     * Validation rules applied before the value is persisted (an array, or a
     * Closure returning one).
     *
     * @param  array<int, mixed>|Closure  $rules
     */
    public function rules(array|Closure $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * @return array<int, mixed>
     */
    public function getEditableRules(): array
    {
        return (array) $this->evaluate($this->rules);
    }

    /**
     * Persist the value with a custom callback instead of a direct attribute
     * write. Receives ($record, $value, $entry).
     */
    public function saveUsing(Closure $callback): static
    {
        $this->saveUsing = $callback;

        return $this;
    }

    public function getSaveCallback(): ?Closure
    {
        return $this->saveUsing;
    }

    /**
     * Run a side effect after a successful write. Receives ($record, $value).
     */
    public function afterStateUpdated(Closure $callback): static
    {
        $this->afterStateUpdated = $callback;

        return $this;
    }

    public function getAfterStateUpdatedCallback(): ?Closure
    {
        return $this->afterStateUpdated;
    }

    /**
     * The value to persist, from the raw client value — the canonical
     * {@see DehydratesState} seam every editable surface shares.
     *
     * An entry class that still overrides the older {@see formatForSave()} keeps
     * working: its override answers, with a deprecation notice.
     */
    public function dehydrateState(mixed $state, ?Model $record = null): mixed
    {
        if ((new ReflectionMethod($this, 'formatForSave'))->getDeclaringClass()->getName() !== self::class) {
            Deprecation::method('EditableEntry::formatForSave', 'EditableEntry::dehydrateState', '3.0');

            return $this->formatForSave($state);
        }

        return $this->castStateForSave($state);
    }

    /**
     * Normalize the raw client value before it is persisted.
     *
     * @deprecated since 2.11, use dehydrateState() instead; removed in 3.0.
     */
    public function formatForSave(mixed $value): mixed
    {
        Deprecation::method('EditableEntry::formatForSave', 'EditableEntry::dehydrateState', '3.0');

        return $this->castStateForSave($value);
    }

    /** The control's own cast of a client value (a switch casts to a boolean). */
    protected function castStateForSave(mixed $state): mixed
    {
        return $state;
    }

    /**
     * The Model this entry writes to, or null when bound to a plain array.
     */
    public function getRecordModel(): ?Model
    {
        return $this->record instanceof Model ? $this->record : null;
    }

    public function getRecordKey(): ?string
    {
        $model = $this->getRecordModel();

        return $model !== null ? (string) $model->getKey() : null;
    }

    /**
     * Whether the entry can render an editable control (needs a Model record).
     */
    public function isEditable(): bool
    {
        return $this->getRecordModel() !== null;
    }

    /**
     * Optimistic-lock version for the bound record (updated_at timestamp, or '0'
     * when the model is not timestamped / not a model).
     *
     * Delegates to the canonical {@see RecordVersion} owner so a model that names
     * its timestamp column something other than `updated_at` (via `const
     * UPDATED_AT`) is still guarded — reading the literal attribute here returned
     * '0' for such models, silently bypassing the lock on the load→first-edit
     * window (the server side already resolves it via getUpdatedAtColumn()).
     */
    public function getRecordVersion(): string
    {
        $model = $this->getRecordModel();

        return $model !== null ? (app(RecordVersion::class)->stamp($model) ?? '0') : '0';
    }

    /**
     * The entry's server→client sync node, ready to echo inside its control.
     *
     * `$serverValue` is the serialised form the partial renders — '1'/'0' for a
     * toggle, the string for everything else — because that is what the cell's
     * `parse()` reads back. Built through the canonical {@see CellSync} owner, so
     * every editable surface agrees on where that channel lives and what it
     * carries; see that class for why it is not on the control's root element.
     */
    public function getSyncHtml(string $serverValue): string
    {
        return app(CellSync::class)->node($serverValue, $this->getRecordVersion());
    }
}
