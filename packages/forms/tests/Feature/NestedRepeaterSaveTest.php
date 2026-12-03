<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\CheckboxList;
use NyonCode\WireForms\Components\FileUpload;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A repeater inside a repeater row: its children's rules belong at
 * `contacts.*.phones.*.number`, not at `contacts.*.number`, and its children
 * shape their own state on save (a file stored, not left a pending upload)
 * however deep the row sits. A row's list field checks each of its items too.
 */

class NrsCard extends Model
{
    protected $table = 'nrs_cards';

    protected $guarded = [];

    protected $casts = ['contacts' => 'array'];

    public $timestamps = false;
}

class NrsHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->model(NrsCard::class)
            ->statePath('data')
            ->schema([
                Repeater::make('contacts')->schema([
                    TextInput::make('name'),
                    CheckboxList::make('roles')->options(['owner' => 'Owner', 'billing' => 'Billing']),
                    Repeater::make('phones')->maxItems(2)->schema([
                        TextInput::make('number')->required(),
                        FileUpload::make('card')->disk('public')->directory('cards'),
                    ]),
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

beforeEach(function () {
    Schema::create('nrs_cards', function (Blueprint $t) {
        $t->id();
        $t->json('contacts')->nullable();
    });
});

afterEach(function () {
    Schema::dropIfExists('nrs_cards');
});

it('validates a nested repeater child at its own depth', function () {
    Livewire::test(NrsHost::class)
        ->set('data.contacts', [['name' => 'Ann', 'roles' => [], 'phones' => [['number' => '', 'card' => null]]]])
        ->call('save')
        ->assertHasErrors(['data.contacts.0.phones.0.number'])
        ->assertHasNoErrors(['data.contacts.0.number']);

    expect(NrsCard::count())->toBe(0);
});

it('saves the rows of a nested repeater and stores their uploads', function () {
    Storage::fake('public');

    Livewire::test(NrsHost::class)
        ->set('data.contacts', [['name' => 'Ann', 'roles' => ['owner'], 'phones' => [['number' => '123', 'card' => null]]]])
        ->set('data.contacts.0.phones.0.card', UploadedFile::fake()->image('card.png'))
        ->call('save')
        ->assertHasNoErrors();

    $phone = NrsCard::first()->contacts[0]['phones'][0];

    expect($phone['number'])->toBe('123')
        ->and($phone['card'])->toStartWith('cards/');
    Storage::disk('public')->assertExists($phone['card']);
});

it('checks every item of a list field inside a repeater row', function () {
    Livewire::test(NrsHost::class)
        ->set('data.contacts', [['name' => 'Ann', 'roles' => ['owner', 'god'], 'phones' => []]])
        ->call('save')
        ->assertHasErrors(['data.contacts.0.roles.1']);
});

it('holds a nested repeater to its own container rules', function () {
    $phone = ['number' => '1', 'card' => null];

    Livewire::test(NrsHost::class)
        ->set('data.contacts', [['name' => 'Ann', 'roles' => [], 'phones' => [$phone, $phone, $phone]]])
        ->call('save')
        ->assertHasErrors(['data.contacts.0.phones']);
});
