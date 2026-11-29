<?php

declare(strict_types=1);

use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireCore\Actions\Support\MountActionClickResolver;

// A disabled action rendered as a live button or link: clickable, and (a link)
// navigating. Each surface renders it inert now.

it('renders a disabled URL action as an inert button, not a link', function () {
    $html = view('wire-core::actions.button', [
        'action' => Action::make('docs')->url('/docs')->disabled(),
        'record' => null,
        'click' => new MountActionClickResolver,
    ])->render();

    expect($html)->not->toContain('href="/docs"')
        ->and($html)->toContain('disabled aria-disabled="true"');
});

it('renders a disabled header action as a disabled button', function () {
    expect(HeaderAction::make('export')->disabled()->render())->toContain('disabled aria-disabled="true"')
        ->and(HeaderAction::make('export')->url('/export')->disabled()->render())->not->toContain('href="/export"')
        ->and(HeaderAction::make('export')->render())->not->toContain('aria-disabled');
});

it('renders a disabled bulk action as a disabled button', function () {
    expect(BulkAction::make('archive')->disabled()->render())->toContain('disabled aria-disabled="true"')
        ->and(BulkAction::make('archive')->render())->not->toContain('aria-disabled');
});
