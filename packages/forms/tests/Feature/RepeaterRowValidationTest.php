<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A field inside a repeater row that reads its siblings — options that depend on
 * the row's category, a field required only for some rows, a field shown only
 * for some — has to be validated against its own row. One rule per field
 * template, mounted at `items.*.product`, evaluated those closures once with no
 * row at all: a valid product failed, or a row was checked against another row's
 * list.
 */

class RrvHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = ['items' => []];

    /** @var array<string, mixed>|null */
    public ?array $validated = null;

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Repeater::make('items')->schema([
                    Select::make('category')->options(['fruit' => 'Fruit', 'veg' => 'Vegetable']),
                    Select::make('product')->options(fn ($get): array => match ($get('category')) {
                        'fruit' => ['apple' => 'Apple', 'pear' => 'Pear'],
                        'veg' => ['carrot' => 'Carrot'],
                        default => [],
                    }),
                    TextInput::make('ripeness')
                        ->required(fn ($get): bool => $get('category') === 'fruit'),
                    TextInput::make('origin')
                        ->required()
                        ->visible(fn ($get): bool => $get('category') === 'veg'),
                ]),
            ]);
    }

    public function submit(): void
    {
        $this->validated = $this->form->validate();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

it('checks a row\'s options against that row\'s own category', function () {
    Livewire::test(RrvHost::class)
        ->set('data.items', [
            ['category' => 'fruit', 'product' => 'apple', 'ripeness' => 'ripe', 'origin' => null],
            ['category' => 'veg', 'product' => 'carrot', 'ripeness' => null, 'origin' => 'CZ'],
        ])
        ->call('submit')
        ->assertHasNoErrors();
});

it('refuses an option the row\'s own category does not offer', function () {
    Livewire::test(RrvHost::class)
        ->set('data.items', [
            ['category' => 'fruit', 'product' => 'apple', 'ripeness' => 'ripe', 'origin' => null],
            // Carrot is offered — by the other category, not by this row's.
            ['category' => 'fruit', 'product' => 'carrot', 'ripeness' => 'ripe', 'origin' => null],
        ])
        ->call('submit')
        ->assertHasErrors(['data.items.1.product'])
        ->assertHasNoErrors(['data.items.0.product']);
});

it('requires a field only in the rows its condition holds for', function () {
    Livewire::test(RrvHost::class)
        ->set('data.items', [
            ['category' => 'fruit', 'product' => 'pear', 'ripeness' => '', 'origin' => null],
            ['category' => 'veg', 'product' => 'carrot', 'ripeness' => '', 'origin' => 'CZ'],
        ])
        ->call('submit')
        ->assertHasErrors(['data.items.0.ripeness' => 'required'])
        ->assertHasNoErrors(['data.items.1.ripeness']);
});

it('does not require a field hidden in its row, and validates it where it is shown', function () {
    $page = Livewire::test(RrvHost::class)
        ->set('data.items', [
            // origin is shown (and required) only for vegetables.
            ['category' => 'fruit', 'product' => 'pear', 'ripeness' => 'ripe', 'origin' => null],
            ['category' => 'veg', 'product' => 'carrot', 'ripeness' => null, 'origin' => ''],
        ])
        ->call('submit')
        ->assertHasNoErrors(['data.items.0.origin'])
        ->assertHasErrors(['data.items.1.origin' => 'required']);

    $page->set('data.items.1.origin', 'CZ')->call('submit')->assertHasNoErrors();

    expect($page->get('validated')['data']['items'][1])->toMatchArray([
        'category' => 'veg',
        'product' => 'carrot',
        'origin' => 'CZ',
    ]);
});

class RrvNestedHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = ['orders' => []];

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Repeater::make('orders')->schema([
                    Select::make('kind')->options(['parcel' => 'Parcel', 'pickup' => 'Pickup']),
                    Repeater::make('parcels')
                        ->minItems(1)
                        ->visible(fn ($get): bool => $get('kind') === 'parcel')
                        ->schema([
                            TextInput::make('weight')->required(),
                        ]),
                ]),
            ]);
    }

    public function submit(): void
    {
        $this->form->validate();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

it('validates a nested repeater in each outer row, and not where it is hidden', function () {
    Livewire::test(RrvNestedHost::class)
        ->set('data.orders', [
            ['kind' => 'parcel', 'parcels' => [['weight' => '']]],
            // Hidden for a pickup: neither its count nor its rows are checked.
            ['kind' => 'pickup', 'parcels' => [['weight' => '']]],
            ['kind' => 'parcel', 'parcels' => []],
        ])
        ->call('submit')
        ->assertHasErrors(['data.orders.0.parcels.0.weight' => 'required', 'data.orders.2.parcels'])
        ->assertHasNoErrors(['data.orders.1.parcels', 'data.orders.1.parcels.0.weight']);
});

it('validates rows sent under string keys as strictly as a list', function () {
    Livewire::test(RrvHost::class)
        ->set('data.items', [
            'first' => ['category' => 'fruit', 'product' => 'carrot', 'ripeness' => '', 'origin' => null],
            'second' => ['category' => 'veg', 'product' => 'carrot', 'ripeness' => null, 'origin' => ''],
            'third' => ['category' => 'fruit', 'product' => 'apple', 'ripeness' => 'ripe', 'origin' => null],
        ])
        ->call('submit')
        // A forged key shape does not buy the template's rules: each row is
        // still checked against its own category and its own visibility.
        ->assertHasErrors([
            'data.items.first.product',
            'data.items.first.ripeness' => 'required',
            'data.items.second.origin' => 'required',
        ])
        ->assertHasNoErrors(['data.items.second.product', 'data.items.third.product', 'data.items.first.origin']);
});

it('validates the template rules for a form without a Livewire component', function () {
    $form = Form::make()->schema([
        Repeater::make('items')->schema([TextInput::make('label')->required()]),
    ])->fill(['items' => [['label' => '']]]);

    expect(fn () => $form->validate())->toThrow(ValidationException::class);
});
