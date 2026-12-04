<?php

declare(strict_types=1);

use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Core\State\StateContainer;
use NyonCode\WireCore\Modals\Modal;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;

// ─── Basic Modal ───────────────────────────────────────────────────────────

it('has no modal by default', function () {
    expect(Action::make('test')->hasModal())->toBeFalse();
});

it('can require confirmation', function () {
    $action = Action::make('delete')->requiresConfirmation();

    expect($action->hasModal())->toBeTrue()
        ->and($action->isConfirmationRequired())->toBeTrue();
});

// ─── Modal Heading & Description ───────────────────────────────────────────

it('can set modal heading', function () {
    $action = Action::make('delete')
        ->requiresConfirmation()
        ->modalHeading('Opravdu smazat?');

    expect($action->getModalHeading())->toBe('Opravdu smazat?');
});

it('supports dynamic modal heading via closure', function () {
    $action = Action::make('delete')
        ->requiresConfirmation()
        ->modalHeading(fn ($record) => "Smazat {$record->name}?");

    $record = (object) ['name' => 'Jan'];
    expect($action->getModalHeading($record))->toBe('Smazat Jan?');
});

it('can set modal description', function () {
    $action = Action::make('delete')
        ->requiresConfirmation()
        ->modalDescription('Tato akce je nevratná.');

    expect($action->getModalDescription())->toBe('Tato akce je nevratná.');
});

// ─── Modal Icon ────────────────────────────────────────────────────────────

it('can set modal icon', function () {
    $action = Action::make('delete')
        ->requiresConfirmation()
        ->modalIcon('trash', 'danger');

    expect($action->getModalIcon())->toBe('trash')
        ->and($action->getModalIconColor())->toBe('danger');
});

// ─── Modal Labels ──────────────────────────────────────────────────────────

it('can set modal submit label', function () {
    $action = Action::make('archive')
        ->requiresConfirmation()
        ->modalSubmitActionLabel('Archivovat');

    expect($action->getModalSubmitActionLabel())->toBe('Archivovat');
});

it('can set modal cancel label', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->modalCancelActionLabel('Zpět');

    expect($action->getModalCancelActionLabel())->toBe('Zpět');
});

it('can set wizard previous, next and saving labels', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->modalPreviousActionLabel('Předchozí')
        ->modalNextActionLabel('Pokračovat')
        ->modalSavingLabel('Ukládám…');

    expect($action->getModalPreviousActionLabel())->toBe('Předchozí')
        ->and($action->getModalNextActionLabel())->toBe('Pokračovat')
        ->and($action->getModalSavingLabel())->toBe('Ukládám…');
});

it('falls back to translated wizard navigation labels', function () {
    $action = Action::make('test')->requiresConfirmation();

    expect($action->getModalPreviousActionLabel())->toBe('Back')
        ->and($action->getModalNextActionLabel())->toBe('Next')
        ->and($action->getModalSavingLabel())->toBe('Saving...');
});

it('exposes wizard navigation labels through the modal config', function () {
    $config = Action::make('test')
        ->requiresConfirmation()
        ->modalPreviousActionLabel('Předchozí')
        ->modalNextActionLabel('Pokračovat')
        ->modalSavingLabel('Ukládám…')
        ->getModalConfig();

    expect($config['previousLabel'])->toBe('Předchozí')
        ->and($config['nextLabel'])->toBe('Pokračovat')
        ->and($config['savingLabel'])->toBe('Ukládám…');
});

// ─── Modal Width ───────────────────────────────────────────────────────────

it('has default modal width', function () {
    $action = Action::make('test')->requiresConfirmation();

    expect($action->getModalWidth())->toBe('md');
});

it('can set custom modal width', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->modalWidth('xl');

    expect($action->getModalWidth())->toBe('xl');
});

// ─── Modal Behavior ────────────────────────────────────────────────────────

it('closes on click away by default', function () {
    $action = Action::make('test')->requiresConfirmation();

    expect($action->shouldCloseModalOnClickAway())->toBeTrue();
});

it('can disable close on click away', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->closeModalOnClickAway(false);

    expect($action->shouldCloseModalOnClickAway())->toBeFalse();
});

it('closes on escape by default', function () {
    $action = Action::make('test')->requiresConfirmation();

    expect($action->shouldCloseModalOnEscape())->toBeTrue();
});

it('can disable close on escape', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->closeModalOnEscape(false);

    expect($action->shouldCloseModalOnEscape())->toBeFalse();
});

// ─── Slide Over ────────────────────────────────────────────────────────────

it('is not slide over by default', function () {
    $action = Action::make('test')->requiresConfirmation();

    expect($action->isSlideOver())->toBeFalse();
});

it('can be slide over', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->slideOver();

    expect($action->isSlideOver())->toBeTrue();
});

it('can be slide over on mobile only', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->slideOverOnMobile();

    expect($action->isSlideOverOnMobile())->toBeTrue();
});

// ─── Form Modal ────────────────────────────────────────────────────────────

it('has no form modal by default', function () {
    expect(Action::make('test')->hasFormModal())->toBeFalse();
});

it('can set form via component array', function () {
    $action = Action::make('edit')
        ->requiresConfirmation()
        ->form([
            TextInput::make('reason'),
        ]);

    expect($action->hasFormModal())->toBeTrue()
        ->and($action->hasFormInstance())->toBeTrue();
});

it('supports dynamic form fields via closure', function () {
    $action = Action::make('edit')
        ->requiresConfirmation()
        ->form(fn ($record) => [
            TextInput::make('name'),
        ]);

    expect($action->hasFormModal())->toBeTrue()
        ->and($action->hasFormInstance())->toBeTrue();

    $record = (object) ['name' => 'Jan'];
    $form = $action->getFormInstance(context: $record);
    expect($form)->toBeInstanceOf(Form::class);
});

it('uses tableState for modal form state when bound to a table livewire component', function () {
    $component = new class extends Component
    {
        public StateContainer $tableState;

        public function render(): string
        {
            return <<<'BLADE'
<div></div>
BLADE;
        }
    };

    $component->tableState = new StateContainer([
        'modal' => [
            'action' => [
                'formData' => [],
            ],
        ],
    ]);

    $action = Action::make('edit')
        ->requiresConfirmation()
        ->form([
            TextInput::make('reason'),
        ]);

    $form = $action->getFormInstance($component);

    expect($form)->toBeInstanceOf(Form::class);

    $fields = $form->getFlatComponents();

    expect($fields)->toHaveCount(1)
        ->and($fields[0]->getStatePath())->toBe('tableState.modal.action.formData.reason');
});

it('keeps modal form fields deferred unless a field opts into live', function () {
    // Forcing live on the whole form re-renders the component per keystroke
    // pause; the morph races further typing and erases it. Submit works
    // deferred because Livewire sends dirty wire:model values with the call.
    $action = Action::make('edit')
        ->requiresConfirmation()
        ->form([
            TextInput::make('reason'),
            TextInput::make('category')->live(),
        ]);

    [$reason, $category] = $action->getFormInstance()->getFlatComponents();
    assert($reason instanceof TextInput && $category instanceof TextInput);

    expect($reason->isLive())->toBeFalse()
        ->and($reason->getWireModelModifier())->toBe('')
        ->and($category->isLive())->toBeTrue();
});

// ─── Form Validation ──────────────────────────────────────────────────────

it('can set form validation rules', function () {
    $action = Action::make('submit')
        ->requiresConfirmation()
        ->form([
            TextInput::make('reason'),
        ])
        ->formValidation(['reason' => 'required|min:10']);

    // getFormValidation() prefixes keys with 'actionModalFormData.'
    expect($action->getFormValidation())->toHaveKey('actionModalFormData.reason');

    // getRawFormValidation() returns unprefixed keys
    expect($action->getRawFormValidation())->toHaveKey('reason');
});

// ─── Multiple Steps ────────────────────────────────────────────────────────

it('has no steps by default', function () {
    expect(Action::make('test')->hasMultipleSteps())->toBeFalse();
});

// ─── Modal Config ──────────────────────────────────────────────────────────

it('generates modal config array', function () {
    $action = Action::make('delete')
        ->requiresConfirmation()
        ->modalHeading('Smazat?')
        ->modalDescription('Nevratná akce.')
        ->modalIcon('trash', 'danger');

    $config = $action->getModalConfig();

    expect($config)->toBeArray()
        ->and($config)->toHaveKey('heading')
        ->and($config['heading'])->toBe('Smazat?');
});

// ─── Sticky Footer/Header ─────────────────────────────────────────────────

it('can set sticky footer', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->stickyFooter();

    $config = $action->getModalConfig();
    expect($config['stickyFooter'])->toBeTrue();
});

it('can set sticky header', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->stickyHeader();

    $config = $action->getModalConfig();
    expect($config['stickyHeader'])->toBeTrue();
});

it('can set max height', function () {
    $action = Action::make('test')
        ->requiresConfirmation()
        ->modalMaxHeight('80vh');

    $config = $action->getModalConfig();
    expect($config['maxHeight'])->toBe('80vh');
});

// ─── Mobile presentation ───────────────────────────────────────────────────

it('presents as a bottom sheet on a phone unless the action says otherwise', function () {
    config(['wire-core.modals.mobile' => 'sheet']);

    expect(Action::make('a')->isSlideOverOnMobile())->toBeTrue()
        ->and(Action::make('a')->isFullScreenOnMobile())->toBeFalse()
        ->and(Action::make('a')->fullScreenOnMobile()->isSlideOverOnMobile())->toBeFalse()
        ->and(Action::make('a')->fullScreenOnMobile()->isFullScreenOnMobile())->toBeTrue();
});

it('keeps the floating dialog with dialogOnMobile(), and gives the default back with dialogOnMobile(false)', function () {
    config(['wire-core.modals.mobile' => 'full-screen']);

    $dialog = Action::make('a')->dialogOnMobile();
    $back = Action::make('a')->dialogOnMobile()->dialogOnMobile(false);

    expect($dialog->isSlideOverOnMobile())->toBeFalse()
        ->and($dialog->isFullScreenOnMobile())->toBeFalse()
        ->and($back->isFullScreenOnMobile())->toBeTrue();
});

it('follows a config that keeps the dialog', function () {
    config(['wire-core.modals.mobile' => 'dialog']);

    expect(Action::make('a')->isSlideOverOnMobile())->toBeFalse()
        ->and(Action::make('a')->isFullScreenOnMobile())->toBeFalse()
        ->and(Action::make('a')->slideOverOnMobile()->isSlideOverOnMobile())->toBeTrue();
});

it('leaves the default alone for a modal object that did not ask for full screen', function () {
    config(['wire-core.modals.mobile' => 'sheet']);

    expect(Action::make('a')->modal(Modal::make())->isSlideOverOnMobile())->toBeTrue()
        ->and(Action::make('a')->modal(Modal::make()->fullScreenOnMobile())->isFullScreenOnMobile())->toBeTrue();
});

it('keeps doesRequireConfirmation() as a deprecated alias of isConfirmationRequired()', function () {
    $action = \NyonCode\WireCore\Actions\Action::make('delete')->requiresConfirmation();

    expect(expectDeprecation(fn () => $action->doesRequireConfirmation(), 'Action::doesRequireConfirmation', 'Action::isConfirmationRequired'))->toBeTrue();
});
