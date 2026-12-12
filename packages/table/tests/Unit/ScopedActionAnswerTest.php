<?php

declare(strict_types=1);

use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use NyonCode\WireTable\Support\ScopedActionAnswer;

/**
 * The record of "before" an action's answer is checked against.
 */
function saaPage(): array
{
    return ['1' => (object) ['kind' => 'a'], '2' => (object) ['kind' => 'b']];
}

it('keeps the full render when the view cannot be compared', function () {
    // A value serialize() refuses — a closure — leaves nothing to compare.
    expect(ScopedActionAnswer::view([], ['callback' => fn () => null]))->toBeNull()
        ->and(ScopedActionAnswer::before(saaPage(), collect(), null, [], ['callback' => fn () => null], 'm', ['1']))->toBeNull();
});

it('leaves selection, modal and poll state out of the view', function () {
    expect(ScopedActionAnswer::view(['search' => 'x', 'selection' => [1], 'modal' => [2], 'polling' => [3]], []))
        ->toBe(ScopedActionAnswer::view(['search' => 'x'], []))
        ->and(ScopedActionAnswer::view(['search' => 'y'], []))->not->toBe(ScopedActionAnswer::view(['search' => 'x'], []));
});

it('tells the place of a page for every paginator', function (Closure $records, Closure $moved) {
    expect(ScopedActionAnswer::shape(saaPage(), $records(), null))
        ->toBe(ScopedActionAnswer::shape(saaPage(), $records(), null))
        ->not->toBe(ScopedActionAnswer::shape(saaPage(), $moved(), null));
})->with([
    'length-aware' => [fn () => new LengthAwarePaginator([], 12, 5, 1), fn () => new LengthAwarePaginator([], 11, 5, 1)],
    'simple' => [fn () => new Paginator([1, 2, 3], 2, 1), fn () => new Paginator([1, 2], 2, 1)],
    'cursor' => [fn () => new CursorPaginator([1, 2, 3], 2, null), fn () => new CursorPaginator([1, 2, 3], 2, new Cursor(['id' => 2]))],
]);

it('tells a page without a paginator by its rows and groups alone', function () {
    $page = saaPage();
    $regrouped = ['1' => (object) ['kind' => 'b'], '2' => (object) ['kind' => 'b']];

    expect(ScopedActionAnswer::shape($page, collect(), 'kind'))->not->toBe(ScopedActionAnswer::shape($regrouped, collect(), 'kind'))
        ->and(ScopedActionAnswer::shape($page, collect(), null))->toBe(ScopedActionAnswer::shape($regrouped, collect(), null));
});

it('keeps the page own keys of the rows the action named', function () {
    $before = ScopedActionAnswer::before([1 => (object) [], 2 => (object) [], 3 => (object) []], collect(), null, [], [], 'm', ['2', '9']);

    expect($before->affected)->toBe([2])
        ->and($before->holds($before->shape, $before->view))->toBeTrue()
        ->and($before->holds($before->shape, null))->toBeFalse();
});
