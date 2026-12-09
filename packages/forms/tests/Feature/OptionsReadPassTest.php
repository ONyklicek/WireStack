<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Support\ReadPass;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * An options closure is called once per read pass — one render, one
 * validation — and again in the next one. A dependent select must still see
 * the state its closure reads: written by the browser, by afterStateUpdated(),
 * or by the host's own method before it validates.
 */

const ORP_CITIES = [
    'cz' => ['prague' => 'Prague', 'brno' => 'Brno'],
    'de' => ['berlin' => 'Berlin'],
];

class OrpHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = ['country' => 'cz', 'city' => 'prague', 'lines' => [['kind' => 'cz', 'pick' => 'brno'], ['kind' => 'de', 'pick' => 'berlin']]];

    public static int $calls = 0;

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Select::make('country')->options(['cz' => 'Czechia', 'de' => 'Germany'])->live()
                ->afterStateUpdated(fn ($set) => $set('city', null)),
            Select::make('city')->required()->options(function ($get): array {
                self::$calls++;

                return ORP_CITIES[$get('country')] ?? [];
            }),
            Repeater::make('lines')->schema([
                Select::make('kind')->options(['cz' => 'CZ', 'de' => 'DE']),
                // Validated by the item rules on their own; here only its render matters.
                Select::make('pick')->allowAnyValue()->options(fn ($get): array => ORP_CITIES[$get('kind')] ?? []),
                TextInput::make('note'),
            ]),
        ]);
    }

    public function switchAndValidate(): void
    {
        $this->data['country'] = 'de';
        $this->data['city'] = 'berlin';
        $this->form->validate();
    }

    public function validateAll(): void
    {
        $this->form->validate();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

beforeEach(fn () => OrpHost::$calls = 0);

it('calls an options closure once per render', function () {
    Livewire::test(OrpHost::class);

    expect(OrpHost::$calls)->toBe(1);
});

it('calls it once per validation, and again for the render that follows', function () {
    $component = Livewire::test(OrpHost::class);
    OrpHost::$calls = 0;

    $component->call('validateAll')->assertHasNoErrors();

    expect(OrpHost::$calls)->toBe(2);
});

it('offers the options of the new state after a live change', function () {
    $component = Livewire::test(OrpHost::class)->set('data.country', 'de');

    expect(orpCityOptions($component))->toBe(ORP_CITIES['de']);

    $component->set('data.city', 'prague')
        ->call('validateAll')
        ->assertHasErrors('data.city')
        ->set('data.city', 'berlin')
        ->call('validateAll')
        ->assertHasNoErrors();
});

it('validates against the state the host wrote just before validating', function () {
    $component = Livewire::test(OrpHost::class)
        ->call('switchAndValidate')
        ->assertHasNoErrors();

    expect(orpCityOptions($component))->toBe(ORP_CITIES['de']);
});

it('validates a value and a check sent in one request against that value', function () {
    $component = Livewire::test(OrpHost::class)->set('data.country', 'de');

    $component->update(
        updates: ['data.city' => 'prague'],
        calls: [['method' => 'validateAll', 'params' => [], 'metadata' => []]],
    );
    $component->assertHasErrors('data.city');

    $component->update(
        updates: ['data.city' => 'berlin'],
        calls: [['method' => 'validateAll', 'params' => [], 'metadata' => []]],
    );
    $component->assertHasNoErrors();
});

it('gives each repeater item the options of its own state', function () {
    $form = Livewire::test(OrpHost::class)->instance()->form;

    $picks = ReadPass::run(fn (): array => [
        $form->findShownComponentByStatePath('data.lines.0.pick')?->getOptions(),
        $form->findShownComponentByStatePath('data.lines.1.pick')?->getOptions(),
    ]);

    expect($picks)->toBe([ORP_CITIES['cz'], ORP_CITIES['de']]);
});

/** @return array<string, string>|null the city select's options as the host's form offers them now */
function orpCityOptions(mixed $component): ?array
{
    $form = $component->instance()->form;

    return ReadPass::run(fn () => $form->findShownComponentByStatePath('data.city')?->getOptions());
}

it('reads options set again within the pass', function () {
    $select = Select::make('x')->options(['a' => 'A']);

    $seen = ReadPass::run(function () use ($select): array {
        $before = $select->getOptions();
        $select->options(['b' => 'B']);

        return [$before, $select->getOptions()];
    });

    expect($seen)->toBe([['a' => 'A'], ['b' => 'B']]);
});

it('calls the disabled-options closure once per pass', function () {
    $calls = 0;
    $select = Select::make('x')->options(['a' => 'A', 'b' => 'B'])->disabledOptions(function () use (&$calls): array {
        $calls++;

        return ['b'];
    });

    ReadPass::run(fn () => [$select->isOptionDisabled('a'), $select->isOptionDisabled('b'), $select->getDisabledOptionValues()]);
    $select->getDisabledOptionValues();

    expect($calls)->toBe(2);
});
