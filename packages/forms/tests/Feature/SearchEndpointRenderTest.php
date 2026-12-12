<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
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
            Select::make('writer')->searchable()
                ->getSearchResultsUsing(function (string $search, $set): array {
                    $set('kind', 'b');

                    return ['1' => 'Ada '.$search];
                }),
            TextInput::make('kind'),
            TextInput::make('extra')->visible(fn ($get): bool => $get('kind') === 'b'),
            TiptapEditor::make('body')->mentions(Mention::make('@')),
        ]);
    }

    public function noop(): void {}

    public function quietOnPurpose(): void
    {
        $this->skipRender();
    }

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

it('renders a search that changed the state, as every search did before', function () {
    $component = Livewire::test(SerHost::class)
        ->call('searchSelectOptions', 'data.writer', 'x');

    expect($component->effects['returns'][0])->toBe(['1' => 'Ada x'])
        ->and($component->get('data.kind'))->toBe('b')
        ->and($component->effects['html'] ?? null)->toContain('data.extra');
});

it('keeps a skip another call asked for when a search changed the state', function () {
    $component = Livewire::test(SerHost::class);

    $component->update(calls: [
        ['method' => 'searchSelectOptions', 'params' => ['data.writer', 'x'], 'metadata' => []],
        ['method' => 'quietOnPurpose', 'params' => [], 'metadata' => []],
    ]);

    expect($component->get('data.kind'))->toBe('b')
        ->and($component->effects['html'] ?? null)->toBeNull();
});

it('still answers a search that changed nothing without rendering', function () {
    $component = Livewire::test(SerHost::class);

    $component->update(calls: [
        ['method' => 'searchSelectOptions', 'params' => ['data.rep', 'x'], 'metadata' => []],
        ['method' => 'quiet', 'params' => [], 'metadata' => []],
    ]);

    expect($component->effects['html'] ?? null)->toBeNull();
});

it('does not answer the browser asking to skip a render or whether it is skipped', function (string $method) {
    Livewire::test(SerHost::class)->call($method);
})->with(['skipRender', 'shouldSkipRender'])->throws(MethodNotFoundException::class);

it('tells an island asking after a search that changed the state to render', function () {
    $component = Livewire::test(SerHost::class)
        ->call('searchSelectOptions', 'data.writer', 'x');

    expect($component->instance()->isRenderlessMethod('searchSelectOptions'))->toBeFalse()
        ->and($component->instance()->isRenderlessMethod('quiet'))->toBeTrue();
});

class SerRecordHost extends SerHost
{
    public ?SerLine $line = null;

    public mixed $opaque = null;

    public function mount(): void
    {
        $this->line = new SerLine(['label' => 'L1']);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Select::make('rep')->searchable()
                ->getSearchResultsUsing(fn (string $search): array => ['1' => 'Ada '.$search]),
            Select::make('editsLine')->searchable()
                ->getSearchResultsUsing(function (string $search, $component): array {
                    $component->getLivewire()->line->label = 'L2';

                    return ['1' => 'Ada '.$search];
                }),
        ]);
    }
}

class SerLine extends Model
{
    protected $guarded = [];
}

it('stays renderless with an unchanged model on the host', function () {
    $component = Livewire::test(SerRecordHost::class)
        ->call('searchSelectOptions', 'data.rep', 'x');

    expect($component->effects['html'] ?? null)->toBeNull();
});

it('renders a search that edited a model on the host in place', function () {
    $component = Livewire::test(SerRecordHost::class)
        ->call('searchSelectOptions', 'data.editsLine', 'x');

    expect($component->effects['html'] ?? null)->not->toBeNull();
});

it('keeps a skip a call asked for before a search that changed the state', function () {
    $component = Livewire::test(SerHost::class);

    $component->update(calls: [
        ['method' => 'quietOnPurpose', 'params' => [], 'metadata' => []],
        ['method' => 'searchSelectOptions', 'params' => ['data.writer', 'x'], 'metadata' => []],
    ]);

    expect($component->get('data.kind'))->toBe('b')
        ->and($component->effects['html'] ?? null)->toBeNull();
});

it('renders a search that changed the state alongside a renderless call', function () {
    $component = Livewire::test(SerHost::class);

    $component->update(calls: [
        ['method' => 'searchSelectOptions', 'params' => ['data.writer', 'x'], 'metadata' => []],
        ['method' => 'quiet', 'params' => [], 'metadata' => []],
    ]);

    expect($component->effects['html'] ?? null)->toContain('data.extra');
});
