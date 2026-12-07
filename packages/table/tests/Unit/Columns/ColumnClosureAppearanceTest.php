<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireTable\Columns\BadgeColumn;
use NyonCode\WireTable\Columns\RatingColumn;
use NyonCode\WireTable\Columns\TagsColumn;
use NyonCode\WireTable\Columns\TextColumn;
use Workbench\App\Models\User;

/*
 * `color()`, `prefix()` and `suffix()` on a column take a Closure given the
 * row, as `iconColor()` always did — through the canonical concerns rather
 * than a column-local copy.
 */

it('colours the icon per row from a color() Closure, on both render paths', function () {
    $column = TextColumn::make('name')
        ->icon('check-circle')
        ->color(fn (User $record) => $record->name === 'Ada' ? Color::Success : 'danger');

    $ada = new User(['name' => 'Ada']);
    $grace = new User(['name' => 'Grace']);

    expect($column->renderCell($ada))->toContain('emerald')
        ->and($column->renderCellFast($grace))->toContain('red')
        ->and($column->renderCellFast($ada))->toContain('emerald')
        ->and($column->getColor($ada))->toBe('success')
        ->and($column->getColor())->toBeNull();
});

it('renders a literal colour exactly as before', function () {
    $record = new User(['name' => 'Ada']);
    $column = TextColumn::make('name')->icon('check-circle')->color(Color::Primary);

    expect($column->getColor())->toBe('primary')
        ->and($column->renderCellFast($record))->toBe($column->renderCell($record))
        ->and($column->renderCell($record))->toContain('primary');
});

it('resolves prefix and suffix Closures per row', function () {
    $column = TextColumn::make('name')
        ->prefix(fn (?User $record) => $record?->name === 'Ada' ? '★ ' : '')
        ->suffix(fn () => ' (user)');

    expect($column->formatValue('Ada', new User(['name' => 'Ada'])))->toBe('★ Ada (user)')
        ->and($column->formatValue('Grace', new User(['name' => 'Grace'])))->toBe('Grace (user)')
        ->and($column->getSuffix())->toBe(' (user)')
        ->and(TextColumn::make('price')->prefix('$')->suffix(' USD')->formatValue('5', new User))->toBe('$5 USD');
});

it('colours a rating column per row through the column colour', function () {
    $column = RatingColumn::make('score')->color(fn (User $record) => $record->name === 'Ada' ? 'danger' : null);

    expect($column->renderCell((new User)->forceFill(['name' => 'Ada', 'score' => 3])))->toContain('red')
        ->and($column->renderCell((new User)->forceFill(['name' => 'Grace', 'score' => 3])))->toContain('amber')
        ->and(RatingColumn::make('score')->renderCell((new User)->forceFill(['score' => 3])))->toContain('amber');
});

it('takes a Closure for a header action URL', function () {
    expect(HeaderAction::make('docs')->url(fn () => 'https://example.test/docs')->getUrl())->toBe('https://example.test/docs')
        ->and(HeaderAction::make('docs')->url('/x')->getUrl())->toBe('/x')
        ->and(HeaderAction::make('docs')->getUrl())->toBeNull();
});

it('lets a color() Closure answer per row on the state-coloured columns', function (string $class) {
    $paid = new class extends Model
    {
        protected $guarded = [];
    };
    $paid->forceFill(['id' => 1, 'status' => 'x', 'paid' => true]);
    $open = (clone $paid)->forceFill(['id' => 2, 'paid' => false]);

    $column = $class::make('status')->color(fn ($record) => $record->paid ? 'success' : 'danger');

    expect($column->renderCell($paid))->toContain('emerald')->not->toContain('red-')
        ->and($column->renderCell($open))->toContain('red-')->not->toContain('emerald')
        ->and($column->getColor())->toBeNull();
})->with([
    // Keyed: an unkeyed pair of class-strings reads as a [class, method]
    // callable to the Pest that runs with Laravel 12.
    'badge' => [BadgeColumn::class],
    'tags' => [TagsColumn::class],
]);
