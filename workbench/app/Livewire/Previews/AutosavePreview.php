<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Previews;

use Livewire\Component;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Concerns\InteractsWithAutosave;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;
use Workbench\App\Models\Document;

/**
 * A form that saves itself: the first document, autosaved a moment after
 * typing stops, with the optimistic lock against a save made elsewhere
 * (`/previews/autosave/touch` plays the other person).
 */
class AutosavePreview extends Component
{
    use InteractsWithAutosave;
    use WithForms;

    public ?Document $record = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(string $variant = 'default'): void
    {
        $this->record = Document::query()->orderBy('id')->firstOrFail();
        $this->form->model($this->record)->fill($this->record->attributesToArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->model($this->record)
            ->optimisticLock()
            ->schema([
                TextInput::make('title')->label('Title')->required()->maxLength(120),
            ]);
    }

    public function save(): void
    {
        $this->form->save();
    }

    protected function performAutosave(): void
    {
        $this->form->save();
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div class="space-y-3">
                <div class="flex justify-end">
                    @include('wire-forms::partials.autosave', ['config' => $this->autosaveConfig(delay: 800)])
                </div>
                {{ $this->form }}
                <button type="button" wire:click="save" data-testid="autosave-preview-save" class="text-sm underline">Save</button>
            </div>
            BLADE;
    }
}
