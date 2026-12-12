<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Forms;

use Closure;
use Livewire\Component;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithPartials;
use NyonCode\WireForms\Concerns\DispatchesStateUpdates;
use NyonCode\WireForms\Concerns\InteractsWithFieldActions;
use NyonCode\WireForms\Concerns\InteractsWithFieldPartials;
use NyonCode\WireForms\Concerns\InteractsWithFileUploads;
use NyonCode\WireForms\Concerns\InteractsWithRepeaters;
use NyonCode\WireForms\Concerns\InteractsWithSelectCreation;
use NyonCode\WireForms\Concerns\InteractsWithWizards;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Forms\Runtime\StaleModelException;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

/**
 * @phpstan-require-extends Component
 *
 * Livewire trait for form integration.
 *
 * Supports single form ($this->form) and multi-form ($this->profileForm).
 * Forms are lazily resolved and cached for the request lifecycle.
 */
trait WithForms
{
    use DispatchesStateUpdates;
    use InteractsWithFieldActions;
    use InteractsWithFieldPartials;
    use InteractsWithFileUploads;
    use InteractsWithPartials;
    use InteractsWithRepeaters;
    use InteractsWithSelectCreation;
    use InteractsWithWizards;

    /** @var array<string, Form> */
    protected array $cachedForms = [];

    /** @var array<string>|null */
    private ?array $resolvedFormNames = null;

    /**
     * Previous values captured in updating() so updated() can pass `$old` to
     * afterStateUpdated() callbacks.
     *
     * @var array<string, mixed>
     */
    protected array $formStateBeforeUpdate = [];

    public function bootWithForms(): void
    {
        // Livewire trait boot hook — validate form coexistence
        $this->validateFormCoexistence();
    }

    /**
     * Livewire trait hook (fires for every property): snapshot the previous value
     * before a bound field changes. Signature is ($name, $value) — Livewire calls
     * trait-scoped update hooks with the full path first.
     */
    public function updatingWithForms(string $name, mixed $value): void
    {
        $this->formStateBeforeUpdate[$name] = data_get($this, $name);
    }

    /**
     * Livewire trait hook: fire the matching field's afterStateUpdated() callback
     * once its bound value has changed.
     */
    public function updatedWithForms(string $name, mixed $value): void
    {
        $old = $this->formStateBeforeUpdate[$name] ?? null;
        unset($this->formStateBeforeUpdate[$name]);

        $forms = array_map(
            fn (string $formName): Form => $this->resolveForm($formName),
            $this->getForms(),
        );

        $this->dispatchAfterStateUpdated($forms, $name, $old);
        $this->dispatchLiveValidation($forms, $name);
    }

    /**
     * Livewire trait hook: a save the optimistic lock refused is news for the
     * user, not a server error.
     *
     * The save has already rolled back and sent its conflict notification; what
     * is left is to keep the page as it is — the user's input included, to copy
     * before reloading — and say why under the form, as a validation error on
     * its state path. A host that catches {@see StaleModelException} itself
     * never gets here.
     */
    public function exceptionWithForms(Throwable $e, Closure $stopPropagation): void
    {
        if (! $e instanceof StaleModelException) {
            return;
        }

        $this->addError($this->staleFormErrorKey($e), __('wire-forms::messages.stale'));

        $stopPropagation();
    }

    /**
     * Where the conflict is reported: the state path of the form that saved the
     * record, else that form's name, else `form`.
     */
    private function staleFormErrorKey(StaleModelException $e): string
    {
        foreach ($this->cachedForms as $name => $form) {
            if ($form->getModel() === $e->model) {
                return $form->getStatePath() ?? $name;
            }
        }

        return 'form';
    }

    /**
     * Magic access: $this->form, $this->profileForm, etc.
     */
    public function __get($name): mixed
    {
        if (is_string($name) && $this->isFormProperty($name)) {
            return $this->resolveForm($name);
        }

        return parent::__get($name);
    }

    protected function resolveForm(string $name): Form
    {
        if (isset($this->cachedForms[$name])) {
            return $this->cachedForms[$name];
        }

        $methodName = $this->getFormMethodName($name);

        if (! method_exists($this, $methodName)) {
            throw FormConfigurationException::unknownFormMethod($methodName, static::class);
        }

        $form = app(Form::class);
        $form->livewire($this);

        $form = $this->{$methodName}($form);

        return $this->cachedForms[$name] = $form;
    }

    /**
     * Override to explicitly register forms.
     * If not overridden, auto-detect is used.
     *
     * @return array<string>
     */
    protected function getForms(): array
    {
        return $this->autoDetectForms();
    }

    /**
     * @return array<string>
     */
    protected function autoDetectForms(): array
    {
        // Single form
        if (method_exists($this, 'form') && $this->isFormMethod('form')) {
            return ['form'];
        }

        // Multi-form: methods ending with 'Form'
        $forms = [];

        foreach (get_class_methods($this) as $method) {
            if ($method === 'form') {
                continue;
            }

            if (str_ends_with($method, 'Form') && $this->isFormMethod($method)) {
                $forms[] = $method;
            }
        }

        return $forms;
    }

    protected function isFormProperty(string $name): bool
    {
        if ($this->resolvedFormNames === null) {
            $this->resolvedFormNames = $this->getForms();
        }

        // Direct match: 'form' or 'profileForm'
        if (in_array($name, $this->resolvedFormNames, true)) {
            return true;
        }

        // Check if method name matches
        $methodName = $this->getFormMethodName($name);

        return in_array($methodName, $this->resolvedFormNames, true);
    }

    protected function getFormMethodName(string $propertyName): string
    {
        // 'form' → 'form', 'profileForm' → 'profileForm'
        return $propertyName;
    }

    private function isFormMethod(string $method): bool
    {
        if (! method_exists($this, $method)) {
            return false;
        }

        $reflection = new ReflectionMethod($this, $method);

        // Must be public
        if (! $reflection->isPublic()) {
            return false;
        }

        // Must accept one parameter of type Form
        $params = $reflection->getParameters();
        if (count($params) !== 1) {
            return false;
        }

        $paramType = $params[0]->getType();
        if (! $paramType instanceof ReflectionNamedType) {
            return false;
        }

        if ($paramType->getName() !== Form::class) {
            return false;
        }

        // Must return Form
        $returnType = $reflection->getReturnType();
        if (! $returnType instanceof ReflectionNamedType) {
            return false;
        }

        return $returnType->getName() === Form::class;
    }

    private function validateFormCoexistence(): void
    {
        $hasSingleForm = method_exists($this, 'form') && $this->isFormMethod('form');

        if (! $hasSingleForm) {
            return;
        }

        // Check for multi-form methods
        foreach (get_class_methods($this) as $method) {
            if ($method === 'form') {
                continue;
            }

            if (str_ends_with($method, 'Form') && $this->isFormMethod($method)) {
                throw FormConfigurationException::mixedFormMethods(static::class, $method);
            }
        }
    }
}
