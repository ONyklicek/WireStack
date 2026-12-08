<?php

declare(strict_types=1);

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Support\HtmlString;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Infolists\Components\TextEntry;
use NyonCode\WireForms\Components\TextInput;

/*
 * `modalContent()` — markup of the action's own in the modal body.
 *
 * The audit trail action needed it and had none: a slide-over with a heading
 * and nothing else is, to the modal runtime, a bare confirmation, so it drew
 * "Are you sure you want to perform this action?" and a Confirm button that ran
 * nothing. Content makes the modal show something, and showing is read-only.
 */

it('has no content by default', function () {
    $action = Action::make('show');

    expect($action->hasModalContent())->toBeFalse()
        ->and($action->getModalContent())->toBeNull()
        ->and($action->hasModal())->toBeFalse();
});

it('opens a modal once content is set', function () {
    $action = Action::make('show')->modalContent(new HtmlString('<p>body</p>'));

    expect($action->hasModal())->toBeTrue()
        ->and($action->hasModalContent())->toBeTrue()
        ->and((string) $action->getModalContent()->toHtml())->toBe('<p>body</p>');
});

it('clears the content again without opening a modal', function () {
    $action = Action::make('show')->modalContent(null);

    expect($action->hasModal())->toBeFalse()
        ->and($action->hasModalContent())->toBeFalse();
});

it('hands a closure the action record', function () {
    $action = Action::make('show')
        ->modalContent(fn (mixed $record) => new HtmlString('<p>'.$record['name'].'</p>'));

    expect($action->getModalContent(['name' => 'Ada'])->toHtml())->toBe('<p>Ada</p>');
});

it('draws nothing for a closure that returns no Htmlable', function () {
    $action = Action::make('show')->modalContent(fn () => '<p>raw</p>');

    expect($action->getModalContent(['name' => 'Ada']))->toBeNull();
});

it('is not a confirmation, so it asks nothing', function () {
    $action = Action::make('show')
        ->modalHeading('History')
        ->modalContent(new HtmlString('<p>body</p>'));

    $config = $action->getModalConfig();

    expect($action->isConfirmationRequired())->toBeFalse()
        ->and($action->getModalDescription())->toBeNull()
        ->and($config['isConfirmation'])->toBeFalse()
        ->and($config['hasContent'])->toBeTrue()
        ->and($config['isReadOnly'])->toBeTrue();
});

it('is read-only alone and with an infolist, but not beside a form', function () {
    $content = new HtmlString('<p>body</p>');

    expect(Action::make('a')->modalContent($content)->isReadOnlyModal())->toBeTrue()
        ->and(Action::make('b')->infolist([TextEntry::make('name')])->isReadOnlyModal())->toBeTrue()
        ->and(Action::make('c')->modalContent($content)->form([TextInput::make('note')])->isReadOnlyModal())->toBeFalse()
        ->and(Action::make('d')->requiresConfirmation()->isReadOnlyModal())->toBeFalse()
        ->and(Action::make('e')->requiresConfirmation()->getModalConfig()['isReadOnly'])->toBeFalse();
});

it('hands a view over as finished markup, so a partial cannot print it escaped', function () {
    // A view is Renderable, and Laravel renders a Renderable in a view's data to
    // a plain string — which `{{ }}` then escapes. The audit trail printed its
    // own HTML as text that way.
    $action = Action::make('show')->modalContent(fn () => view('wire-core::audit.trail', ['entries' => []]));

    $content = $action->getModalContent();

    expect($content)->toBeInstanceOf(HtmlString::class)
        ->and($content)->not->toBeInstanceOf(Renderable::class)
        ->and($content->toHtml())->toContain(__('wire-core::audit.no_entries'));
});
