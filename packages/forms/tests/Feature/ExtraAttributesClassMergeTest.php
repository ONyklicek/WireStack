<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Checkbox;
use NyonCode\WireForms\Components\ColorPicker;
use NyonCode\WireForms\Components\DateTimePicker;
use NyonCode\WireForms\Components\Display\Alert;
use NyonCode\WireForms\Components\Display\Placeholder;
use NyonCode\WireForms\Components\PhoneInput;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Slider;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\TimePicker;
use NyonCode\WireForms\Components\Toggle;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A `class` handed to extraAttributes() or extraInputAttributes() used to be
 * echoed as a second `class` attribute beside the tag's own. The browser keeps
 * only the first: on an input that was the author's, so the field lost its whole
 * styling; on the wrapper it was the field's, so the author's class vanished.
 * Every tag here must carry exactly one `class`, holding both.
 */

class ExtraAttributesClassHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        $probe = fn (string $name): array => ['class' => 'probe-'.$name, 'data-probe' => $name];

        return $form
            ->statePath('data')
            ->schema([
                TextInput::make('name')->extraInputAttributes($probe('text'))
                    ->extraAttributes(['class' => 'probe-text', 'data-wrapper' => 'text']),
                Textarea::make('bio')->extraInputAttributes($probe('textarea')),
                Checkbox::make('agree')->extraInputAttributes($probe('checkbox')),
                Toggle::make('active')->extraInputAttributes($probe('toggle')),
                Slider::make('volume')->extraInputAttributes($probe('slider')),
                ColorPicker::make('brand')->extraInputAttributes($probe('color')),
                PhoneInput::make('phone')->extraInputAttributes($probe('phone')),
                DateTimePicker::make('due')->extraInputAttributes($probe('datetime')),
                DateTimePicker::make('native_due')->native()->extraInputAttributes($probe('datetime-native')),
                TimePicker::make('at')->extraInputAttributes($probe('time')),
                Select::make('role')->options(['a' => 'A'])->extraInputAttributes($probe('select')),
                Select::make('native_role')->native()->options(['a' => 'A'])->extraInputAttributes($probe('select-native')),
                Alert::make('notice')->content('Heads up')
                    ->extraAttributes(['class' => 'probe-alert', 'data-wrapper' => 'alert']),
                Placeholder::make('note')->content('n')
                    ->extraAttributes(['class' => 'probe-placeholder', 'data-wrapper' => 'placeholder']),
            ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

/**
 * Every opening tag carrying `$marker`, read up to its closing `>` with quoted
 * values skipped — Alpine attributes hold `>` often enough to break a regex.
 *
 * @return list<string>
 */
function openingTagsWith(string $html, string $marker): array
{
    $tags = [];
    $offset = 0;

    while (($hit = strpos($html, $marker, $offset)) !== false) {
        $start = strrpos(substr($html, 0, $hit), '<');
        $quote = null;

        for ($i = $start; $i < strlen($html); $i++) {
            $char = $html[$i];

            if ($quote !== null) {
                $quote = $char === $quote ? null : $quote;
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '>') {
                break;
            }
        }

        $tags[] = substr($html, $start, $i - $start + 1);
        $offset = $i;
    }

    return $tags;
}

/** @return list<string> */
function classAttributesOf(string $tag): array
{
    preg_match_all('/\sclass="([^"]*)"/', $tag, $matches);

    return $matches[1];
}

it('merges an input class into the input’s own, in one attribute', function (string $probe) {
    $tags = openingTagsWith(Livewire::test(ExtraAttributesClassHost::class)->html(), 'data-probe="'.$probe.'"');

    expect($tags)->not->toBeEmpty();

    foreach ($tags as $tag) {
        $classes = classAttributesOf($tag);

        expect($classes)->toHaveCount(1, "one class on {$tag}")
            ->and($classes[0])->toContain('probe-'.$probe)
            // The field's own styling is still there, ahead of the author's.
            ->and(explode(' ', $classes[0])[0])->not->toBe('probe-'.$probe);
    }
})->with([
    'text', 'textarea', 'checkbox', 'toggle', 'slider', 'color', 'phone',
    'datetime', 'datetime-native', 'time', 'select', 'select-native',
]);

it('merges a wrapper class into the field wrapper’s own', function (string $wrapper) {
    [$tag] = openingTagsWith(Livewire::test(ExtraAttributesClassHost::class)->html(), 'data-wrapper="'.$wrapper.'"');
    $classes = classAttributesOf($tag);

    expect($classes)->toHaveCount(1)
        ->and($classes[0])->toStartWith('wire-field')
        ->and($classes[0])->toContain('probe-'.$wrapper);
})->with(['text', 'placeholder']);

it('merges an alert’s class into the callout’s own', function () {
    [$tag] = openingTagsWith(Livewire::test(ExtraAttributesClassHost::class)->html(), 'data-wrapper="alert"');
    $classes = classAttributesOf($tag);

    expect($classes)->toHaveCount(1)
        ->and($classes[0])->toStartWith('rounded-md border p-4')
        ->and($classes[0])->toEndWith('probe-alert');
});
