<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Previews;

use Illuminate\Contracts\View\View;
use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ModalFooterAction;
use NyonCode\WireCore\Actions\ViewAction;
use NyonCode\WireCore\Infolists\Components\TextEntry;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Concerns\WithActions;
use Workbench\App\Models\User;

/**
 * One action per docs section, built exactly as the code above its screenshot.
 *
 * The button variants only draw the buttons. The modal variants also open their
 * action once, on mount, so the shot needs no click: the modal over the page
 * that holds its trigger is the picture.
 */
class ActionPreview extends Component
{
    use WithActions;

    /** Variants that open their action on mount, keyed to the action they open. */
    private const OPENS = [
        'confirmation' => 'delete',
        'slide-over' => 'details',
        'infolist' => 'view',
        'footer-actions' => 'edit',
    ];

    public string $variant = 'icon-button';

    public function mount(string $variant = 'icon-button'): void
    {
        $this->variant = $variant;

        if (isset(self::OPENS[$this->variant])) {
            $this->mountAction(self::OPENS[$this->variant], ['record' => $this->record()]);
        }
    }

    /** The footer action's callback in the docs code — nothing to save in a preview. */
    public function saveAndClose(): void
    {
        $this->unmountAction();
    }

    /**
     * @return array<int, Action>
     */
    protected function actions(): array
    {
        return match ($this->variant) {
            'icon-button' => [
                Action::make('edit')
                    ->icon('pencil')
                    ->iconButton()
                    ->hideLabel()
                    ->tooltip('Edit record'),
                Action::make('edit')
                    ->icon('pencil')
                    ->hideLabel(),
            ],
            'sizes' => [
                Action::make('cancel')
                    ->outlined()
                    ->color('gray')
                    ->size('sm'),
                Action::make('save')->icon('check')->color('primary')->size('xs'),
                Action::make('save')->icon('check')->color('primary')->size('sm'),
                Action::make('save')->icon('check')->color('primary')->size('md'),
                Action::make('save')->icon('check')->color('primary')->size('lg'),
            ],
            'confirmation' => [
                Action::make('delete')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Delete this record?')
                    ->modalDescription('This action cannot be undone.')
                    ->modalIcon('trash', 'danger')
                    ->modalSubmitActionLabel('Yes, delete')
                    ->modalCancelActionLabel('Cancel')
                    // The docs delete the record; the preview's rows stay.
                    ->action(fn () => null),
            ],
            'slide-over' => [
                Action::make('details')
                    ->label('Shipping details')
                    ->icon('truck')
                    ->slideOver()
                    ->stickyHeader()
                    ->stickyFooter()
                    ->modalHeading('Shipping details')
                    ->modalDescription('Where order #1042 goes, and how it gets there.')
                    ->form([
                        TextInput::make('recipient')->label('Recipient')->default('Ada Lovelace'),
                        TextInput::make('street')->label('Street')->default('12 Analytical Row'),
                        TextInput::make('city')->label('City')->default('London'),
                        Select::make('carrier')->label('Carrier')->options([
                            'dhl' => 'DHL Express',
                            'ups' => 'UPS Standard',
                            'post' => 'Royal Mail',
                        ])->default('dhl'),
                        Textarea::make('instructions')->label('Delivery instructions')->rows(4),
                    ])
                    ->modalSubmitActionLabel('Save details')
                    ->action(fn () => null),
            ],
            'infolist' => [
                ViewAction::make()
                    ->slideOver()
                    ->modalHeading('Customer details')
                    ->infolist([
                        TextEntry::make('name')->weight('bold'),
                        TextEntry::make('email')->copyable(),
                        TextEntry::make('created_at')->dateTime()->since(),
                    ]),
            ],
            'footer-actions' => [
                Action::make('edit')
                    ->label('Edit product')
                    ->icon('pencil')
                    ->modalHeading('Edit product')
                    ->form([
                        TextInput::make('name')->label('Name')->default('Aurora desk lamp'),
                        TextInput::make('sku')->label('SKU')->default('LMP-2041'),
                        Textarea::make('description')->label('Description')->rows(3)->default('Warm, dimmable light for a long evening of reading.'),
                    ])
                    ->modalFooterActions([
                        ModalFooterAction::make('save')
                            ->label('Save')
                            ->color('primary')
                            ->submitsForm(),
                        ModalFooterAction::make('save-and-close')
                            ->label('Save & Close')
                            ->action(fn () => $this->saveAndClose()),
                    ])
                    ->action(fn () => null),
            ],
            default => [],
        };
    }

    /** The record a record-bound action opens on. */
    private function record(): ?User
    {
        return match ($this->variant) {
            'infolist' => User::query()->orderBy('id')->first(),
            default => null,
        };
    }

    public function render(): View
    {
        return view('livewire.previews.action-preview', [
            'buttons' => $this->actions(),
            'record' => $this->record(),
            'opensModal' => isset(self::OPENS[$this->variant]),
        ]);
    }
}
