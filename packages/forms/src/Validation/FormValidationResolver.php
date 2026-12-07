<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Validation;

use NyonCode\WireCore\Core\Validation\ValidationPipeline;
use NyonCode\WireCore\Core\Validation\ValidationResult;
use NyonCode\WireCore\Foundation\Components\Component;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Contracts\HasValidation;
use NyonCode\WireForms\Contracts\ProvidesCompanionValidationRules;
use NyonCode\WireForms\Contracts\ProvidesItemValidationRules;
use NyonCode\WireForms\Support\StateAccess;

/**
 * Collects validation rules from form field components and produces
 * Laravel-compatible rules, messages, and attribute arrays.
 *
 * Delegates actual validation execution to the shared Core ValidationPipeline.
 */
final class FormValidationResolver
{
    /**
     * @param  array<int, Component>  $components  Flat list of field components
     * @param  ?string  $statePath  Form state path prefix
     * @param  array<string, string>  $formMessages  Form-level validation messages
     * @param  array<int, Repeater>  $repeaters  Repeaters, validated via wildcard item paths
     */
    public function __construct(
        private readonly array $components,
        private readonly ?string $statePath = null,
        private readonly array $formMessages = [],
        private readonly array $repeaters = [],
    ) {}

    /**
     * Validate data using the Core ValidationPipeline.
     *
     * @param  array<string, mixed>  $data
     */
    public function validateUsing(array $data): ValidationResult
    {
        $pipeline = new ValidationPipeline;

        return $pipeline->validate(
            data: $data,
            rules: $this->getRules(),
            messages: $this->getMessages(),
            attributes: $this->getAttributes(),
        );
    }

    /**
     * Get all validation rules keyed by state path.
     *
     * @return array<string, array<int, mixed>>
     */
    public function getRules(): array
    {
        $rules = [];

        foreach ($this->components as $component) {
            if (! $component instanceof HasValidation) {
                continue;
            }

            if (! $this->isComponentVisible($component)) {
                continue;
            }

            $key = $this->resolveKey($component);
            $componentRules = $component->getValidationRules();
            $rules[$key] = ! empty($componentRules) ? $componentRules : ['nullable'];

            // A list field's own rules describe the list; these describe one item
            // and mount at the wildcard path, because `max:` cannot mean both a
            // count and a file size at once.
            if ($component instanceof ProvidesItemValidationRules) {
                $itemRules = $component->itemValidationRules();

                if ($itemRules !== []) {
                    $rules["{$key}.*"] = $itemRules;
                }
            }

            if ($component instanceof ProvidesCompanionValidationRules) {
                $rules = array_merge($rules, $component->companionValidationRules($key));
            }
        }

        // Repeaters: container rules at the repeater path, child rules at the
        // per-item wildcard path (e.g. "data.contacts.*.label").
        foreach ($this->repeaters as $repeater) {
            if (! $this->isComponentVisible($repeater)) {
                continue;
            }

            $basePath = $repeater->getStatePath();

            $containerRules = $repeater->getContainerValidationRules();
            if ($containerRules !== []) {
                $rules[$basePath] = $containerRules;
            }

            foreach ($repeater->getItemValidationRules() as $childName => $childRules) {
                $rules["{$basePath}.*.{$childName}"] = $childRules;
            }
        }

        return $rules;
    }

    /**
     * Get all custom validation messages.
     *
     * @return array<string, string>
     */
    public function getMessages(): array
    {
        $messages = $this->formMessages;

        foreach ($this->components as $component) {
            if (! $component instanceof HasValidation) {
                continue;
            }

            if (! $this->isComponentVisible($component)) {
                continue;
            }

            $key = $this->resolveKey($component);
            $componentMessages = $component->getValidationMessages();

            foreach ($componentMessages as $rule => $message) {
                $messages["{$key}.{$rule}"] = $message;
            }
        }

        return $messages;
    }

    /**
     * Get validation attribute labels.
     *
     * @return array<string, string>
     */
    public function getAttributes(): array
    {
        $attributes = [];

        foreach ($this->components as $component) {
            if (! $component instanceof HasValidation) {
                continue;
            }

            if (! $this->isComponentVisible($component)) {
                continue;
            }

            $key = $this->resolveKey($component);
            $label = $component->getLabel();

            if ($label !== null) {
                $attributes[$key] = $label;
            }
        }

        return $attributes;
    }

    /**
     * Hidden components are excluded from validation: a required() rule on a
     * field the user cannot see must never block submit. Visibility is resolved
     * against live state, so a field toggled hidden by another field's value is
     * skipped while it stays hidden. `Hidden` is validated all the same — see
     * {@see StateAccess::isShown()}.
     */
    private function isComponentVisible(object $component): bool
    {
        return StateAccess::isShown($component);
    }

    private function resolveKey(Component&HasValidation $component): string
    {
        $name = $component->getName();

        if ($this->statePath !== null && $this->statePath !== '') {
            return $this->statePath.'.'.$name;
        }

        return $name;
    }
}
