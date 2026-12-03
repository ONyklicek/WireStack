<?php

declare(strict_types=1);

use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ModalFooterAction;

it('can be created via make()', function () {
    $action = ModalFooterAction::make('save');

    expect($action->getName())->toBe('save');
});

it('can set label', function () {
    $action = ModalFooterAction::make('save')->label('Uložit');

    expect($action->getLabel())->toBe('Uložit');
});

it('can set icon', function () {
    $action = ModalFooterAction::make('save')->icon('check');

    expect($action->getIcon())->toBe('check');
});

it('can set color', function () {
    $action = ModalFooterAction::make('cancel')->color('danger');

    expect($action->getColor())->toBe('danger');
});

it('has default gray color', function () {
    expect(ModalFooterAction::make('test')->getColor())->toBe('gray');
});

it('can be outlined', function () {
    $action = ModalFooterAction::make('cancel')->outlined();

    expect($action->isOutlined())->toBeTrue();
});

it('can set action callback', function () {
    $callback = fn () => null;
    $action = ModalFooterAction::make('custom')->action($callback);

    expect($action->getActionCallback())->toBe($callback);
});

it('can set position', function () {
    $action = ModalFooterAction::make('help')->position('after');

    expect($action->getPosition())->toBe('after');
});

it('has before position by default', function () {
    expect(ModalFooterAction::make('test')->getPosition())->toBe('before');
});

it('can close modal', function () {
    $action = ModalFooterAction::make('cancel')->closesModal();

    expect($action->shouldCloseModal())->toBeTrue();
});

it('can submit form', function () {
    $action = ModalFooterAction::make('save')->submitsForm();

    expect($action->shouldSubmitForm())->toBeTrue();
});

it('serializes to array', function () {
    $action = ModalFooterAction::make('save')
        ->label('Uložit')
        ->icon('check')
        ->color('primary');

    $array = $action->toArray();

    expect($array)->toBeArray()
        ->and($array['name'])->toBe('save')
        ->and($array['label'])->toBe('Uložit')
        ->and($array['icon'])->toBe('check')
        ->and($array['color'])->toBe('primary');
});

it('does not require confirmation by default', function () {
    $action = ModalFooterAction::make('preview');

    expect($action->needsConfirmation())->toBeFalse()
        ->and($action->getConfirmationMessage())->toBeNull()
        ->and($action->toArray()['confirmMessage'])->toBeNull();
});

it('requiresConfirmation uses the translated default message', function () {
    $action = ModalFooterAction::make('reset')->requiresConfirmation();

    expect($action->needsConfirmation())->toBeTrue()
        ->and($action->getConfirmationMessage())->toBe(trans('wire-core::actions.confirm_description'))
        ->and($action->toArray()['confirmMessage'])->toBe(trans('wire-core::actions.confirm_description'));
});

it('requiresConfirmation(false) turns confirmation back off', function () {
    $action = ModalFooterAction::make('reset')->requiresConfirmation()->requiresConfirmation(false);

    expect($action->needsConfirmation())->toBeFalse()
        ->and($action->getConfirmationMessage())->toBeNull();
});

it('confirm() requires confirmation with a custom message', function () {
    $action = ModalFooterAction::make('reset')->confirm('Opravdu resetovat?');

    expect($action->needsConfirmation())->toBeTrue()
        ->and($action->getConfirmationMessage())->toBe('Opravdu resetovat?')
        ->and($action->toArray()['confirmMessage'])->toBe('Opravdu resetovat?');
});

it('confirm(null) requires confirmation with the translated default message', function () {
    $action = ModalFooterAction::make('reset')->confirm();

    expect($action->needsConfirmation())->toBeTrue()
        ->and($action->getConfirmationMessage())->toBe(trans('wire-core::actions.confirm_description'));
});

// ─── Visibility, disabled and authorization ─────────────────────────────────

it('speaks the action visibility vocabulary, judged against the record', function () {
    $record = (object) ['locked' => true];

    $footer = ModalFooterAction::make('x')
        ->visible(fn ($r) => $r !== null)
        ->disabled(fn ($r) => $r->locked ?? false);

    expect($footer->isHidden())->toBeFalse()
        ->and($footer->isHidden($record))->toBeFalse()
        ->and($footer->isDisabled($record))->toBeTrue()
        ->and(ModalFooterAction::make('y')->hidden()->canExecute())->toBeFalse();
});

it('leaves out of the modal config a footer action the user may not run, and marks a disabled one', function () {
    $action = Action::make('edit')->modalFooterActions([
        ModalFooterAction::make('shown'),
        ModalFooterAction::make('gone')->hidden(),
        ModalFooterAction::make('frozen')->disabled(),
        ['name' => 'raw', 'label' => 'Raw'],
    ]);

    $config = $action->getModalConfig()['footerActions'];

    expect(array_column($config, 'name'))->toBe(['shown', 'frozen', 'raw'])
        ->and($config[0]['disabled'])->toBeFalse()
        ->and($config[1]['disabled'])->toBeTrue();
});
