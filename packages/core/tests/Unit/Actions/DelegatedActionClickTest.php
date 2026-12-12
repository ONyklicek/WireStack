<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\BaseAction;
use NyonCode\WireCore\Actions\Contracts\DelegatesActionClick;
use NyonCode\WireCore\Actions\Contracts\ResolvesActionClick;

/**
 * A host that makes the call itself gets the same button with its own data.
 *
 * `DelegatesActionClick` is only safe if a delegated button is the classic one
 * with `wire:click` / `wire:island` replaced by the host's attributes,
 * `wire:navigate` by `x-navigate`, and its `wire:key` dropped. Everything else
 * (classes, labels, icons, tooltips, the disabled state, shortcuts, extra
 * attributes) has to come out the same, or the look changed. So every shape is
 * rendered both ways and the two are compared as DOM.
 *
 * And the attributes are the host's data, escaped — never a call: an action
 * with a loading indicator or click modifiers keeps Livewire's own attributes,
 * and so does one the host answers null for.
 */
function dacRecord(int|string $id = 1): Model
{
    $record = new class extends Model
    {
        protected $guarded = [];

        protected $table = 'dac_records';

        protected $keyType = 'string';

        public $incrementing = false;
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

function dacDelegated(): DelegatesActionClick
{
    return new class implements DelegatesActionClick
    {
        public function clickHandler(BaseAction $action, ?Model $record): string
        {
            return sprintf("openActionModal('%s', '%s')", $record?->getKey() ?? '', $action->getName());
        }

        public function delegatedAttributes(BaseAction $action, ?Model $record): ?array
        {
            if ($record === null || $action->getName() === 'keep') {
                return null;
            }

            return ['data-act' => $action->getName(), 'data-row' => (string) $record->getKey(), 'data-bare' => ''];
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
function dacDom(string $html, array $rename = [], bool $dropActionKeys = false, array $drop = [], array $add = []): array
{
    $doc = new DOMDocument;
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div id="dac-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $out = [];
    $walk = function (DOMNode $node) use (&$walk, &$out, $rename, $dropActionKeys, $drop, $add): void {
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
            $added = false;
            foreach ($child->attributes as $attribute) {
                $name = $rename[$attribute->name] ?? $attribute->name;

                if ($dropActionKeys && $name === 'wire:key' && str_starts_with($attribute->value, 'act-')) {
                    continue;
                }

                if (in_array($name, $drop, true) || in_array(preg_replace('/\..*$/', '', $name), $drop, true)) {
                    // The host's attributes take the call's place, on the element that had it.
                    foreach ($added ? [] : $add as $addName => $addValue) {
                        $attributes[] = $addName.'='.$addValue;
                    }
                    $added = true;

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

/** The classic markup, as a delegated render of record $key should read. */
function dacAsDelegated(string $classic, string $name, string $key): array
{
    return dacDom(
        $classic,
        ['wire:navigate' => 'x-navigate'],
        dropActionKeys: true,
        drop: ['wire:click', 'wire:island'],
        add: ['data-act' => $name, 'data-row' => $key, 'data-bare' => ''],
    );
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

it('renders a delegated button as the classic one with the host\'s data', function () {
    $mismatches = [];

    foreach (dacShapes() as $name => $make) {
        foreach ([1, 42, 'a&b', 'ěšč'] as $key) {
            $record = dacRecord($key);
            $action = $make();
            $delegated = dacDom($action->render($record, dacDelegated()));
            $classic = dacAsDelegated($make()->render($record, dacClassic()), $action->getName(), (string) $key);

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
        ->toContain('data-act="rename" data-row="3" data-bare')
        ->toContain('x-navigate');
});

it('keeps Livewire attributes where the client could not reproduce them', function () {
    $record = dacRecord(5);

    $cases = [
        'loading indicator' => [Action::make('save')->label('Save')->loadingIndicator(), dacDelegated()],
        'click modifiers' => [Action::make('save')->label('Save')->debounce(300), dacDelegated()],
        'host declines' => [Action::make('keep')->label('Keep'), dacDelegated()],
    ];

    $delegated = [];

    foreach ($cases as $name => [$action, $click]) {
        $html = $action->render($record, $click);

        if (! str_contains($html, 'wire:click') || str_contains($html, 'data-act')) {
            $delegated[] = $name;
        }
    }

    expect($delegated)->toBe([]);
});

it('renders a delegated menu item as the classic one with the host\'s data', function () {
    $mismatches = [];

    foreach (dacShapes() as $name => $make) {
        $record = dacRecord(9);
        $action = $make();
        $delegated = dacDom($action->renderForDropdown($record, dacDelegated()));
        $classic = dacAsDelegated($make()->renderForDropdown($record, dacClassic()), $action->getName(), '9');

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
        ->toContain('data-act="one" data-row="4"')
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

it('escapes what the host hands in, and carries no call of its own', function () {
    $html = Action::make('edit')->label('Edit')->render(dacRecord('a"b<x>'), dacDelegated());

    expect($html)->toContain('data-row="a&quot;b&lt;x&gt;"')
        ->not->toContain('openActionModal')
        ->not->toContain('data-wire-click');
});
