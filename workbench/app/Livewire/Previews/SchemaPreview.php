<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Previews;

use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Foundation\Schema\Callout;
use NyonCode\WireCore\Foundation\Schema\EmptyState;
use NyonCode\WireCore\Foundation\Schema\Fieldset;
use NyonCode\WireCore\Foundation\Schema\Flex;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireForms\Components\DateTimePicker;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\Toggle;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/**
 * The core schema layouts — callout, empty state, section, fieldset, flex — each
 * exactly as its docs section writes it, one variant per screenshot. The schema
 * returned for a variant is the code block printed above that screenshot.
 */
class SchemaPreview extends Component
{
    use WithForms;

    public string $variant = 'callout-colors';

    public ?array $data = [];

    public function mount(string $variant = 'callout-colors'): void
    {
        $this->variant = $variant;
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema(match ($this->variant) {
                'callout-dismissible' => $this->calloutDismissible(),
                'empty-state' => $this->emptyState(),
                'section' => $this->section(),
                'section-settings' => $this->sectionSettings(),
                'fieldset' => $this->fieldset(),
                'flex' => $this->flex(),
                default => $this->calloutColors(),
            });
    }

    /** docs/core/schema/callout.md § Colours */
    private function calloutColors(): array
    {
        return [
            Callout::make()->info()->icon('outline:information-circle')->heading('A new version is available')->content('Version 2.4 brings faster exports.'),
            Callout::make()->success()->icon('outline:check-circle')->heading('Changes saved')->content('Your profile is up to date.'),
            Callout::make()->warning()->icon('outline:exclamation-triangle')->heading('Your trial ends in three days')->content('Add a card to keep your projects.'),
            Callout::make()->danger()->icon('outline:x-circle')->heading('This cannot be undone')->content('Deleting the project removes every file in it.'),
        ];
    }

    /** docs/core/schema/callout.md § Dismissible */
    private function calloutDismissible(): array
    {
        return [
            Callout::make()
                ->danger()
                ->dismissible()
                ->heading('Payment failed')
                ->content('We could not charge your card.'),
        ];
    }

    /** docs/core/schema/empty-state.md § With Something To Do About It */
    private function emptyState(): array
    {
        return [
            EmptyState::make()
                ->icon('outline:users')
                ->heading('No team members')
                ->description('Invite someone to collaborate on this project.')
                ->actions([
                    Action::make('invite')->label('Invite a teammate')->render(),
                ]),
        ];
    }

    /** docs/core/schema/layout/section.md § Basic Usage */
    private function section(): array
    {
        return [
            Section::make('personal')
                ->label('Personal information')
                ->description('Basic details about the user.')
                ->icon('outline:user')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->required(),
                    TextInput::make('email')->email()->required(),
                ]),
        ];
    }

    /** docs/core/schema/layout/section.md § Extended Example */
    private function sectionSettings(): array
    {
        return [
            Section::make('profile')
                ->label('Profile')
                ->icon('outline:user')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->required(),
                    TextInput::make('email')->email()->required(),
                ]),

            Section::make('notifications')
                ->label('Notifications')
                ->description('Choose how and when we contact you.')
                ->aside()
                ->schema([
                    Toggle::make('email_notifications'),
                    Toggle::make('sms_notifications'),
                ]),

            Section::make('danger')
                ->label('Advanced')
                ->collapsed()
                ->schema([
                    TextInput::make('webhook_url')->url(),
                ]),
        ];
    }

    /** docs/core/schema/layout/fieldset.md § Laying The Group Out */
    private function fieldset(): array
    {
        return [
            Fieldset::make('address')
                ->label('Address')
                ->columns(3)
                ->schema([
                    TextInput::make('street')->columnSpanFull(),
                    TextInput::make('city'),
                    TextInput::make('zip'),
                ]),
        ];
    }

    /** docs/core/schema/layout/flex.md § Extended Example */
    private function flex(): array
    {
        return [
            Flex::make()
                ->from('md')
                ->align('end')
                ->gap(3)
                ->schema([
                    TextInput::make('search')->label('Search orders'),
                    Select::make('status')->options([
                        'open' => 'Open',
                        'shipped' => 'Shipped',
                    ]),
                    DateTimePicker::make('placed_after')->asDate()->label('Placed after'),
                ]),
        ];
    }

    public function render()
    {
        return view('livewire.previews.schema-preview');
    }
}
