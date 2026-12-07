<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\CheckboxColumn;
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Columns\ToggleColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * An editable cell the server rejected shows it in the `danger` role — the
 * border, ring or track Alpine switches on, and the message under it — and a
 * saved text cell flashes in `success`. Both are written into the row once, at
 * render, so re-pointing a role re-colours every row.
 */

class EcscRow extends Model
{
    protected $table = 'ecsc_rows';

    protected $guarded = [];
}

class EcscComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(EcscRow::class)
            ->paginated(false)
            ->columns([
                TextInputColumn::make('name'),
                SelectColumn::make('status')->options(['open' => 'Open', 'done' => 'Done']),
                CheckboxColumn::make('paid'),
                ToggleColumn::make('active'),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('ecsc_rows', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('status')->default('open');
        $table->boolean('paid')->default(false);
        $table->boolean('active')->default(false);
        $table->timestamps();
    });

    EcscRow::query()->create(['name' => 'Ada']);
});

afterEach(fn () => Schema::dropIfExists('ecsc_rows'));

it('draws a rejected cell in red and a saved one in emerald by default', function () {
    $html = Livewire::test(EcscComponent::class)->html();

    expect($html)->toContain('!border-red-500 focus:!border-red-500 focus:!ring-red-500')
        ->toContain('text-red-600 dark:text-red-400')
        ->toContain('ring-2 !ring-red-500')
        ->toContain('!bg-red-100 dark:!bg-red-900/30 !ring-red-500')
        ->toContain('!border-emerald-500 focus:!border-emerald-500 focus:!ring-emerald-500');
});

it('re-colours every editable cell when the roles are re-pointed', function () {
    config()->set('wire-core.colors', ['danger' => 'rose', 'success' => 'teal']);

    $html = Livewire::test(EcscComponent::class)->html();

    expect($html)->toContain('!border-rose-500 focus:!border-rose-500 focus:!ring-rose-500')
        ->toContain('text-rose-600 dark:text-rose-400')
        ->toContain('ring-2 !ring-rose-500')
        ->toContain('!bg-rose-100 dark:!bg-rose-900/30 !ring-rose-500')
        ->toContain('!border-teal-500 focus:!border-teal-500 focus:!ring-teal-500')
        ->not->toMatch('/(?<![\w-])(?:[\w-]+:)*(?:border|ring|text|bg)-(?:red|green|emerald)-\d/');
});
