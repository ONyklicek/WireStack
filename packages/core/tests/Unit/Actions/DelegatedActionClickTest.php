<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireCore\Actions\Contracts\DelegatesActionClick;
use NyonCode\WireCore\Actions\Contracts\ResolvesActionClick;
use NyonCode\WireCore\Actions\Support\ClickExpression;

/**
 * A host that makes the call itself gets the same button with the call as data.
 *
 * `DelegatesActionClick` is only safe if a delegated button is the classic one
 * with exactly three things renamed — `wire:click` → `data-wire-click`,
 * `wire:island` → `data-wire-island`, `wire:navigate` → `x-navigate` — and its
 * `wire:key` dropped. Everything else (classes, labels, icons, tooltips, the
 * disabled state, shortcuts, extra attributes) has to come out the same, or the
 * look changed. So every shape is rendered both ways, the classic one is mapped,
 * and the two are compared as DOM.
 *
 * And it is only exact where the client can reproduce the call: a loading
 * indicator, click modifiers or an expression that is not a plain
 * `method('a', 'b')` keeps Livewire's own attributes.
 */
function dacRecord(int|string $id = 1): Model
{
    $record = new class extends Model
    {
        protected $guarded = [];

        protected $table = 'dac_records';
    };
    $record->forceFill(['id' => $id, 'name' => 'Row '.$id]);

    return $record;
}

function dacClassic(): ResolvesActionClick
{
    return new class implements ResolvesActionClick
    {
        public function clickHandler(BaseAction $action, ?Model $record): string
        {
            return sprintf("openActionModal('%s', '%s')", $record?->getKey() ?? '', $action->getName());
        }
    };
}

function dacDelegated(?string $expression = null): DelegatesActionClick
{
    return new class($expression) implements DelegatesActionClick
    {
        public function __construct(private readonly ?string $expression) {}

        public function clickHandler(BaseAction $action, ?Model $record): string
        {
            return $this->expression
                ?? sprintf("openActionModal('%s', '%s')", $record?->getKey() ?? '', $action->getName());
        }
    };
}

/**
 * The markup as a list of elements — tag, sorted attributes, trimmed text — so
 * whitespace between attributes and tags, which no browser keeps, cannot make
 * two equal buttons differ.
 *
 * @param  array<string, string>  $rename
 * @return list<string>
 */
function dacDom(string $html, array $rename = [], bool $dropActionKeys = false): array
{
    $doc = new DOMDocument;
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div id="dac-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $out = [];
    $walk = function (DOMNode $node) use (&$walk, &$out, $rename, $dropActionKeys): void {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $text = trim(preg_replace('/\s+/', ' ', $child->textContent) ?? '');
                if ($text !== '') {
                    $out[] = '#text '.$text;
                }

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $attributes = [];
            foreach ($child->attributes as $attribute) {
                $name = $rename[$attribute->name] ?? $attribute->name;

                if ($dropActionKeys && $name === 'wire:key' && str_starts_with($attribute->value, 'act-')) {
                    continue;
                }

                $attributes[] = $name.'='.trim(preg_replace('/\s+/', ' ', $attribute->value) ?? '');
            }
            sort($attributes);

            $out[] = '<'.$child->tagName.' '.implode(' ', $attributes).'>';
            $walk($child);
            $out[] = '</'.$child->tagName.'>';
        }
    };
    $walk($doc->getElementById('dac-root'));

    return $out;
}

/** The classic markup, renamed the way a delegated render should read. */
function dacAsDelegated(string $classic): array
{
    return dacDom($classic, [
        'wire:click' => 'data-wire-click',
        'wire:island' => 'data-wire-island',
        'wire:navigate' => 'x-navigate',
    ], dropActionKeys: true);
}

/** @return array<string, Closure(): Action> */
function dacShapes(): array
{
    return [
        'plain' => fn () => Action::make('edit')->label('Edit'),
        'icon only' => fn () => Action::make('edit')->label('Edit')->icon('outline:pencil')->iconButton(),
        'coloured' => fn () => Action::make('del')->label('Delete')->color('danger'),
        'with a modal' => fn () => Action::make('rename')->label('Rename')->form(fn () => []),
        'confirmation' => fn () => Action::make('del')->label('Delete')->requiresConfirmation(),
        'closure url' => fn () => Action::make('open')->label('Open')->url(fn ($r) => '/r/'.$r->getKey()),
        'url new tab' => fn () => Action::make('open')->label('Open')->url('/x', true),
        'url elsewhere' => fn () => Action::make('open')->label('Open')->url('https://example.test/x'),
        'disabled' => fn () => Action::make('edit')->label('Edit')->disabled(),
        'tooltip' => fn () => Action::make('edit')->label('Edit')->tooltip(fn ($r) => 'Edit '.$r->name),
        'shortcut' => fn () => Action::make('edit')->label('Edit')->keyboardShortcut('e'),
        'extra attributes' => fn () => Action::make('edit')->label('Edit')->extraAttributes(['data-x' => 'y "z" &']),
        'hidden' => fn () => Action::make('edit')->label('Edit')->visible(false),
    ];
}

it('reads a plain call and refuses anything the client could not', function () {
    expect(ClickExpression::isPlainCall("openActionModal('2', 'edit')"))->toBeTrue()
        ->and(ClickExpression::isPlainCall('refresh()'))->toBeTrue()
        ->and(ClickExpression::isPlainCall("go( 'a' ,'b' )"))->toBeTrue()
        ->and(ClickExpression::isPlainCall("run(1, 'a')"))->toBeFalse()
        ->and(ClickExpression::isPlainCall("run('a\\'b')"))->toBeFalse()
        ->and(ClickExpression::isPlainCall("\$dispatch('x')"))->toBeFalse()
        ->and(ClickExpression::isPlainCall("a('x'); b('y')"))->toBeFalse()
        ->and(ClickExpression::split("openActionModal('2', 'edit')"))->toBe(['openActionModal', ['2', 'edit']])
        ->and(ClickExpression::split('not a call'))->toBe(['not a call', []]);
});

it('renders a delegated button as the classic one with the call as data', function () {
    $mismatches = [];

    foreach (dacShapes() as $name => $make) {
        foreach ([1, 42, 'a&b', 'ěšč'] as $key) {
            $record = dacRecord($key);
            $delegated = dacDom($make()->render($record, dacDelegated()));
            $classic = dacAsDelegated($make()->render($record, dacClassic()));

            if ($delegated !== $classic) {
                $mismatches[] = $name.' / '.$key;
            }
        }
    }

    expect($mismatches)->toBe([]);
});

it('carries no wire attribute on a delegated button or link', function () {
    $html = Action::make('rename')->label('Rename')->form(fn () => [])->render(dacRecord(3), dacDelegated())
        .Action::make('open')->label('Open')->url('/r/3')->render(dacRecord(3), dacDelegated());

    expect($html)->not->toContain('wire:')
        ->toContain('data-wire-click="openActionModal(&#039;3&#039;, &#039;rename&#039;)"')
        ->toContain('data-wire-island="action-modals"')
        ->toContain('x-navigate');
});

it('keeps Livewire attributes where the client could not reproduce them', function () {
    $record = dacRecord(5);

    $cases = [
        'loading indicator' => [Action::make('save')->label('Save')->loadingIndicator(), dacDelegated()],
        'click modifiers' => [Action::make('save')->label('Save')->debounce(300), dacDelegated()],
        'not a plain call' => [Action::make('save')->label('Save'), dacDelegated("\$dispatch('saved')")],
    ];

    $delegated = [];

    foreach ($cases as $name => [$action, $click]) {
        $html = $action->render($record, $click);

        if (! str_contains($html, 'wire:click') || str_contains($html, 'data-wire-click')) {
            $delegated[] = $name;
        }
    }

    expect($delegated)->toBe([]);
});

it('renders a delegated menu item as the classic one with the call as data', function () {
    $mismatches = [];

    foreach (dacShapes() as $name => $make) {
        $record = dacRecord(9);
        $delegated = dacDom($make()->renderForDropdown($record, dacDelegated()));
        $classic = dacAsDelegated($make()->renderForDropdown($record, dacClassic()));

        if ($delegated !== $classic) {
            $mismatches[] = $name;
        }
    }

    expect($mismatches)->toBe([]);
});

it('hands a group the delegation for every item it renders', function () {
    $group = ActionGroup::make([
        Action::make('one')->label('One'),
        Action::make('two')->label('Two')->url('/two'),
    ]);

    $html = $group->render(dacRecord(4), dacDelegated());

    expect($html)->not->toContain('wire:click')
        ->not->toContain('wire:navigate')
        ->toContain('data-wire-click="openActionModal(&#039;4&#039;, &#039;one&#039;)"')
        ->toContain('x-navigate');
});

it('compiles a delegated shape apart from the classic one', function () {
    $action = Action::make('edit')->label('Edit');
    $record = dacRecord(1);

    $classic = $action->render($record, dacClassic());
    $delegated = $action->render($record, dacDelegated());

    expect($classic)->toContain('wire:click')
        ->and($delegated)->not->toContain('wire:click')
        ->and($action->render($record, dacClassic()))->toBe($classic);
});
