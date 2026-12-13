<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Checkbox;
use NyonCode\WireForms\Components\Display\Placeholder;
use NyonCode\WireForms\Components\Display\ViewField;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/**
 * The fields that draw their own heading instead of going through the field
 * wrapper. Each one used to ask only whether a label existed, and every field
 * has one — humanised from its name when none is given — so `hiddenLabel()`
 * left an English heading over a field the form had asked to keep bare.
 */
class HiddenLabelContainersComponent extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = [
        'site_domains' => [['host' => 'example.test']],
        'accepts_terms' => false,
    ];

    public string $variant = 'repeater';

    public bool $hidden = true;

    public function mount(string $variant = 'repeater', bool $hidden = true): void
    {
        $this->variant = $variant;
        $this->hidden = $hidden;
    }

    public function form(Form $form): Form
    {
        $field = match ($this->variant) {
            'repeater' => Repeater::make('site_domains')->schema([TextInput::make('host')]),
            'repeater-table' => Repeater::make('site_domains')->table()->schema([TextInput::make('host')]),
            'builder' => Builder::make('site_domains')->blocks([
                Block::make('link')->schema([TextInput::make('host')]),
            ]),
            'checkbox' => Checkbox::make('accepts_terms'),
            'placeholder' => Placeholder::make('site_domains')->content('two hosts'),
            'view-field' => ViewField::make('site_domains')->content('two hosts'),
        };

        if ($this->hidden) {
            $field->hiddenLabel();
        }

        return $form->statePath('data')->schema([$field]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

dataset('container fields', [
    // variant, the derived label, whether the field keeps an accessible name
    'repeater' => ['repeater', 'Site Domains', true],
    'repeater as a table' => ['repeater-table', 'Site Domains', true],
    'builder' => ['builder', 'Site Domains', true],
    'checkbox' => ['checkbox', 'Accepts Terms', true],
    'placeholder' => ['placeholder', 'Site Domains', false],
    'view field' => ['view-field', 'Site Domains', false],
]);

it('draws no heading for a field whose label is hidden', function (string $variant, string $label, bool $named) {
    $html = Livewire::test(HiddenLabelContainersComponent::class, ['variant' => $variant])->html();

    expect($html)->not->toMatch('/<label[^>]*>\s*'.preg_quote($label, '/').'/');

    // What a sighted user no longer reads, a screen reader still hears.
    if ($named) {
        expect($html)->toContain('aria-label="'.$label.'"');
    } else {
        expect($html)->not->toContain($label);
    }
})->with('container fields');

it('keeps the heading of a field whose label is shown', function (string $variant, string $label) {
    $html = Livewire::test(HiddenLabelContainersComponent::class, ['variant' => $variant, 'hidden' => false])->html();

    expect($html)->toMatch('/<label[^>]*>\s*'.preg_quote($label, '/').'/')
        // The visible label is the name; nothing doubles it.
        ->and($html)->not->toContain('aria-label="'.$label.'"');
})->with('container fields');
