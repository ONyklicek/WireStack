<?php

declare(strict_types=1);

use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Mention;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A search answers with data, not with the page.
 *
 * A remote select's search and an editor's mention lookup hand their matches to
 * the browser, which draws them itself — re-rendering the host for them was the
 * whole cost of a keystroke on a large form. A search that arrives alone skips
 * the render; one that shares its request with a state write, or with a call
 * that needs the page, renders exactly as before.
 */

class SerHost extends Component
{
    use WithForms;

    /** @var array<string, mixed> */
    public array $data = ['rep' => null, 'kind' => 'a', 'body' => ''];

    public int $renders = 0;

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Select::make('rep')->searchable()
                ->getSearchResultsUsing(fn (string $search): array => ['1' => 'Ada '.$search, '2' => 'Bob '.$search]),
            TextInput::make('kind'),
            TextInput::make('extra')->visible(fn ($get): bool => $get('kind') === 'b'),
            TiptapEditor::make('body')->mentions(Mention::make('@')),
        ]);
    }

    public function noop(): void {}

    #[Renderless]
    public function quiet(): void {}

    public function render(): string
    {
        $this->renders++;

        return '<div>{{ $this->form }}</div>';
    }
}

it('answers a search on its own without rendering the host', function () {
    $component = Livewire::test(SerHost::class)
        ->call('searchSelectOptions', 'data.rep', 'x');

    expect($component->effects['returns'][0])->toBe(['1' => 'Ada x', '2' => 'Bob x'])
        ->and($component->effects['html'] ?? null)->toBeNull()
        ->and($component->get('renders'))->toBe(1);
});

it('answers a mention lookup on its own without rendering the host', function () {
    $component = Livewire::test(SerHost::class)
        ->call('searchEditorMentions', 'data.body', '@', 'a');

    expect($component->effects['returns'][0])->toBe([])
        ->and($component->effects['html'] ?? null)->toBeNull();
});

it('still renders a search that carries a state write', function () {
    $component = Livewire::test(SerHost::class);

    $component->update(
        calls: [['method' => 'searchSelectOptions', 'params' => ['data.rep', 'x'], 'metadata' => []]],
        updates: ['data.kind' => 'b'],
    );

    expect($component->effects['returns'][0])->toBe(['1' => 'Ada x', '2' => 'Bob x'])
        ->and($component->effects['html'] ?? null)->toContain('data.extra');
});

it('still renders a search sent in one request with a call that renders', function () {
    $component = Livewire::test(SerHost::class);

    $component->update(calls: [
        ['method' => 'searchSelectOptions', 'params' => ['data.rep', 'x'], 'metadata' => []],
        ['method' => 'noop', 'params' => [], 'metadata' => []],
    ]);

    expect($component->effects['html'] ?? null)->not->toBeNull();
});

it('keeps the host\'s own renderless methods renderless', function () {
    $component = Livewire::test(SerHost::class)->call('quiet');

    expect($component->effects['html'] ?? null)->toBeNull()
        ->and($component->instance()->isRenderlessMethod('noop'))->toBeFalse();
});

it('does not answer the browser asking whether a method is renderless', function () {
    Livewire::test(SerHost::class)->call('isRenderlessMethod', 'searchSelectOptions');
})->throws(MethodNotFoundException::class);
