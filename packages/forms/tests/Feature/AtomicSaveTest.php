<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\FileUpload;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A save is one unit: the record, its relationship rows, the fields that save
 * themselves and afterSave() either all land or none do — and a file stored
 * for a save that then failed is removed again, rather than left on the disk
 * with nothing pointing at it.
 */

class AsOrder extends Model
{
    protected $table = 'as_orders';

    protected $guarded = [];

    public $timestamps = false;

    public function lines(): HasMany
    {
        return $this->hasMany(AsLine::class, 'order_id');
    }
}

class AsLine extends Model
{
    protected $table = 'as_lines';

    protected $guarded = [];

    public $timestamps = false;
}

class AsHost extends Component
{
    use WithForms;

    public static ?Closure $afterSave = null;

    public ?int $orderId = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->model(AsOrder::find($this->orderId) ?? AsOrder::class)
            ->statePath('data')
            ->afterSave(self::$afterSave ?? fn () => null)
            ->schema([
                TextInput::make('title'),
                FileUpload::make('scan')->disk('public')->directory('scans'),
                Repeater::make('lines')->relationship('lines')->schema([TextInput::make('label')]),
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
    AsHost::$afterSave = null;

    Schema::create('as_orders', function (Blueprint $t) {
        $t->id();
        $t->string('title')->nullable();
        $t->string('scan')->nullable();
    });
    Schema::create('as_lines', function (Blueprint $t) {
        $t->id();
        $t->foreignId('order_id');
        $t->string('label'); // NOT NULL: a row without one fails the insert
    });
});

afterEach(function () {
    Schema::dropIfExists('as_lines');
    Schema::dropIfExists('as_orders');
});

it('writes nothing and keeps no stored file when afterSave fails', function () {
    Storage::fake('public');
    AsHost::$afterSave = function (): void {
        throw new RuntimeException('downstream failed');
    };

    expect(fn () => Livewire::test(AsHost::class)
        ->set('data.title', 'New')
        ->set('data.scan', UploadedFile::fake()->image('scan.png'))
        ->set('data.lines', [['label' => 'one']])
        ->call('save'))->toThrow(RuntimeException::class, 'downstream failed');

    expect(AsOrder::count())->toBe(0)
        ->and(AsLine::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('rolls the record back when a relationship row fails', function () {
    $order = AsOrder::create(['title' => 'Old']);

    expect(fn () => Livewire::test(AsHost::class, ['orderId' => $order->id])
        ->set('data.title', 'New')
        ->set('data.lines', [['label' => null]])
        ->call('save'))->toThrow(QueryException::class);

    expect($order->fresh()->title)->toBe('Old');
});

it('keeps the file a successful save stored', function () {
    Storage::fake('public');

    Livewire::test(AsHost::class)
        ->set('data.scan', UploadedFile::fake()->image('scan.png'))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists(AsOrder::first()->scan);
});
