<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Previews;

use Illuminate\Contracts\View\View;
use Livewire\Component;
use NyonCode\WireForms\Components\Checkbox;
use NyonCode\WireForms\Components\DateTimePicker;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Tags;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\Toggle;

/**
 * Every surface that reports a state, at once: the impersonation and draft
 * banners, and a set of fields the server rejected — border, ring, message and
 * required asterisk. Drawn through the status palette, so pointing a role in
 * `wire-core.colors` somewhere else is visible on this one page.
 */
class StatusColorsPreview extends Component
{
    public string $variant = 'all';

    // One property per field: each field's state path is its own name here.
    public string $email = '';

    public string $notes = '';

    public ?string $plan = null;

    public ?string $starts_at = null;

    /** @var list<string> */
    public array $labels = [];

    public bool $terms = false;

    public bool $active = false;

    public function mount(string $variant = 'all'): void
    {
        $this->variant = $variant;
    }

    /** @return list<Field> */
    public function fields(): array
    {
        return [
            TextInput::make('email')->label('Email')->required(),
            Textarea::make('notes')->label('Notes'),
            Select::make('plan')->label('Plan')->options(['basic' => 'Basic', 'pro' => 'Pro'])->native(),
            DateTimePicker::make('starts_at')->label('Starts at'),
            Tags::make('labels')->label('Labels'),
            Checkbox::make('terms')->label('I accept the terms'),
            Toggle::make('active')->label('Active'),
        ];
    }

    public function render(): View
    {
        foreach ($this->fields() as $field) {
            $this->addError($field->getStatePath(), 'This value was rejected.');
        }

        return view('livewire.previews.status-colors', ['fields' => $this->fields()]);
    }
}
