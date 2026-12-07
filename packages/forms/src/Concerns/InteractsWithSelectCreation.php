<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Livewire\Attributes\Locked;
use Livewire\Component;
use NyonCode\WireCore\Core\State\StateContainer;
use NyonCode\WireCore\Foundation\Components\Component as FieldComponent;
use NyonCode\WireCore\Foundation\Schema\Wizard;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Forms\Form;

/**
 * Livewire endpoints backing {@see Select::createOptionForm()} and
 * {@see Select::editOptionForm()} — creating a new option or editing the selected
 * one from a modal form.
 *
 * A single option modal is open at a time per kind: {@see $mountedCreateOptionSelect}
 * / {@see $mountedEditOptionSelect} hold the state path of the Select whose modal is
 * showing, and their forms bind to the {@see $createOptionFormData} /
 * {@see $editOptionFormData} bags. The Select is re-resolved from the live form
 * definition on every round trip (its closures cannot be serialised), reusing the
 * field-action resolver.
 *
 * @phpstan-require-extends Component
 */
trait InteractsWithSelectCreation
{
    /** State path of the Select whose create-option modal is currently open. */
    public ?string $mountedCreateOptionSelect = null;

    /** @var array<string, mixed> Bound state for the create-option modal form. */
    public array $createOptionFormData = [];

    /** State path of the Select whose edit-option modal is currently open. */
    public ?string $mountedEditOptionSelect = null;

    /** @var array<string, mixed> Bound state for the edit-option modal form. */
    public array $editOptionFormData = [];

    /**
     * The values each Select's create-option modal made on this host, keyed by
     * state path. A created option is valid on submit even when the option
     * list does not carry it — and only the server says which ones those are,
     * so the browser may read this and never write it.
     *
     * @var array<string, array<int, string|int>>
     */
    #[Locked]
    public array $createdSelectOptions = [];

    /**
     * Open the create-option modal for the Select bound to the given state path.
     */
    public function mountCreateOption(string $statePath): void
    {
        if ($this->isOptionFormStatePath($statePath)) {
            return;
        }

        $field = $this->resolveEditableFieldForAction($statePath);

        if (! $field instanceof Select || ! $field->hasCreateOptionForm()) {
            return;
        }

        // Seed like an action form does: every field at its ->default() or a
        // type-correct blank. An empty bag leaves a defaulted Select showing
        // nothing and a required field with a default failing on submit.
        $this->createOptionFormData = $field->getCreateOptionForm($this)?->getInitialState() ?? [];
        $this->mountedCreateOptionSelect = $statePath;
    }

    /**
     * Validate and persist the mounted Select's new option, select it, and close.
     */
    public function createSelectOption(): void
    {
        $statePath = $this->mountedCreateOptionSelect;

        if ($statePath === null) {
            return;
        }

        $field = $this->resolveEditableFieldForAction($statePath);

        if (! $field instanceof Select || ! $field->hasCreateOptionForm()) {
            $this->unmountCreateOption();

            return;
        }

        $form = $field->getCreateOptionForm($this);

        if ($form === null) {
            $this->unmountCreateOption();

            return;
        }

        // Throws ValidationException on failure, leaving the modal open with errors.
        $form->validate();

        // Only what the option form declares and the user could edit: its state
        // is the browser's, and a key it never asked for would otherwise be
        // mass-assigned into the new record.
        $value = Select::normalizeOptionValue($field->createOption($form->writableData($form->getState(), creating: true)));

        if ($value !== null) {
            $old = data_get($this, $statePath);

            $this->createdSelectOptions[$statePath] = array_values(array_unique([
                ...($this->createdSelectOptions[$statePath] ?? []),
                $value,
            ]));

            $this->selectCreatedOption($field, $statePath, $value);

            // The write happens on the server, so no Livewire `updated` hook
            // fires for it — run the Select's reactive callback here, exactly as
            // picking an existing option would (e.g. copying the new record's
            // price into a sibling field).
            $field->runAfterStateUpdated($old);

            // Let the combobox merge the new option client-side: Alpine seeds its
            // option map at first render and never re-reads it on morph, so
            // without this event the created option (and its label) would only
            // show up after a full page refresh.
            $this->dispatch('select-option-created',
                statePath: $statePath,
                value: $value,
                label: $field->getOptionLabel($value) ?? (string) $value,
            );
        }

        $this->unmountCreateOption();
    }

    /**
     * Close the create-option modal and discard its form state.
     */
    public function unmountCreateOption(): void
    {
        $this->mountedCreateOptionSelect = null;
        $this->createOptionFormData = [];
    }

    /**
     * Write the newly-created value into the Select's bound state — appended for a
     * multi-select, replacing the value otherwise.
     */
    protected function selectCreatedOption(Select $field, string $statePath, string|int $value): void
    {
        // Route through the canonical StateContainer-aware writer: inside a table
        // action modal the bag is a StateContainer, and a plain data_set() would
        // silently drop the write.
        if ($field->isMultiple()) {
            $current = data_get($this, $statePath, []);
            $current = is_array($current) ? $current : [];
            $current[] = $value;

            StateContainer::writeInto($this, $statePath, array_values(array_unique($current)));

            return;
        }

        StateContainer::writeInto($this, $statePath, $value);
    }

    /**
     * Open the edit-option modal for the Select bound to the given state path,
     * pre-filling the form with the currently selected option's record. No-op for
     * a multi-select or when nothing is selected.
     */
    public function mountEditOption(string $statePath): void
    {
        if ($this->isOptionFormStatePath($statePath)) {
            return;
        }

        $field = $this->resolveEditableFieldForAction($statePath);

        if (! $field instanceof Select || ! $field->hasEditOptionForm() || $field->isMultiple()) {
            return;
        }

        $value = data_get($this, $statePath);

        // The selected value is the browser's: open the modal only on an
        // option this select offers, so neither the fill callback nor the
        // form ever sees a record the field would not let the user pick.
        if (! is_string($value) && ! is_int($value) || $value === '' || ! $field->offersOption($value)) {
            return;
        }

        $this->editOptionFormData = $field->getEditOptionFormData($value);
        $this->mountedEditOptionSelect = $statePath;
    }

    /**
     * Validate and persist the mounted Select's edited option, then close.
     */
    public function updateSelectOption(): void
    {
        $statePath = $this->mountedEditOptionSelect;

        if ($statePath === null) {
            return;
        }

        $field = $this->resolveEditableFieldForAction($statePath);

        if (! $field instanceof Select || ! $field->hasEditOptionForm()) {
            $this->unmountEditOption();

            return;
        }

        $form = $field->getEditOptionForm($this);

        $value = data_get($this, $statePath);

        if ($form === null || ! is_string($value) && ! is_int($value) || $value === '' || ! $field->offersOption($value)) {
            $this->unmountEditOption();

            return;
        }

        // Throws ValidationException on failure, leaving the modal open with errors.
        $form->validate();

        // Like the create path: only the fields the edit form declares and the
        // user could change, never a key the modal's state gained on the way.
        $field->updateOption($value, $form->editableData($form->getState()));

        // Push the (possibly renamed) label into the combobox's client-side
        // option map — same rationale as the created-option event.
        $this->dispatch('select-option-updated',
            statePath: $statePath,
            value: $value,
            label: $field->getOptionLabel($value) ?? (string) $value,
        );

        $this->unmountEditOption();
    }

    /**
     * Close the edit-option modal and discard its form state.
     */
    public function unmountEditOption(): void
    {
        $this->mountedEditOptionSelect = null;
        $this->editOptionFormData = [];
    }

    /**
     * The forms of the currently mounted option modals, handed to the host's
     * form enumeration so an option form is treated like any other live form on
     * this host — a {@see Wizard} inside it
     * gates its steps, a nested Select reaches the search endpoint, and field
     * actions resolve.
     *
     * The owning Select is looked up through the *base* forms only: this method
     * feeds `fieldActionForms()`, so resolving through the full set would
     * recurse.
     *
     * @return array<int, Form>
     */
    protected function mountedOptionForms(): array
    {
        $forms = [];

        if ($this->mountedCreateOptionSelect !== null) {
            $field = $this->resolveBaseFieldForAction($this->mountedCreateOptionSelect);

            if ($field instanceof Select && $field->hasCreateOptionForm()) {
                $form = $field->getCreateOptionForm($this);

                if ($form !== null) {
                    $forms[] = $form;
                }
            }
        }

        if ($this->mountedEditOptionSelect !== null) {
            $field = $this->resolveBaseFieldForAction($this->mountedEditOptionSelect);

            if ($field instanceof Select && $field->hasEditOptionForm()) {
                $form = $field->getEditOptionForm($this);

                if ($form !== null) {
                    $forms[] = $form;
                }
            }
        }

        return $forms;
    }

    /**
     * Whether a state path lives inside one of the option-form bags.
     *
     * Only one option modal of each kind can be mounted at a time — the mounted
     * path and its data bag are single properties — so opening a second one from
     * *inside* an option form would silently discard the form the user is
     * filling in. Option forms became reachable from the field resolver once
     * {@see mountedOptionForms()} joined the enumeration, so the case has to be
     * refused explicitly rather than by not being found.
     */
    private function isOptionFormStatePath(string $statePath): bool
    {
        return str_starts_with($statePath, Select::CREATE_OPTION_STATE_PATH.'.')
            || str_starts_with($statePath, Select::EDIT_OPTION_STATE_PATH.'.');
    }

    /**
     * Provided by {@see InteractsWithFieldActions}, which every forms host also
     * composes. Declared abstract so this trait resolves in isolation. A select
     * the user cannot see or edit opens no option modal: what that modal saves
     * ends up as the field's value.
     */
    abstract protected function resolveEditableFieldForAction(string $statePath): ?FieldComponent;

    /**
     * Provided by {@see InteractsWithFieldActions}. Resolves against the host's
     * own forms only, which is what keeps {@see mountedOptionForms()} from
     * re-entering the enumeration it feeds.
     */
    abstract protected function resolveBaseFieldForAction(string $statePath): ?FieldComponent;
}
