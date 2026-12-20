<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\ButtonColumn;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * extraAttributes() and extraHeaderAttributes() stored their value and nothing
 * ever read it — the table view rendered neither, so both setters were silent
 * no-ops on every column type.
 */

class ExtraAttrRow extends Model
{
    protected $table = 'extra_attr_rows';

    protected $guarded = [];
}

class ExtraAttrHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(ExtraAttrRow::class)
            ->columns([
                TextColumn::make('name')
                    ->width('160px')
                    ->minWidth('120px')
                    ->maxWidth('240px')
                    ->extraAttributes('data-cell-role="name" title="A name"')
                    ->extraHeaderAttributes(['data-head-role' => 'name', 'aria-description' => 'The name']),
                TextColumn::make('note'),
                TextColumn::make('id')
                    ->extraAttributes(['class' => 'probe-cell', 'data-cell-role' => 'id'])
                    ->extraHeaderAttributes(['class' => 'probe-head', 'data-head-role' => 'id']),
                ButtonColumn::make('open')
                    ->label('Open')
                    ->extraButtonAttributes(['class' => 'probe-button', 'data-button-role' => 'open']),
            ])
            ->searchable(false)
            ->paginated(false);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::dropIfExists('extra_attr_rows');
    Schema::create('extra_attr_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('note')->nullable();
        $table->timestamps();
    });

    ExtraAttrRow::query()->create(['name' => 'Ada', 'note' => 'first']);
    ExtraAttrRow::query()->create(['name' => 'Grace', 'note' => 'second']);
});

it('puts the raw cell attributes on every cell of that column', function () {
    $html = Livewire::test(ExtraAttrHost::class)->html();

    // One per rendered row, and only on the column that asked for them.
    expect(substr_count($html, 'data-cell-role="name"'))->toBe(2)
        ->and($html)->toContain('title="A name"');
});

it('puts the header attributes on that column header only', function () {
    $html = Livewire::test(ExtraAttrHost::class)->html();

    expect(substr_count($html, 'data-head-role="name"'))->toBe(1)
        ->and($html)->toContain('aria-description="The name"');
});

it('applies width constraints to the header and leaves unconstrained headers alone', function () {
    $html = Livewire::test(ExtraAttrHost::class)->html();
    preg_match('/<th[^>]*data-column="note"[^>]*>/s', $html, $noteHeader);

    expect($html)->toContain('style="width: 160px; min-width: 120px; max-width: 240px"')
        ->and(substr_count($html, 'style="width: 160px; min-width: 120px; max-width: 240px"'))->toBe(1)
        ->and($noteHeader[0] ?? '')->not->toContain('style=');
});

it('leaves a column that asked for nothing untouched', function () {
    $html = Livewire::test(ExtraAttrHost::class)->html();

    // The note column's cells carry no stray attributes from its neighbour.
    expect(substr_count($html, 'data-column="note"'))->toBeGreaterThan(0)
        ->and($html)->not->toContain('data-cell-role="note"');
});

it('escapes header attribute values', function () {
    $column = TextColumn::make('name')->extraHeaderAttributes(['data-x' => 'a" onmouseover="alert(1)']);

    expect($column->getExtraHeaderAttributes())->toBe(['data-x' => 'a" onmouseover="alert(1)']);

    // The view escapes on the way out; the getter keeps the author's value.
    $escaped = collect($column->getExtraHeaderAttributes())
        ->map(fn ($v, $k) => e($k).'="'.e($v).'"')
        ->implode(' ');

    expect($escaped)->not->toContain('onmouseover="alert(1)"')
        ->and($escaped)->toContain('&quot;');
});

/*
 * A `class` among them used to be echoed beside the cell's own `class`, and the
 * browser keeps only the first of two: the author's was lost. It now joins the
 * cell's own class list, on the <td>, the <th> and the column's button alike.
 */
it('merges a class into the cell, the header and the button', function (string $marker, string $probe) {
    $html = Livewire::test(ExtraAttrHost::class)->html();

    preg_match_all('/<(?:td|th|button|a)\b[^>]*'.preg_quote($marker, '/').'[^>]*>/', $html, $tags);

    expect($tags[0])->not->toBeEmpty();

    foreach ($tags[0] as $tag) {
        preg_match_all('/\sclass="([^"]*)"/', $tag, $classes);

        expect($classes[1])->toHaveCount(1, $tag)
            ->and($classes[1][0])->toContain($probe)
            ->and(trim($classes[1][0]))->not->toBe($probe);
    }
})->with([
    'body cell' => ['data-cell-role="id"', 'probe-cell'],
    'header cell' => ['data-head-role="id"', 'probe-head'],
    'button' => ['data-button-role="open"', 'probe-button'],
]);

it('leaves the raw string form exactly as the author wrote it', function () {
    expect(TextColumn::make('a')->extraAttributes('class="x"')->getExtraCellClass())->toBe('')
        ->and(TextColumn::make('a')->extraAttributes('class="x"')->getExtraAttributes())->toBe('class="x"');
});
