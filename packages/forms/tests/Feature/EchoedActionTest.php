<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Foundation\Schema\EmptyState;
use NyonCode\WireForms\Concerns\WithActions;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * An action handed to a slot rather than a button tag — echoed in Blade, or put
 * in an empty state's button row — is drawn, and the button it draws runs the
 * action on the host that declares it. Both used to render nothing.
 */

class EchoedActionHost extends Component
{
    use WithActions;
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = [];

    public int $invited = 0;

    protected function actions(): array
    {
        return [$this->inviteAction()];
    }

    public function inviteAction(): Action
    {
        return Action::make('invite')
            ->label('Invite a teammate')
            ->action(function (): void {
                $this->invited++;
            });
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            EmptyState::make()
                ->heading('No team members yet')
                ->actions([$this->inviteAction()]),
        ]);
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <section data-testid="echoed">{{ $this->inviteAction() }}</section>
                {{ $this->form }}
            </div>
            BLADE;
    }
}

it('draws an echoed action and an empty state action as the button render() draws', function () {
    $html = Livewire::test(EchoedActionHost::class)->html();

    expect(substr_count($html, 'data-testid="action-invite"'))->toBe(2)
        ->and(substr_count($html, 'wire:click="mountAction(&#039;invite&#039;)"'))->toBe(2)
        ->and(substr_count($html, '<span>Invite a teammate</span>'))->toBe(2);
});

it('runs the action its echoed button mounts', function () {
    Livewire::test(EchoedActionHost::class)
        ->call('mountAction', 'invite')
        ->assertSet('invited', 1);
});
