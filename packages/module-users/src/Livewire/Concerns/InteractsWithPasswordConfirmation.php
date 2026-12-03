<?php

declare(strict_types=1);

namespace NyonCode\WireModuleUsers\Livewire\Concerns;

use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;

/**
 * A dialog that asks for the account's own password before something with no
 * undo — ending the other sessions, closing the account.
 *
 * The opening, the closing and the one field were written out twice, word for
 * word; what the confirmed step then *does* stays with each card. Opened
 * empty and emptied again on the way out: a password must not wait in a closed
 * dialog, nor already be there when a mis-click reopens it.
 *
 * The host composes `WithForms` and reads `$this->data['password']`.
 */
trait InteractsWithPasswordConfirmation
{
    /** Whether the confirmation dialog is open. Public: it survives the round trip. */
    public bool $confirming = false;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** Livewire calls this for the trait, on mount. */
    public function mountInteractsWithPasswordConfirmation(): void
    {
        $this->data = $this->form->getInitialState();
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                TextInput::make('password')
                    ->label(__('wire-module-users::messages.password'))
                    ->password()
                    ->revealable()
                    ->required()
                    ->rules(['current_password']),
            ]);
    }

    public function confirm(): void
    {
        $this->clearPassword();

        $this->confirming = true;
    }

    public function cancel(): void
    {
        $this->confirming = false;

        $this->clearPassword();
    }

    private function clearPassword(): void
    {
        $this->data = $this->form->getInitialState();
        $this->form->fill($this->data);
    }
}
