<?php

declare(strict_types=1);

use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\HeaderAction;

/*
 * The table's header and bulk buttons are sized by the shared button scale.
 *
 * Each view used to carry a `match` of its own — two scales, neither of them the
 * one every other button uses, so a `->size('lg')` header action was a
 * different size from an `lg` action anywhere else.
 */
it('sizes a header action button from the shared scale', function (string $size) {
    $action = HeaderAction::make('export')->label('Export')->size($size);

    $html = view('wire-table::tables.actions.header-action', ['action' => $action])->render();

    expect($html)->toContain($action->getButtonClasses());
})->with(['xs', 'sm', 'md', 'lg']);

it('sizes a bulk action button from the shared scale', function (string $size) {
    $action = BulkAction::make('archive')->label('Archive')->size($size);

    $html = view('wire-table::tables.actions.bulk-action', ['action' => $action])->render();

    expect($html)->toContain($action->getButtonClasses());
})->with(['xs', 'sm', 'md', 'lg']);
