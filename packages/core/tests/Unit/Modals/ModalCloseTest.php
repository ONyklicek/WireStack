<?php

declare(strict_types=1);

use NyonCode\WireCore\Exceptions\ModalCloseException;
use NyonCode\WireCore\Modals\Html\Confirmation;
use NyonCode\WireCore\Modals\Html\Modal;
use NyonCode\WireCore\Modals\Html\SlideOver;
use NyonCode\WireCore\Modals\Support\ModalClose;

it('builds the close call', function (?string $action, ?string $island, ?string $expected) {
    expect(ModalClose::call($action, $island))->toBe($expected);
})->with([
    'no action' => [null, null, null],
    'empty action' => ['', 'action-modals', null],
    'whole component' => ['unmountAction', null, '$wire.unmountAction()'],
    'into an island' => ['closeActionModal', 'action-modals', "\$wire.\$island('action-modals').closeActionModal()"],
]);

it('refuses what is not a plain name', function (string $action, ?string $island) {
    ModalClose::call($action, $island);
})->with([
    'code as the action' => ['close(); alert(1)', null],
    'a quote in the island' => ['closeActionModal', "x').evil('"],
])->throws(ModalCloseException::class);

it('aims every dismissal of a shell at the island it names', function (string $shell) {
    $html = (new $shell(heading: 'H', closeAction: 'closeActionModal', closeIsland: 'action-modals'))->toHtml();

    // Escape, backdrop, X — each in its own attribute, all the same call.
    expect(substr_count($html, '$wire.$island(&#039;action-modals&#039;).closeActionModal()'))->toBeGreaterThanOrEqual(3)
        ->and($html)->not->toContain('$wire.closeActionModal()');
})->with([
    'modal' => [Modal::class],
    'slide-over' => [SlideOver::class],
    'confirmation' => [Confirmation::class],
]);

it('closes the whole component when no island is named', function () {
    expect((new Modal(heading: 'H', closeAction: 'unmountAction'))->toHtml())
        ->toContain('$wire.unmountAction()')
        ->not->toContain('$island');
});
