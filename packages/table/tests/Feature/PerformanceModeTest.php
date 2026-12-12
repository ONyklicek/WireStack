<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Support\LayoutRenderPlan;
use NyonCode\WireTable\Table;

/*
 * Table::performanceMode(): an attribute on the <table> and the rules that key
 * off it, and nothing else. What it does to the browser — rows on layers of
 * their own, no transitions, a cheaper Tab — only a browser can say:
 * workbench/scripts/verify-performance-mode.mjs.
 */
class PmRow extends Model
{
    protected $table = 'pm_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class PmTable extends Component
{
    use WithTable;

    /** null: no call at all — the shape every table had before the mode existed. */
    public ?bool $mode = null;

    public function table(Table $table): Table
    {
        $table
            ->model(PmRow::class)
            ->paginated(false)
            ->gestures()
            ->fillHandle()
            ->selectable()
            ->columns([
                TextColumn::make('name')->pinned(),
                TextInputColumn::make('note'),
            ]);

        if ($this->mode !== null) {
            $table->performanceMode($this->mode);
        }

        return $table;
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

/** The rendered table with the per-request noise (component ids, hashes) taken out. */
function pmHtml(?bool $mode): string
{
    $html = Livewire::test(PmTable::class, ['mode' => $mode])->html();

    return preg_replace(['/wire:id="[^"]*"/', '/wire:snapshot="[^"]*"/', '/-[0-9a-f]{8,12}(?![0-9a-f])/'], ['', '', '-x'], $html);
}

beforeEach(function () {
    Schema::create('pm_rows', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('note')->nullable();
    });

    PmRow::insert([['id' => 1, 'name' => 'Alpha', 'note' => 'a'], ['id' => 2, 'name' => 'Beta', 'note' => null]]);
});

afterEach(function () {
    Schema::dropIfExists('pm_rows');
});

it('is off unless asked for, and a table setting beats the config default', function () {
    expect((new Table)->usesPerformanceMode())->toBeFalse()
        ->and((new Table)->performanceMode()->usesPerformanceMode())->toBeTrue();

    config()->set('wire-table.defaults.performance_mode', true);

    expect((new Table)->usesPerformanceMode())->toBeTrue()
        ->and((new Table)->performanceMode(false)->usesPerformanceMode())->toBeFalse();
});

it('returns the table, so it chains', function () {
    $table = new Table;

    expect($table->performanceMode())->toBe($table);
});

it('hands the decision to the render plan', function () {
    expect(LayoutRenderPlan::resolve((new Table)->performanceMode())->performanceMode)->toBeTrue()
        ->and(LayoutRenderPlan::resolve(new Table)->performanceMode)->toBeFalse();
});

it('marks the table and ships the rules that key off the mark, once', function () {
    $html = Livewire::test(PmTable::class, ['mode' => true])->html();

    expect($html)->toContain('<table data-wire-performance-mode')
        ->and(substr_count($html, 'table[data-wire-performance-mode] > tbody > tr'))->toBe(1)
        ->and($html)->toContain('will-change: opacity')
        ->and($html)->toContain('transition: none !important');
});

it('renders a table without it byte for byte as before', function () {
    $untouched = pmHtml(null);

    // Switched off explicitly is the same table as never asked.
    expect(pmHtml(false))->toBe($untouched)
        // Neither the mark nor its rules, nor a stray byte where they would go:
        // the tag opens exactly as it did before the mode existed.
        ->and($untouched)->not->toContain('data-wire-performance-mode')
        ->and($untouched)->toContain("<table\n");
});

it('changes nothing but the mark and its rules', function () {
    $off = pmHtml(false);
    $on = pmHtml(true);

    // Whitespace aside: the included partial brings its own line breaks.
    $squash = fn (string $html): string => preg_replace('/\s+/', ' ', $html);
    $stripped = preg_replace(['/ data-wire-performance-mode/', '/<style>\s*table\[data-wire-performance-mode\].*?<\/style>/s'], '', $on);

    expect($on)->not->toBe($off)
        ->and($squash($stripped))->toBe($squash($off));
});

it('applies the project-wide default from config', function () {
    config()->set('wire-table.defaults.performance_mode', true);

    expect(Livewire::test(PmTable::class)->html())->toContain('<table data-wire-performance-mode');
});
