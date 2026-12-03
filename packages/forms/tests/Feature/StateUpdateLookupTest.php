<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * Every property update asks the form which field owns the path — once for
 * afterStateUpdated(), once for live validation. For a path inside a repeater
 * row that answer is a clone of the row's schema, so it is worked out once
 * per request; and a property outside the form's state path is not looked up
 * at all.
 */

class SulCountingInput extends TextInput
{
    public static int $clones = 0;

    public function __clone(): void
    {
        self::$clones++;
    }
}

class SulHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = ['rows' => [['name' => 'a']]];

    public string $search = '';

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Repeater::make('rows')->schema([
                SulCountingInput::make('name')->validateLive()->afterStateUpdated(fn () => null),
            ]),
        ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

it('clones a repeater row schema once for an update inside it, and never for an unrelated property', function () {
    $component = Livewire::test(SulHost::class);

    SulCountingInput::$clones = 0;
    $component->set('data.rows.0.name', 'b');

    expect(SulCountingInput::$clones)->toBe(1);

    SulCountingInput::$clones = 0;
    $component->set('search', 'x');

    expect(SulCountingInput::$clones)->toBe(0);
});
