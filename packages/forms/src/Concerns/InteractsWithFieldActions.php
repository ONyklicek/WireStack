<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Closure;
use Livewire\Component;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireCore\Foundation\Components\Component as FieldComponent;
use NyonCode\WireCore\Foundation\Contracts\ActionContract;
use NyonCode\WireCore\Foundation\Contracts\HasFieldActions;
use NyonCode\WireCore\Foundation\Contracts\HasStateAccessors;
use NyonCode\WireForms\Components\Button;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\Runtime\SearchRenderGuard;
use NyonCode\WireForms\Support\SearchStateFingerprint;
use NyonCode\WireForms\Support\StateAccess;

/**
 * Livewire action endpoint backing field-level actions: affix actions
 * (`suffixAction()` / `prefixAction()` / `hintAction()`) and the Button field.
 *
 * The action's closure cannot be serialised to the client, so the button only
 * carries the field's state path and the action name. On dispatch this trait
 * re-resolves the field from the live form definition, locates the action, and
 * invokes its callback with the field's reactive `$get` / `$set` accessors —
 * the same context afterStateUpdated() receives.
 *
 * Works for both standalone form hosts ({@see WithForms}) and table action
 * modals, which expose their embedded form via getActionModalFormInstance().
 *
 * @phpstan-require-extends Component
 */
trait InteractsWithFieldActions
{
    /**
     * The endpoints that only answer with data: a search returns its matches
     * to the browser and changes nothing the page shows.
     *
     * @var list<string>
     */
    private const DATA_ONLY_FIELD_ENDPOINTS = ['searchSelectOptions', 'searchEditorMentions'];

    /** Whether this request wrote any property before its calls ran. */
    private bool $fieldActionRequestWroteState = false;

    /** Whether a search of this request changed the component's state. */
    private bool $fieldSearchWroteState = false;

    /**
     * Livewire trait hook (fires for every property written by the request).
     *
     * A write that rides along with a search — a deferred `wire:model` is sent
     * with the next request, whatever that request is — still needs the render
     * it always had: a field whose visibility or label reads that value must
     * show the new one. Only a search that arrives alone skips the render.
     */
    public function updatingInteractsWithFieldActions(string $name, mixed $value): void
    {
        $this->fieldActionRequestWroteState = true;
    }

    /**
     * A search arriving on its own is answered without re-rendering the host.
     *
     * Rendering it again was the whole cost of a keystroke in a remote select —
     * the form, every repeater item and every option list, to hand back fifty
     * matches the browser draws itself. Livewire already knows how to skip that
     * render (`#[Renderless]`), and asks this method; answering here instead of
     * with the attribute is what lets a request that also writes state keep its
     * render, which the attribute alone cannot say.
     *
     * Livewire's own question, asked from PHP — never a browser call.
     *
     * @param  string  $method
     */
    #[ServerOnly]
    public function isRenderlessMethod($method)
    {
        $isSearch = in_array($method, self::DATA_ONLY_FIELD_ENDPOINTS, true);
        $renderless = ($isSearch && ! $this->fieldActionRequestWroteState) || parent::isRenderlessMethod($method);

        // Asked after a search that changed the state, the search is a call like
        // any other: the island it was aimed at renders, as it always did.
        if ($isSearch && $this->fieldSearchWroteState) {
            return parent::isRenderlessMethod($method);
        }

        return $renderless;
    }

    /**
     * Run a search, noting whether it changed the component's state.
     *
     * The state is read before and after as plain values — arrays, scalars, and
     * models, collections, enums and dates by what they hold — so a search that
     * edits a model in place is seen as well as one that replaces it. Anything
     * that cannot be read that way counts as changed: when in doubt, the search
     * renders, exactly as it did before searches became renderless.
     *
     * @template T
     *
     * @param  Closure(): T  $search
     * @return T
     */
    private function answerFieldSearch(Closure $search): mixed
    {
        $before = SearchStateFingerprint::of($this->all());

        try {
            return $search();
        } finally {
            $after = SearchStateFingerprint::of($this->all());

            if ($before === null || $after === null || $before !== $after) {
                $this->fieldSearchWroteState = true;
                SearchRenderGuard::wroteState($this);
            }
        }
    }

    public function callFieldAction(string $statePath, string $actionName): void
    {
        $field = $this->resolveFieldForAction($statePath);

        // Every action-bearing field is also a state-accessor provider; the
        // combined guard lets the callback always receive $get/$set.
        if (! $field instanceof HasFieldActions || ! $field instanceof HasStateAccessors) {
            return;
        }

        $action = $field->getFieldAction($actionName);

        if ($action === null || ! $this->canRunFieldAction($field, $action)) {
            return;
        }

        $callback = $action->getActionCallback();

        if ($callback === null) {
            return;
        }

        $accessors = $field->getStateAccessors();

        app()->call($callback, [
            'get' => $accessors['get'] ?? null,
            'set' => $accessors['set'] ?? null,
            'state' => $accessors['state'] ?? null,
            'component' => $field,
            'livewire' => $this,
        ]);
    }

    /**
     * Livewire endpoint backing async searchable selects ({@see Select::getSearchResultsUsing()}).
     *
     * The remote combobox calls this with the field's state path and the current
     * search term; we re-resolve the field from the live form definition and run
     * its search callback, returning a `[value => label]` map for the client to
     * render.
     *
     * @return array<string|int, string>
     */
    public function searchSelectOptions(string $statePath, string $search): array
    {
        $field = $this->resolveEditableFieldForAction($statePath);

        // Only a select that searches the server answers here: one that ships
        // its list (preloaded, native) has nothing to search remotely, and a
        // callback it holds is not this endpoint's to run.
        if (! $field instanceof Select || ! $field->isRemoteSearch()) {
            return [];
        }

        return $this->answerFieldSearch(fn (): array => $field->getSearchResults($search));
    }

    /**
     * Livewire endpoint backing an editor's mention suggestions
     * ({@see TiptapEditor::mentions()}).
     *
     * Resolved the same way a remote select is — field re-read from the live form
     * definition by state path — so the per-source scoping declared on the field
     * is the scoping that runs, and a trigger this editor does not offer answers
     * with nothing rather than with somebody else's list.
     *
     * @return array<int, array{type: string, id: string, label: string, group: string}>
     */
    public function searchEditorMentions(string $statePath, string $trigger, string $search): array
    {
        $field = $this->resolveEditableFieldForAction($statePath);

        if (! $field instanceof TiptapEditor) {
            return [];
        }

        return $this->answerFieldSearch(fn (): array => $field->findMention($trigger)?->search($search) ?? []);
    }

    /**
     * Whether a field action may run: the user was offered it.
     *
     * The click names its field and action by string, so the request can name
     * any of them. An action that is hidden, disabled or not authorised for the
     * form's record does not run, and neither does a `Button` the form renders
     * disabled. An affix or hint action on a disabled *input* still runs —
     * that button renders enabled (a "copy" beside a read-only value), and the
     * field's own value is not written from the browser either way.
     */
    private function canRunFieldAction(FieldComponent $field, ActionContract $action): bool
    {
        if ($field instanceof Button && $field->isDisabled()) {
            return false;
        }

        if (! $action instanceof BaseAction) {
            return ! $action->isHidden();
        }

        $record = $field instanceof Field ? $field->getRecord() : null;

        return $action->canExecute($record) && ! $action->isDisabled($record);
    }

    /**
     * Locate the field bound to the given state path across every form the host
     * exposes — one the user can see, since every caller is an endpoint the
     * browser reaches with whatever path it likes.
     */
    protected function resolveFieldForAction(string $statePath): ?FieldComponent
    {
        return $this->resolveFieldIn($this->fieldActionForms(), $statePath);
    }

    /**
     * {@see resolveFieldForAction()}, limited to a field the user can also
     * edit — what a search box or a create/edit-option modal needs, since
     * each of them ends in a value written to the field.
     */
    protected function resolveEditableFieldForAction(string $statePath): ?FieldComponent
    {
        $field = $this->resolveFieldForAction($statePath);

        return $field instanceof Field && StateAccess::isEditable($field) ? $field : null;
    }

    /**
     * Locate a field across the host's own forms only, skipping the forms of any
     * mounted option modal. This is what breaks the cycle: resolving an option
     * form needs its Select looked up first, and looking it up in the full set
     * would re-enter {@see fieldActionForms()}.
     */
    protected function resolveBaseFieldForAction(string $statePath): ?FieldComponent
    {
        return $this->resolveFieldIn($this->baseFieldActionForms(), $statePath);
    }

    /**
     * @param  array<int, Form>  $forms
     */
    private function resolveFieldIn(array $forms, string $statePath): ?FieldComponent
    {
        foreach ($forms as $form) {
            // Canonical lookup: resolves flat fields and fields inside repeater
            // items (per-item schema) alike — shown ones only.
            $component = $form->findShownComponentByStatePath($statePath);

            if ($component !== null) {
                return $component;
            }
        }

        return null;
    }

    /**
     * Every form whose fields can dispatch actions on this host: the host's own
     * forms, any embedded table action-modal form, and the form of a mounted
     * Select create/edit option modal.
     *
     * The option form belongs here for the same reason the action-modal form
     * does — it is a live form on this host. Leaving it out is what made a
     * `Wizard` inside `createOptionForm()` skip its per-step validation, a
     * nested `Select` fail to reach the search endpoint, and a field action
     * inside an option form resolve to nothing.
     *
     * @return array<int, Form>
     */
    protected function fieldActionForms(): array
    {
        $forms = $this->baseFieldActionForms();

        // Probed rather than required: a host can compose field actions without
        // the option modals, exactly as it can without an action modal.
        if (method_exists($this, 'mountedOptionForms')) {
            foreach ($this->mountedOptionForms() as $optionForm) {
                if ($optionForm instanceof Form) {
                    $forms[] = $optionForm;
                }
            }
        }

        return $forms;
    }

    /**
     * The host's own forms plus any embedded table action-modal form.
     *
     * @return array<int, Form>
     */
    protected function baseFieldActionForms(): array
    {
        $forms = [];

        if (method_exists($this, 'getForms') && method_exists($this, 'resolveForm')) {
            /** @var iterable<mixed> $names */
            $names = $this->getForms();

            foreach ($names as $name) {
                $resolved = $this->resolveForm((string) $name);

                if ($resolved instanceof Form) {
                    $forms[] = $resolved;
                }
            }
        }

        if (method_exists($this, 'getActionModalFormInstance')) {
            $modalForm = $this->getActionModalFormInstance();

            if ($modalForm instanceof Form) {
                $forms[] = $modalForm;
            }
        }

        return $forms;
    }
}
