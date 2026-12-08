<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Concerns;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Livewire\Component;
use NyonCode\WireCore\Actions\Contracts\ModalForm;
use NyonCode\WireCore\Actions\ModalStep;
use NyonCode\WireCore\Actions\Support\ModalForms;
use NyonCode\WireCore\Core\State\StateContainer;
use NyonCode\WireCore\Core\Support\Deprecation;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Concerns\HasColor;
use NyonCode\WireCore\Foundation\Enums\Breakpoint;
use NyonCode\WireCore\Foundation\Enums\ModalWidth;
use NyonCode\WireCore\Foundation\Icons\Icon;
use NyonCode\WireCore\Foundation\Support\EnumResolver;
use NyonCode\WireCore\Foundation\Support\ModalDefaults;
use NyonCode\WireCore\Foundation\View\Palette;
use NyonCode\WireCore\Infolists\Infolist;
use NyonCode\WireCore\Modals\Contracts\ModalContract;
use NyonCode\WireCore\Modals\Modal;
use NyonCode\WireCore\Modals\SlideOver;
use NyonCode\WireCore\Modals\Wizard;

/**
 * Trait HasModal
 *
 * Extracts ALL modal-related properties and methods shared across Action, BulkAction, HeaderAction.
 */
trait HasModal
{
    protected const TABLE_ACTION_FORM_STATE_PATH = 'tableState.modal.action.formData';

    protected const LEGACY_ACTION_FORM_STATE_PATH = 'actionModalFormData';

    protected bool $hasModal = false;

    protected ?string $modalHeading = null;

    protected ?Closure $modalHeadingCallback = null;

    protected ?string $modalDescription = null;

    protected ?Closure $modalDescriptionCallback = null;

    protected ?string $modalIcon = null;

    protected ?string $modalIconColor = null;

    protected ?string $modalSubmitLabel = null;

    protected ?string $modalCancelLabel = null;

    protected ?string $modalPreviousLabel = null;

    protected ?string $modalNextLabel = null;

    protected ?string $modalSavingLabel = null;

    /** The three below fall back to `config('wire-core.modals')` — see {@see ModalDefaults}. */
    protected ?string $modalWidth = null;

    protected ?bool $modalCloseOnClickAway = null;

    protected ?bool $modalCloseOnEscape = null;

    /** @var ModalForm|Closure|null Form instance or closure returning a form */
    protected ModalForm|Closure|null $formInstance = null;

    /** @var Infolist|Closure|null Infolist instance or closure returning Infolist */
    protected Infolist|Closure|null $infolistInstance = null;

    protected Htmlable|Closure|null $modalContent = null;

    /** @var array<string, mixed>|null */
    protected ?array $modalFormValidation = null;

    protected ?Closure $modalFormValidationCallback = null;

    /** @var array<string, string>|null */
    protected ?array $modalFormValidationMessages = null;

    protected ?Closure $modalFormValidationMessagesCallback = null;

    /** @var array<string, string>|null */
    protected ?array $modalFormValidationAttributes = null;

    protected ?Closure $modalFormValidationAttributesCallback = null;

    protected ?Closure $fillFormUsing = null;

    protected bool $slideOver = false;

    protected string $slideOverPosition = 'right';

    protected ?bool $slideOverOnMobile = null;

    protected ?bool $fullScreenOnMobile = null;

    protected ?string $mobileModalWidth = null;

    protected ?string $mobileBreakpoint = null;

    /** Show a confirmation dialog before the action runs. */
    public function requiresConfirmation(bool $requires = true): static
    {
        $this->hasModal = $requires;

        return $this;
    }

    public function hasModal(): bool
    {
        return $this->hasModal;
    }

    /** Set the modal / confirmation heading. */
    public function modalHeading(string|Closure|null $heading): static
    {
        if ($heading instanceof Closure) {
            $this->modalHeadingCallback = $heading;
        } else {
            $this->modalHeading = $heading;
        }
        $this->hasModal = true;

        return $this;
    }

    /** Set the modal / confirmation description text. */
    public function modalDescription(string|Closure|null $description): static
    {
        if ($description instanceof Closure) {
            $this->modalDescriptionCallback = $description;
        } else {
            $this->modalDescription = $description;
        }

        return $this;
    }

    /** Set the confirmation dialog's icon and, optionally, its color. */
    public function modalIcon(string|Icon|null $icon, string|Color|null $color = null): static
    {
        $this->modalIcon = $icon instanceof Icon ? $icon->value() : $icon;
        $this->modalIconColor = $color instanceof Color ? $color->value : $color;

        return $this;
    }

    /** Set the modal's submit button label. */
    public function modalSubmitActionLabel(?string $label): static
    {
        $this->modalSubmitLabel = $label;

        return $this;
    }

    /** Set the modal's cancel button label. */
    public function modalCancelActionLabel(?string $label): static
    {
        $this->modalCancelLabel = $label;

        return $this;
    }

    /**
     * Label for the wizard "Back" (previous step) button.
     */
    public function modalPreviousActionLabel(?string $label): static
    {
        $this->modalPreviousLabel = $label;

        return $this;
    }

    /**
     * Label for the wizard "Next" (next step) button.
     */
    public function modalNextActionLabel(?string $label): static
    {
        $this->modalNextLabel = $label;

        return $this;
    }

    /**
     * Label shown on the submit button while the action is processing.
     */
    public function modalSavingLabel(?string $label): static
    {
        $this->modalSavingLabel = $label;

        return $this;
    }

    /** Set the modal width (a `ModalWidth` enum or a keyword like `md`/`lg`/`xl`). */
    public function modalWidth(string|ModalWidth $width): static
    {
        $this->modalWidth = $width instanceof ModalWidth ? $width->value : $width;

        return $this;
    }

    /** Whether clicking the backdrop closes the modal (default: `wire-core.modals.close_on_click_away`). */
    public function closeModalOnClickAway(bool $close = true): static
    {
        $this->modalCloseOnClickAway = $close;

        return $this;
    }

    /** Whether pressing Escape closes the modal (default: `wire-core.modals.close_on_escape`). */
    public function closeModalOnEscape(bool $close = true): static
    {
        $this->modalCloseOnEscape = $close;

        return $this;
    }

    /** Render the modal as a right-hand slide-over panel instead of a centered dialog. */
    public function slideOver(bool $slideOver = true): static
    {
        $this->slideOver = $slideOver;
        $this->hasModal = true;

        return $this;
    }

    /** On small screens, render the modal as a bottom sheet. */
    public function slideOverOnMobile(bool $slideOver = true): static
    {
        $this->slideOverOnMobile = $slideOver;
        $this->hasModal = true;

        return $this;
    }

    /** On small screens, render the modal full-screen. */
    public function fullScreenOnMobile(bool $fullScreen = true): static
    {
        $this->fullScreenOnMobile = $fullScreen;

        return $this;
    }

    /** On small screens, keep the floating dialog instead of the configured sheet / full-screen default. */
    public function dialogOnMobile(bool $dialog = true): static
    {
        // Both flags false is the action speaking for itself (the floating
        // card); both null hands the choice back to the config.
        $explicit = $dialog ? false : null;
        $this->slideOverOnMobile = $explicit;
        $this->fullScreenOnMobile = $explicit;

        return $this;
    }

    /** Set the modal width used on small screens. */
    public function mobileModalWidth(string $width): static
    {
        $this->mobileModalWidth = $width;

        return $this;
    }

    /**
     * Breakpoint below which this action's modal presents as a mobile sheet /
     * full-screen: 'sm' (< 640px), 'md' (< 768px) or 'lg' (< 1024px). Accepts a
     * raw token or the canonical {@see Breakpoint} enum. Overrides the global
     * `wire-core.mobile.breakpoint` for this modal only.
     */
    public function mobileBreakpoint(string|Breakpoint|null $breakpoint): static
    {
        $this->mobileBreakpoint = $breakpoint instanceof Breakpoint ? $breakpoint->value : $breakpoint;

        return $this;
    }

    public function getMobileBreakpoint(): ?string
    {
        return $this->mobileBreakpoint;
    }

    /**
     * Define form for this action's modal.
     *
     * Accepts:
     * - Form instance: ->form(Form::make()->schema([...]))
     * - Array of field components: ->form([TextInput::make('name'), Select::make('role')])
     * - Closure returning Form: ->form(fn ($record) => Form::make()->schema([...]))
     * - Closure returning array of components: ->form(fn ($record) => [TextInput::make('name')])
     *
     * @param  array<int, mixed>|ModalForm|Closure  $fields
     */
    public function form(array|ModalForm|Closure $fields): static
    {
        if ($fields instanceof ModalForm) {
            $this->formInstance = $fields;
        } elseif ($fields instanceof Closure) {
            $this->formInstance = $fields;
        } else {
            $this->formInstance = ModalForms::make($fields);
        }
        $this->hasModal = true;

        return $this;
    }

    /**
     * Define a read-only infolist for this action's modal.
     *
     * Accepts:
     * - Infolist instance: ->infolist(Infolist::make()->schema([...]))
     * - Array of entry/layout components: ->infolist([TextEntry::make('name')])
     * - Closure returning Infolist: ->infolist(fn ($record) => Infolist::make()->schema([...]))
     * - Closure returning array of components: ->infolist(fn ($record) => [TextEntry::make('name')])
     *
     * The action's record is bound to the infolist automatically, so the modal
     * shows the record without a submit action.
     *
     * @param  array<int, mixed>|Infolist|Closure  $components
     */
    public function infolist(array|Infolist|Closure $components): static
    {
        if ($components instanceof Infolist || $components instanceof Closure) {
            $this->infolistInstance = $components;
        } else {
            $this->infolistInstance = Infolist::make()->schema($components);
        }
        $this->hasModal = true;

        return $this;
    }

    /**
     * Put markup of your own in the modal's body — a rendered view, or any
     * {@see Htmlable}.
     *
     * For what is neither a form nor an infolist: a timeline, a preview, a
     * report the action looks up. A Closure is handed the action's record
     * (null on a header or bulk action) and returns the Htmlable to draw. The
     * modal is read-only — no confirmation text and no submit, only the close
     * button — unless the action also has a form, which keeps its submit.
     *
     *   ->modalContent(fn (Order $record) => view('orders.timeline', ['order' => $record]))
     */
    public function modalContent(Htmlable|Closure|null $content): static
    {
        $this->modalContent = $content;

        if ($content !== null) {
            $this->hasModal = true;
        }

        return $this;
    }

    public function hasModalContent(): bool
    {
        return $this->modalContent !== null;
    }

    /**
     * The modal's own markup, resolved against the action's record, or null.
     *
     * Rendered here, into an {@see HtmlString}. A `view()` is Renderable as
     * well as Htmlable, and Laravel renders every Renderable it finds in a
     * view's data to a plain string before the view runs — so handed through
     * the modal shell's partials as it was, it reached `{{ }}` as a string and
     * printed as escaped markup.
     */
    public function getModalContent(mixed $context = null): ?Htmlable
    {
        $content = $this->modalContent instanceof Closure
            ? ($this->modalContent)($context)
            : $this->modalContent;

        return $content instanceof Htmlable ? new HtmlString($content->toHtml()) : null;
    }

    /**
     * Whether the modal only shows something: an infolist, or content of its
     * own with no form beside it. A read-only modal draws no submit button.
     */
    public function isReadOnlyModal(): bool
    {
        return $this->hasInfolistModal()
            || ($this->hasModal && $this->hasModalContent() && ! $this->hasFormModal());
    }

    /**
     * Configure this action's modal from a declarative modal config object.
     *
     * Accepts any {@see ModalContract}: Modal, SlideOver, ConfirmationDialog or
     * Wizard. The config object's values are translated into this action's modal
     * state, so the existing modal runtime/blade renders it — there is a single
     * canonical modal owner (HasModal) rather than two parallel APIs.
     *
     *   ->modal(Wizard::make()->heading('Create')->steps([...]))
     *   ->modal(SlideOver::make()->heading('Details'))
     *   ->modal(ConfirmationDialog::delete('User'))
     */
    public function modal(ModalContract $modal): static
    {
        $this->hasModal = true;

        // Shared properties common to every modal config object.
        $this->modalHeading = $modal->getHeading();
        $this->modalDescription = $modal->getDescription();
        $this->modalWidth = $modal->getWidth();
        $this->modalCloseOnClickAway = $modal->shouldCloseOnClickAway();
        $this->modalCloseOnEscape = $modal->shouldCloseOnEscape();
        $this->modalIcon = $modal->getIcon();
        $this->modalIconColor = $modal->getIconColor();
        $this->modalSubmitLabel = $modal->getSubmitLabel();
        $this->modalCancelLabel = $modal->getCancelLabel();
        $this->modalMaxHeight = $modal->getMaxHeight();
        $this->stickyFooter = $modal->hasStickyFooter();
        $this->stickyHeader = $modal->hasStickyHeader();

        // The modal's accent color drives the submit button; mirror it onto the
        // action's own color (HasColor is always present on the host action, the
        // same way getModalConfig() reads $this->getColor()).
        $color = $modal->getColor();
        if ($color !== null) {
            $this->color($color);
        }

        // Type-specific translation.
        match (true) {
            $modal instanceof Wizard => $this->modalSteps = $modal->getSteps(),
            $modal instanceof SlideOver => $this->applySlideOverOptions($modal),
            $modal instanceof Modal => $this->applyPlainModalOptions($modal),
            default => null,
        };

        return $this;
    }

    protected function applyPlainModalOptions(Modal $modal): void
    {
        // Only a modal object that asked for full screen says anything here; one
        // that did not must leave the action (and the config default) alone.
        if ($modal->isFullScreenOnMobile()) {
            $this->fullScreenOnMobile = true;
        }
        $this->mobileModalWidth = $modal->getMobileWidth();
    }

    protected function applySlideOverOptions(SlideOver $modal): void
    {
        // A mobile-only slide-over config maps to the bottom-sheet-on-mobile
        // flag; otherwise it is a full desktop slide-over panel.
        $modal->isMobileOnly()
            ? $this->slideOverOnMobile = true
            : $this->slideOver = true;

        // The panel edge ('left' / 'right') is a slide-over-only concern, carried
        // through so ->modal(SlideOver::make()->position('left')) is honoured.
        $this->slideOverPosition = $modal->getPosition();
    }

    /**
     * Set the validation rules applied to the modal form before submission.
     *
     * @param  array<string, mixed>|Closure  $rules
     */
    public function formValidation(array|Closure $rules): static
    {
        if ($rules instanceof Closure) {
            $this->modalFormValidationCallback = $rules;
        } else {
            $this->modalFormValidation = $rules;
        }

        return $this;
    }

    /**
     * Set custom validation messages for the modal form rules.
     *
     * @param  array<string, string>|Closure  $messages
     */
    public function validationMessages(array|Closure $messages): static
    {
        if ($messages instanceof Closure) {
            $this->modalFormValidationMessagesCallback = $messages;
        } else {
            $this->modalFormValidationMessages = $messages;
        }

        return $this;
    }

    /**
     * Set human-readable attribute names used in modal validation messages.
     *
     * @param  array<string, string>|Closure  $attributes
     */
    public function validationAttributes(array|Closure $attributes): static
    {
        if ($attributes instanceof Closure) {
            $this->modalFormValidationAttributesCallback = $attributes;
        } else {
            $this->modalFormValidationAttributes = $attributes;
        }

        return $this;
    }

    /** Seed the action's form before the modal opens; the Closure receives the record and returns the initial state. */
    public function fillFormUsing(Closure $callback): static
    {
        $this->fillFormUsing = $callback;

        return $this;
    }

    public function getFillFormCallback(): ?Closure
    {
        return $this->fillFormUsing;
    }

    // Getters
    public function getModalHeading(mixed $context = null): string
    {
        if ($this->modalHeadingCallback !== null && $context !== null) {
            return ($this->modalHeadingCallback)($context);
        }

        return $this->modalHeading ?? Trans::get('wire-core::actions.confirm_heading');
    }

    public function getModalDescription(mixed $context = null): ?string
    {
        if ($this->modalDescriptionCallback !== null && $context !== null) {
            return ($this->modalDescriptionCallback)($context);
        }

        return $this->modalDescription ?? ($this->isConfirmationRequired() ? Trans::get('wire-core::actions.confirm_description') : null);
    }

    /**
     * @deprecated since 2.11, use isConfirmationRequired() instead; removed in 3.0.
     */
    public function doesRequireConfirmation(): bool
    {
        Deprecation::method('Action::doesRequireConfirmation', 'Action::isConfirmationRequired', '3.0');

        return $this->isConfirmationRequired();
    }

    /** Whether the modal is a bare confirmation — no form, no infolist, no content, no steps. */
    public function isConfirmationRequired(): bool
    {
        return $this->hasModal
            && $this->formInstance === null
            && $this->infolistInstance === null
            && $this->modalContent === null
            && ! $this->hasMultipleSteps();
    }

    public function getModalIcon(): ?string
    {
        return $this->modalIcon;
    }

    public function getModalIconColor(): string
    {
        return $this->modalIconColor ?? Color::Warning->value;
    }

    public function getModalSubmitActionLabel(): string
    {
        return $this->modalSubmitLabel ?? Trans::get('wire-core::actions.confirm_submit');
    }

    public function getModalCancelActionLabel(): string
    {
        return $this->modalCancelLabel ?? Trans::get('wire-core::actions.confirm_cancel');
    }

    public function getModalPreviousActionLabel(): string
    {
        return $this->modalPreviousLabel ?? Trans::get('wire-core::actions.wizard_previous');
    }

    public function getModalNextActionLabel(): string
    {
        return $this->modalNextLabel ?? Trans::get('wire-core::actions.wizard_next');
    }

    public function getModalSavingLabel(): string
    {
        return $this->modalSavingLabel ?? Trans::get('wire-core::actions.submit_saving');
    }

    /**
     * The modal's width: the one set, else the configured default for the
     * surface it opens as — `slide_over_width` for a slide-over, `default_width`
     * for a dialog.
     */
    public function getModalWidth(): string
    {
        return $this->modalWidth ?? ($this->isSlideOver() ? ModalDefaults::slideOverWidth() : ModalDefaults::width());
    }

    public function shouldCloseModalOnClickAway(): bool
    {
        return $this->modalCloseOnClickAway ?? ModalDefaults::closeOnClickAway();
    }

    public function shouldCloseModalOnEscape(): bool
    {
        return $this->modalCloseOnEscape ?? ModalDefaults::closeOnEscape();
    }

    public function isSlideOver(): bool
    {
        return $this->slideOver;
    }

    public function getSlideOverPosition(): string
    {
        return $this->slideOverPosition;
    }

    /** Whether the modal is a bottom sheet below its breakpoint — set on the action, or `wire-core.modals.mobile`. */
    public function isSlideOverOnMobile(): bool
    {
        return ModalDefaults::mobileVariant($this->slideOverOnMobile, $this->fullScreenOnMobile) === 'bottom-sheet';
    }

    /** Whether the modal fills the screen below its breakpoint — set on the action, or `wire-core.modals.mobile`. */
    public function isFullScreenOnMobile(): bool
    {
        return ModalDefaults::mobileVariant($this->slideOverOnMobile, $this->fullScreenOnMobile) === 'full-screen';
    }

    public function getMobileModalWidth(): ?string
    {
        return $this->mobileModalWidth;
    }

    public function hasFormModal(): bool
    {
        return $this->hasModal && ($this->formInstance !== null || $this->hasMultipleSteps());
    }

    public function hasInfolistModal(): bool
    {
        return $this->hasModal && $this->infolistInstance !== null;
    }

    /**
     * Check if this action has an Infolist instance configured.
     */
    public function hasInfolistInstance(): bool
    {
        return $this->infolistInstance !== null;
    }

    /**
     * Resolve the Infolist instance for this action's modal, bound to the
     * action's record/context. Closures are resolved here.
     */
    public function getInfolistInstance(mixed $context = null): ?Infolist
    {
        $infolist = null;

        if ($this->infolistInstance instanceof Closure) {
            $resolved = ($this->infolistInstance)($context);
            if ($resolved instanceof Infolist) {
                $infolist = $resolved;
            } elseif (is_array($resolved)) {
                $infolist = Infolist::make()->schema($resolved);
            }
        } elseif ($this->infolistInstance instanceof Infolist) {
            $infolist = $this->infolistInstance;
        }

        if ($infolist === null) {
            return null;
        }

        return $infolist->record($context);
    }

    /**
     * Resolve the Form instance for this action's modal.
     *
     * When a closure was passed to form(), it will be resolved here.
     * The Form is automatically configured with statePath and livewire binding.
     */
    public function getFormInstance(?Component $livewire = null, mixed $context = null, ?string $statePath = null): ?ModalForm
    {
        $form = null;

        if ($this->formInstance instanceof Closure) {
            $resolved = ($this->formInstance)($context);
            if ($resolved instanceof ModalForm) {
                $form = $resolved;
            } elseif (is_array($resolved)) {
                $form = ModalForms::make($resolved);
            }
        } elseif ($this->formInstance instanceof ModalForm) {
            $form = $this->formInstance;
        }

        if ($form === null) {
            return null;
        }

        // The host resolves the frame's binding path (per stack depth); the
        // binary legacy/table resolver is only a fallback for host-less calls.
        $statePath ??= $this->resolveModalFormStatePath($livewire);
        $form->statePath($statePath);

        // Fields stay deferred (plain wire:model) by default: Livewire sends
        // dirty model values along with the submit call, so live sync adds
        // nothing — it only triggers a full re-render per keystroke pause,
        // whose morph races further typing and erases it. Reactive fields
        // opt in individually via ->live().

        if ($livewire) {
            $form->livewire($livewire);
        }

        // Fill form with defaults from fillFormUsing callback only if Livewire state is empty.
        // Context may be null for header actions, which still need their defaults seeded.
        if ($this->fillFormUsing !== null && $livewire !== null) {
            $currentState = $this->getCurrentModalFormState($livewire, $statePath);
            if (empty($currentState)) {
                $defaults = ($this->fillFormUsing)($context);
                if (is_array($defaults) && ! empty($defaults)) {
                    $form->fill($defaults);
                }
            }
        }

        return $form;
    }

    protected function resolveModalFormStatePath(?Component $livewire = null): string
    {
        if ($livewire !== null
            && isset($livewire->tableState)
            && $livewire->tableState instanceof StateContainer) {
            return self::TABLE_ACTION_FORM_STATE_PATH;
        }

        return self::LEGACY_ACTION_FORM_STATE_PATH;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getCurrentModalFormState(Component $livewire, string $statePath): array
    {
        // A table frame binds under the StateContainer (e.g.
        // `tableState.modal.actions.0.data`); read it through the container so a
        // per-depth frame path resolves as well as the legacy single-slot path.
        if (str_starts_with($statePath, 'tableState.')
            && isset($livewire->tableState)
            && $livewire->tableState instanceof StateContainer) {
            $state = $livewire->tableState->get(substr($statePath, strlen('tableState.')), []);

            return is_array($state) ? $state : [];
        }

        $state = data_get($livewire, $statePath, []);

        return is_array($state) ? $state : [];
    }

    /**
     * Check if this action has a Form instance configured.
     */
    public function hasFormInstance(): bool
    {
        return $this->formInstance !== null || $this->hasMultipleSteps();
    }

    /**
     * @return array<string, mixed>
     */
    public function getFormValidation(mixed $context = null, ?string $statePath = null): array
    {
        return $this->prefixValidationRules($this->getRawFormValidation($context), $this->validationPrefixFor($statePath));
    }

    /**
     * The dotted prefix rules/messages are namespaced under. Derives from the
     * frame's binding path when the host supplies one (per stack depth), else
     * the legacy single-slot bag.
     */
    protected function validationPrefixFor(?string $statePath): string
    {
        return ($statePath ?? self::LEGACY_ACTION_FORM_STATE_PATH).'.';
    }

    /**
     * @return array<string, mixed>
     */
    public function getRawFormValidation(mixed $context = null): array
    {
        if ($this->modalFormValidationCallback !== null && $context !== null) {
            return ($this->modalFormValidationCallback)($context);
        }

        return $this->modalFormValidation ?? [];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    protected function prefixValidationRules(array $rules, string $prefix = 'actionModalFormData.'): array
    {
        $prefixed = [];
        foreach ($rules as $field => $rule) {
            $prefixed[str_starts_with($field, $prefix) ? $field : $prefix.$field] = $rule;
        }

        return $prefixed;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValidationMessages(mixed $context = null, ?string $statePath = null): array
    {
        $messages = ($this->modalFormValidationMessagesCallback !== null && $context !== null)
            ? ($this->modalFormValidationMessagesCallback)($context)
            : ($this->modalFormValidationMessages ?? []);

        return $this->prefixValidationRules($messages, $this->validationPrefixFor($statePath));
    }

    /**
     * @return array<string, string>
     */
    public function getRawValidationMessages(mixed $context = null): array
    {
        if ($this->modalFormValidationMessagesCallback !== null && $context !== null) {
            return ($this->modalFormValidationMessagesCallback)($context);
        }

        return $this->modalFormValidationMessages ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getValidationAttributes(mixed $context = null, ?string $statePath = null): array
    {
        $attributes = ($this->modalFormValidationAttributesCallback !== null && $context !== null)
            ? ($this->modalFormValidationAttributesCallback)($context)
            : ($this->modalFormValidationAttributes ?? []);

        return $this->prefixValidationRules($attributes, $this->validationPrefixFor($statePath));
    }

    /**
     * @return array<string, string>
     */
    public function getRawValidationAttributes(mixed $context = null): array
    {
        if ($this->modalFormValidationAttributesCallback !== null && $context !== null) {
            return ($this->modalFormValidationAttributesCallback)($context);
        }

        return $this->modalFormValidationAttributes ?? [];
    }

    /**
     * The initial form-data bag seeded into Livewire state when this action's
     * modal mounts.
     *
     * Two layers, closure wins:
     *  1. the form schema's initial state — every field seeded with its
     *     ->default() or type-correct blank, so array fields (CheckboxList, Tags,
     *     multi-select…) start as `[]` instead of a missing/null key that makes
     *     Livewire collapse grouped inputs into one shared value;
     *  2. fillFormUsing overrides — record- or context-driven prefill on top.
     *
     * fillFormUsing still runs for header actions (context null): its
     * zero-argument closure may seed keys the schema cannot know about.
     *
     * The bag is collapsed to scalars on the way out ({@see EnumResolver::scalarDeep()}).
     * A closure prefilling from a record hands back whatever the attribute holds,
     * and on an enum-cast column that is the case object — but this bag is written
     * straight into Livewire state, which has to round-trip to the browser and match
     * the scalar keys a `<select>` compares its options against. A form runtime
     * applies the same collapse when it fills its own state; this is the one seeding
     * path that never goes through it.
     *
     * @return array<string, mixed>
     */
    public function getFormDefaults(mixed $context = null): array
    {
        $overrides = $this->fillFormUsing !== null
            ? (array) (($this->fillFormUsing)($context))
            : [];

        $seed = $this->resolveFormForSeeding($context)?->getInitialState() ?? [];

        /** @var array<string, mixed> $defaults */
        $defaults = EnumResolver::scalarDeep($overrides + $seed);

        return $defaults;
    }

    /**
     * Resolve this action's Form for read-only seeding, honouring a closure or
     * array schema. Unlike {@see getFormInstance()} it binds no Livewire
     * component and sets no state path, so calling {@see Form::getInitialState()}
     * on the result never mutates the instance that later renders.
     */
    protected function resolveFormForSeeding(mixed $context = null): ?ModalForm
    {
        if ($this->formInstance instanceof Closure) {
            $resolved = ($this->formInstance)($context);

            if ($resolved instanceof ModalForm) {
                return $resolved;
            }

            return is_array($resolved) ? ModalForms::make($resolved) : null;
        }

        if ($this->formInstance instanceof ModalForm) {
            return $this->formInstance;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getModalConfig(mixed $context = null): array
    {
        return [
            'heading' => $this->getModalHeading($context),
            'description' => $this->getModalDescription($context),
            'icon' => $this->getModalIcon(),
            'iconColor' => $this->getModalIconColor(),
            'submitLabel' => $this->getModalSubmitActionLabel(),
            'cancelLabel' => $this->getModalCancelActionLabel(),
            'previousLabel' => $this->getModalPreviousActionLabel(),
            'nextLabel' => $this->getModalNextActionLabel(),
            'savingLabel' => $this->getModalSavingLabel(),
            'width' => $this->getModalWidth(),
            'closeOnClickAway' => $this->shouldCloseModalOnClickAway(),
            'closeOnEscape' => $this->shouldCloseModalOnEscape(),
            'slideOver' => $this->isSlideOver(),
            'slideOverPosition' => $this->getSlideOverPosition(),
            'slideOverOnMobile' => $this->isSlideOverOnMobile(),
            // A desktop slide-over becomes a bottom sheet only when asked: the
            // config default is about dialogs, and a side panel on a phone is
            // already edge-to-edge.
            'slideOverBottomSheetOnMobile' => $this->slideOverOnMobile === true,
            'fullScreenOnMobile' => $this->isFullScreenOnMobile(),
            'mobileWidth' => $this->getMobileModalWidth(),
            'mobileBreakpoint' => $this->getMobileBreakpoint(),
            'hasForm' => $this->hasFormModal(),
            'hasFormInstance' => $this->hasFormInstance(),
            'hasInfolist' => $this->hasInfolistModal(),
            'hasContent' => $this->hasModalContent(),
            'isReadOnly' => $this->isReadOnlyModal(),
            'isConfirmation' => $this->isConfirmationRequired(),
            'actionColor' => $this->getColor(),
            'submitButtonClasses' => Palette::getModalSubmitButtonClasses($this->getColor()),
            // Enhanced modal features
            'footerActions' => $this->getModalFooterActionsConfig($context),
            'headerActions' => $this->getModalHeaderActionsConfig(),
            'steps' => $this->hasMultipleSteps() ? $this->getStepsConfig($context) : null,
            'currentStep' => $this->hasMultipleSteps() ? 0 : null,
            'totalSteps' => $this->hasMultipleSteps() ? count($this->modalSteps) : null,
            'stickyFooter' => $this->stickyFooter,
            'stickyHeader' => $this->stickyHeader,
            'maxHeight' => $this->modalMaxHeight,
        ];
    }

    // ─── Multi-step modal support ───────────────────────────────

    /** @var array<int, mixed> */
    protected array $modalSteps = [];

    protected bool $stickyFooter = false;

    protected bool $stickyHeader = false;

    protected ?string $modalMaxHeight = null;

    /** @var array<int, mixed> */
    protected array $modalFooterActions = [];

    /** @var array<int, mixed> */
    protected array $modalHeaderActions = [];

    /**
     * Nested actions declared inline next to the action that opens them, so a
     * modal opened from within this one (via `$component->mountAction($name)` /
     * `openActionModal(...)`) resolves without polluting the top-level registry.
     * Hosts' action resolvers recurse into these. Because they live in the same
     * `actions()`/`table()` closure that is re-run every request, they survive
     * Livewire roundtrips (a raw closure-carrying inline instance would not).
     *
     * @var array<int, object>
     */
    protected array $registeredActions = [];

    /**
     * Define multi-step modal wizard.
     *
     * @param  array<int, mixed>  $steps
     */
    public function steps(array $steps): static
    {
        $this->modalSteps = $steps;
        $this->hasModal = true;

        return $this;
    }

    /** Keep the modal footer pinned while the body scrolls. */
    public function stickyFooter(bool $sticky = true): static
    {
        $this->stickyFooter = $sticky;

        return $this;
    }

    /** Keep the modal header pinned while the body scrolls. */
    public function stickyHeader(bool $sticky = true): static
    {
        $this->stickyHeader = $sticky;

        return $this;
    }

    /** Cap the modal body height; it scrolls inside when taller. */
    public function modalMaxHeight(string $maxHeight): static
    {
        $this->modalMaxHeight = $maxHeight;

        return $this;
    }

    /**
     * Set the actions rendered in the modal footer.
     *
     * @param  array<int, mixed>  $actions
     */
    public function modalFooterActions(array $actions): static
    {
        $this->modalFooterActions = $actions;

        return $this;
    }

    /**
     * Declare nested actions inline that a modal opened from within this one can
     * resolve by name (see {@see $registeredActions}).
     *
     * @param  array<int, object>  $actions
     */
    public function registerActions(array $actions): static
    {
        $this->registeredActions = array_values($actions);

        return $this;
    }

    /**
     * The inline nested actions declared via {@see registerActions()}.
     *
     * @return array<int, object>
     */
    public function getRegisteredActions(): array
    {
        return $this->registeredActions;
    }

    /**
     * Set the actions rendered in the modal header.
     *
     * @param  array<int, mixed>  $actions
     */
    public function modalHeaderActions(array $actions): static
    {
        $this->modalHeaderActions = $actions;

        return $this;
    }

    public function hasMultipleSteps(): bool
    {
        return ! empty($this->modalSteps);
    }

    /**
     * @return array<int, mixed>
     */
    public function getModalSteps(): array
    {
        return $this->modalSteps;
    }

    /**
     * @return array<int, mixed>
     */
    public function getStepsConfig(mixed $context = null): array
    {
        return array_map(function ($step) use ($context) {
            if (is_object($step) && method_exists($step, 'toArray')) {
                return $step->toArray($context);
            }

            return $step;
        }, $this->modalSteps);
    }

    public function getStepCount(): int
    {
        return count($this->modalSteps);
    }

    /**
     * Resolve a single wizard step by its index, clamped to the valid range.
     */
    public function getModalStep(int $index): ?ModalStep
    {
        $steps = array_values($this->modalSteps);

        if ($steps === []) {
            return null;
        }

        $index = max(0, min($index, count($steps) - 1));
        $step = $steps[$index];

        return $step instanceof ModalStep ? $step : null;
    }

    /**
     * Build a Form instance for a single wizard step. The form shares the same
     * state path as a normal action form, so each step reads and writes the same
     * `modal.action.formData` bag and data persists as the user moves between
     * steps. Returns null when this action is not a multi-step wizard.
     */
    public function getStepFormInstance(?Component $livewire = null, mixed $context = null, int $stepIndex = 0, ?string $statePath = null): ?ModalForm
    {
        $step = $this->getModalStep($stepIndex);

        if ($step === null) {
            return null;
        }

        $form = ModalForms::make($step->getSchema($context));

        if ($form === null) {
            return null;
        }

        $form->statePath($statePath ?? $this->resolveModalFormStatePath($livewire));

        if ($livewire) {
            $form->livewire($livewire);
        }

        return $form;
    }

    /**
     * The configured modal footer action objects (not the render config).
     *
     * @return array<int, mixed>
     */
    public function getModalFooterActions(): array
    {
        return $this->modalFooterActions;
    }

    /**
     * @return array<int, mixed>
     */
    public function getModalFooterActionsConfig(mixed $context = null): array
    {
        $config = [];

        foreach ($this->modalFooterActions as $action) {
            if (! is_object($action) || ! method_exists($action, 'toArray')) {
                $config[] = $action;

                continue;
            }

            // Not drawn when the user may not use it on this record; drawn inert
            // when disabled. The host refuses a call naming either.
            if (method_exists($action, 'canExecute') && ! $action->canExecute($context)) {
                continue;
            }

            $config[] = [
                ...$action->toArray(),
                'disabled' => method_exists($action, 'isDisabled') && $action->isDisabled($context),
            ];
        }

        return $config;
    }

    /**
     * @return array<int, mixed>
     */
    public function getModalHeaderActionsConfig(): array
    {
        return array_map(function ($action) {
            if (is_object($action) && method_exists($action, 'toArray')) {
                return $action->toArray();
            }

            return $action;
        }, $this->modalHeaderActions);
    }
}
