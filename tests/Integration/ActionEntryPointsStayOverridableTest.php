<?php

declare(strict_types=1);

use NyonCode\WireCore\Actions\Concerns\InteractsWithActions;
use NyonCode\WireCore\Actions\Concerns\InteractsWithHalt;
use NyonCode\WireForms\Concerns\WithActions;
use NyonCode\WirePanels\Pages\Concerns\HostsPageActions;
use NyonCode\WireTable\Concerns\InteractsWithTableActions;
use NyonCode\WireTable\Concerns\InteractsWithTableModals;
use NyonCode\WireTable\Concerns\WithTable;

/*
 * The action entry points return the file an action hands back (a download), so
 * they return `Response|null` now, where they used to return nothing. That type
 * stays in the docblock, not in the signature: these methods were `: void`, the
 * traits sit in classes an application extends (a panel page, its own table
 * component), and a subclass that overrides one with `: void` is a fatal
 * "must be compatible" error against `: ?Response`. Without a declared type the
 * override still loads.
 */
dataset('action entry points', [
    [InteractsWithActions::class, 'withHaltConfirmContext'],
    [InteractsWithHalt::class, 'submitHaltModal'],
    [InteractsWithHalt::class, 'resumeHalt'],
    [WithActions::class, 'mountPaletteAction'],
    [WithActions::class, 'mountAction'],
    [WithActions::class, 'callMountedAction'],
    [WithActions::class, 'runStandaloneAction'],
    [WithActions::class, 'resumeHalt'],
    [HostsPageActions::class, 'mountAction'],
    [InteractsWithTableActions::class, 'executeTableAction'],
    [InteractsWithTableModals::class, 'executeBulkAction'],
    [InteractsWithTableModals::class, 'submitActionModal'],
    [InteractsWithTableModals::class, 'executeHeaderActionWithData'],
    [InteractsWithTableModals::class, 'executeBulkActionWithData'],
    [WithTable::class, 'submitHaltModal'],
    [WithTable::class, 'executeHeaderAction'],
]);

it('declares no return type an override returning void would clash with', function (string $trait, string $method) {
    $reflection = new ReflectionMethod($trait, $method);

    expect($reflection->hasReturnType())->toBeFalse()
        ->and((string) $reflection->getDocComment())->toMatch('/@return (Response\|null|mixed)/');
})->with('action entry points');

it('loads a subclass that still overrides an entry point with void', function () {
    $parent = 'ActionEntryPointsTableHost'.bin2hex(random_bytes(4));
    $child = $parent.'Override';

    eval(str_replace('PARENT', $parent, <<<'PHP'
        class PARENT extends Livewire\Component
        {
            use NyonCode\WireTable\Concerns\WithTable;

            public function table(NyonCode\WireTable\Table $table): NyonCode\WireTable\Table
            {
                return $table;
            }

            public function render(): string
            {
                return '<div></div>';
            }
        }
        PHP));

    // The override an application wrote against the old `: void` signature.
    eval(str_replace(['CHILD', 'PARENT'], [$child, $parent], <<<'PHP'
        class CHILD extends PARENT
        {
            public function executeHeaderAction(string $actionName, bool $confirmed = false): void {}

            public function submitActionModal(): void {}
        }
        PHP));

    expect(is_subclass_of($child, $parent))->toBeTrue();
});
