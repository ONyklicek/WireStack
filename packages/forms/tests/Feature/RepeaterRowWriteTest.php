<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Schema\Grid;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\Runtime\StateDehydrator;
use NyonCode\WireForms\Forms\WithForms;

/*
 * What a save takes from a repeater row is what the user could edit in that
 * row — the rule a form applies to its own fields, decided per row. A child the
 * row hides, a nested repeater it hides, a child it shows disabled: a request
 * that sends values for them anyway does not get them written. And a row key
 * that is not a plain path segment is refused before anything is validated at
 * an address the data does not live at.
 *
 * What was written is compared with toEqual, not toBe: a MySQL JSON column
 * hands an object's keys back in its own order (shortest first), and the order
 * of the keys inside a row means nothing — the schema decides how it is drawn.
 */

class RrwPlan extends Model
{
    protected $table = 'rrw_plans';

    protected $guarded = [];

    protected $casts = ['items' => 'array', 'orders' => 'array', 'content' => 'array'];

    public function stops(): HasMany
    {
        return $this->hasMany(RrwStop::class, 'plan_id');
    }
}

class RrwStop extends Model
{
    protected $table = 'rrw_stops';

    protected $guarded = [];
}

class RrwHost extends Component
{
    use WithForms;

    public int $planId;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->model(RrwPlan::findOrFail($this->planId))
            ->statePath('data')
            ->schema([
                // A JSON column: origin is shown for vegetables only.
                Repeater::make('items')->schema([
                    Select::make('category')->options(['fruit' => 'Fruit', 'veg' => 'Vegetable']),
                    TextInput::make('origin')->visible(fn ($get): bool => $get('category') === 'veg'),
                    TextInput::make('note')->dehydrated(false),
                ]),
                // A repeater nested in a row, shown for parcels only.
                Repeater::make('orders')->schema([
                    Select::make('kind')->options(['parcel' => 'Parcel', 'pickup' => 'Pickup']),
                    Repeater::make('parcels')
                        ->visible(fn ($get): bool => $get('kind') === 'parcel')
                        ->schema([TextInput::make('weight')]),
                ]),
                // Child records: the courier is only shown for deliveries, the
                // code is shown and never editable.
                Repeater::make('stops')->relationship('stops')->schema([
                    Select::make('kind')->options(['delivery' => 'Delivery', 'pickup' => 'Pickup']),
                    TextInput::make('courier')->visible(fn ($get): bool => $get('kind') === 'delivery'),
                    TextInput::make('code')->disabled()->default('NEW'),
                ]),
            ]);
    }

    public function mount(): void
    {
        $plan = RrwPlan::with('stops')->findOrFail($this->planId);

        $this->form->fill([
            'items' => $plan->items ?? [],
            'orders' => $plan->orders ?? [],
            'stops' => $plan->stops->map(fn (RrwStop $stop): array => $stop->only('id', 'kind', 'courier', 'code'))->all(),
        ]);
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    Schema::create('rrw_plans', function (Blueprint $t) {
        $t->id();
        $t->json('items')->nullable();
        $t->json('orders')->nullable();
        $t->json('content')->nullable();
        $t->timestamps();
    });

    Schema::create('rrw_stops', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('plan_id');
        $t->string('kind');
        $t->string('courier')->nullable();
        $t->string('code')->nullable();
        $t->boolean('is_paid')->default(false);
        $t->timestamps();
    });

    $plan = RrwPlan::query()->create(['items' => [], 'orders' => []]);
    $plan->stops()->create(['kind' => 'pickup', 'courier' => 'Eva', 'code' => 'S-1']);
});

afterEach(function () {
    Schema::dropIfExists('rrw_stops');
    Schema::dropIfExists('rrw_plans');
});

it('does not write a value sent for a field its row hides', function () {
    Livewire::test(RrwHost::class, ['planId' => 1])
        ->set('data.items', [
            ['category' => 'fruit', 'origin' => 'forged', 'note' => 'x'],
            ['category' => 'veg', 'origin' => 'CZ', 'note' => 'y'],
        ])
        ->call('save')
        ->assertHasNoErrors();

    expect(RrwPlan::query()->find(1)->items)->toEqual([
        ['category' => 'fruit'],
        ['category' => 'veg', 'origin' => 'CZ'],
    ]);
});

it('does not write the rows of a nested repeater its row hides', function () {
    Livewire::test(RrwHost::class, ['planId' => 1])
        ->set('data.orders', [
            ['kind' => 'pickup', 'parcels' => [['weight' => '999']]],
            ['kind' => 'parcel', 'parcels' => [['weight' => '2']]],
        ])
        ->call('save')
        ->assertHasNoErrors();

    expect(RrwPlan::query()->find(1)->orders)->toEqual([
        ['kind' => 'pickup'],
        ['kind' => 'parcel', 'parcels' => [['weight' => '2']]],
    ]);
});

it('keeps a child record\'s column the row hides or shows disabled', function () {
    Livewire::test(RrwHost::class, ['planId' => 1])
        ->set('data.stops.0.courier', 'Mallory')
        ->set('data.stops.0.code', 'FORGED')
        ->call('save')
        ->assertHasNoErrors();

    expect(RrwStop::query()->find(1)->only('courier', 'code'))->toBe(['courier' => 'Eva', 'code' => 'S-1']);
});

it('gives a new child record the disabled field\'s default, not the browser\'s value', function () {
    $page = Livewire::test(RrwHost::class, ['planId' => 1]);

    $page->set('data.stops', [
        ...$page->get('data.stops'),
        ['kind' => 'delivery', 'courier' => 'Petr', 'code' => 'FORGED'],
    ])->call('save')->assertHasNoErrors();

    expect(RrwStop::query()->latest('id')->first()->only('courier', 'code'))->toBe(['courier' => 'Petr', 'code' => 'NEW']);
});

it('never writes a key no field in the row declares', function () {
    Livewire::test(RrwHost::class, ['planId' => 1])
        ->set('data.stops.0.is_paid', true)
        ->set('data.items', [['category' => 'veg', 'origin' => 'CZ', 'admin' => true]])
        ->call('save')
        ->assertHasNoErrors();

    expect((bool) RrwStop::query()->find(1)->is_paid)->toBeFalse()
        ->and(RrwPlan::query()->find(1)->items)->toEqual([['category' => 'veg', 'origin' => 'CZ']]);
});

it('refuses rows under a key that is not a plain path segment', function (string $key) {
    Livewire::test(RrwHost::class, ['planId' => 1])
        ->set('data.items', [$key => ['category' => 'veg', 'origin' => 'CZ']])
        ->call('save')
        ->assertHasErrors(['data.items']);

    expect(RrwPlan::query()->find(1)->items)->toBe([]);
})->with(['a.b', '*', '0.x']);

it('accepts rows under a plain key an application filled them with', function () {
    Livewire::test(RrwHost::class, ['planId' => 1])
        ->set('data.items', ['9b1d-4c2e_x' => ['category' => 'veg', 'origin' => 'CZ']])
        ->call('save')
        ->assertHasNoErrors();

    expect(RrwPlan::query()->find(1)->items)->toEqual(['9b1d-4c2e_x' => ['category' => 'veg', 'origin' => 'CZ']]);
});

class RrwBuilderHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = ['content' => []];

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Builder::make('content')->blocks([
                Block::make('heading')->schema([TextInput::make('text')->required()]),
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

it('refuses Builder rows under a key that is not a plain path segment', function () {
    Livewire::test(RrwBuilderHost::class)
        ->set('data.content', ['a.b' => ['type' => 'heading', 'data' => ['text' => 'Hi']]])
        ->call('submit')
        ->assertHasErrors(['data.content']);
});

it('reads a relationship row\'s key the same way everywhere', function (mixed $key, string $outcome) {
    $page = Livewire::test(RrwHost::class, ['planId' => 1]);

    $page->set('data.stops', [
        ...$page->get('data.stops'),
        ['id' => $key, 'kind' => 'delivery', 'courier' => 'Petr', 'code' => 'FORGED'],
    ])->call('save');

    match ($outcome) {
        // No key: a new child, with the disabled field's default.
        'new' => expect(RrwStop::query()->count())->toBe(2)
            ->and(RrwStop::query()->latest('id')->first()->code)->toBe('NEW'),
        // A key this plan has no row for: refused, nothing created.
        'gone', 'refused' => expect(RrwStop::query()->count())->toBe(1)
            ->and(RrwStop::query()->find(1)->code)->toBe('S-1'),
    };

    if ($outcome === 'refused') {
        $page->assertHasErrors(['data.stops']);
    }
})->with([
    'null' => [null, 'new'],
    'empty string' => ['', 'new'],
    'int 0' => [0, 'gone'],
    'string 0' => ['0', 'gone'],
    'blank string' => [' ', 'refused'],
    'false' => [false, 'refused'],
    'array' => [[], 'refused'],
]);

it('validates Builder rows under plain keys with the block rules', function () {
    Livewire::test(RrwBuilderHost::class)
        ->set('data.content', [['type' => 'heading', 'data' => ['text' => '']]])
        ->call('submit')
        ->assertHasErrors(['data.content.0.data.text' => 'required']);
});

it('drops rows it cannot address from a save that was not validated', function () {
    $repeater = Repeater::make('items')->schema([TextInput::make('label')]);

    $data = (new StateDehydrator)->withoutUnwritableRows(
        ['items' => ['a.b' => ['label' => 'x'], 0 => ['label' => 'y']]],
        [$repeater],
        fn (array $components): array => [],
    );

    expect($data['items'])->toBe([0 => ['label' => 'y']]);
});

class RrwLayoutHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = ['items' => []];

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Repeater::make('items')->schema([
                Grid::make()->schema([TextInput::make('label')->required()]),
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

it('validates a field inside a layout of a row at the row\'s path', function () {
    Livewire::test(RrwLayoutHost::class)
        ->set('data.items', [['label' => '']])
        ->call('submit')
        ->assertHasErrors(['data.items.0.label' => 'required']);
});

class RrwBuilderSaveHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = ['content' => []];

    public function form(Form $form): Form
    {
        return $form
            ->model(RrwPlan::findOrFail(1))
            ->statePath('data')
            ->schema([
                // A block whose credit is shown for quotes only, and whose
                // draft is never stored.
                Builder::make('content')->blocks([
                    Block::make('text')->schema([
                        Select::make('style')->options(['plain' => 'Plain', 'quote' => 'Quote']),
                        TextInput::make('credit')->visible(fn ($get): bool => $get('style') === 'quote'),
                        TextInput::make('draft')->dehydrated(false),
                    ]),
                    Block::make('image')->schema([TextInput::make('url')]),
                ]),
            ]);
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

it('does not write a Builder block child its row hides or does not store', function () {
    Livewire::test(RrwBuilderSaveHost::class)
        ->set('data.content', [
            ['type' => 'text', 'data' => ['style' => 'plain', 'credit' => 'forged', 'draft' => 'x']],
            ['type' => 'text', 'data' => ['style' => 'quote', 'credit' => 'Eva', 'draft' => 'y']],
        ])
        ->call('save')
        ->assertHasNoErrors();

    expect(array_column(RrwPlan::query()->find(1)->content, 'data'))->toEqual([
        ['style' => 'plain'],
        ['style' => 'quote', 'credit' => 'Eva'],
    ]);
});

it('writes a Builder row only through the fields its own block declares', function () {
    Livewire::test(RrwBuilderSaveHost::class)
        ->set('data.content', [
            // A text block carrying the image block's field.
            ['type' => 'text', 'data' => ['style' => 'plain', 'url' => 'https://forged.test']],
            ['type' => 'image', 'data' => ['url' => 'https://a.test', 'style' => 'quote', 'credit' => 'forged']],
        ])
        ->call('save')
        ->assertHasNoErrors();

    expect(array_column(RrwPlan::query()->find(1)->content, 'data'))->toEqual([
        ['style' => 'plain'],
        ['url' => 'https://a.test'],
    ]);
});

it('keeps no data of a Builder row whose type names no block', function () {
    $before = RrwPlan::query()->find(1)->content;

    // The type itself is validated: a row naming no block is refused, and
    // nothing of the submission is written.
    Livewire::test(RrwBuilderSaveHost::class)
        ->set('data.content', [
            ['type' => 'unknown', 'data' => ['style' => 'quote', 'credit' => 'forged', 'url' => 'https://forged.test']],
            ['data' => ['credit' => 'forged']],
        ])
        ->call('save')
        ->assertHasErrors(['data.content.0.type', 'data.content.1.type']);

    expect(RrwPlan::query()->find(1)->content)->toBe($before);
});

it('keeps no data of a Builder row whose validated and raw types disagree', function () {
    $builder = Builder::make('content')->blocks([
        Block::make('text')->schema([TextInput::make('body')]),
        Block::make('image')->schema([TextInput::make('url')]),
    ]);
    $clean = fn (array $row, array $raw): array => (new StateDehydrator)->withoutUnwritableRows(
        ['content' => [$row]],
        [$builder],
        fn (array $components): array => [],
        ['content' => [$raw]],
    )['content'][0]['data'];

    expect($clean(['type' => 'image', 'data' => ['url' => 'x']], ['type' => 'text', 'data' => ['url' => 'x']]))->toBe([])
        // Agreeing, or only one of them known, the block decides.
        ->and($clean(['type' => 'image', 'data' => ['url' => 'x']], ['type' => 'image']))->toBe(['url' => 'x'])
        ->and($clean(['type' => 'image', 'data' => ['url' => 'x', 'body' => 'y']], []))->toBe(['url' => 'x'])
        ->and($clean(['type' => 'image', 'data' => 'not rows'], []))->toBe([]);
});
