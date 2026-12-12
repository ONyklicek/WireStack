<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Mention;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\RichEditor;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Forms\Runtime\StateDehydrator;

/*
 * What each editor lets through, derived from what it can write — and the
 * switches an owner has over it.
 */

it('lets a TiptapEditor keep only what its extensions write', function () {
    $html = '<p style="text-align: center">a<mark>b</mark><img src="/a.png"></p>'
        .'<table><tbody><tr><td>c</td></tr></tbody></table>'
        .'<span data-type="mention" data-id="1" data-mention-type="user" data-mention-trigger="@">@Jan</span>';

    expect(TiptapEditor::make('body')->dehydrateState($html))
        ->toBe('<p>ab</p>c<span>@Jan</span>')
        ->and(TiptapEditor::make('body')->withImages()->withTables()->withHighlight()->withTextAlign()
            ->mentions(Mention::make('@'))->dehydrateState($html))
        ->toBe('<p style="text-align: center">a<mark>b</mark><img src="/a.png" /></p>'
            .'<table><tbody><tr><td>c</td></tr></tbody></table>'
            .'<span data-type="mention" data-id="1" data-mention-type="user" data-mention-trigger="@">@Jan</span>');
});

it('sanitises a TiptapEditor value on the way in as well as out', function () {
    $editor = TiptapEditor::make('body');

    expect($editor->hydrateState('<p><img src=x onerror=alert(1)>a</p>'))->toBe('<p>a</p>')
        ->and($editor->dehydrateState('<p><a href="javascript:alert(1)">a</a></p>'))->toBe('<p><a rel="'.HtmlPolicy::LINK_REL.'">a</a></p>');
});

it('lets an owner widen or narrow a TiptapEditor policy', function () {
    $editor = TiptapEditor::make('body')
        ->sanitizeUsing(fn (HtmlPolicy $policy): HtmlPolicy => $policy->allowElement('iframe', ['src'])->withoutElements('blockquote'));

    expect($editor->dehydrateState('<iframe src="https://www.youtube.com/embed/x"></iframe><blockquote>q</blockquote>'))
        ->toBe('<iframe src="https://www.youtube.com/embed/x"></iframe>q');
});

it('stores a TiptapEditor value as written only when told to, loudly', function () {
    $payload = '<p><img src=x onerror=alert(1)></p>';
    $editor = TiptapEditor::make('body')->dangerouslySkipSanitization();

    expect($editor->dehydrateState($payload))->toBe($payload)
        ->and($editor->hydrateState($payload))->toBe($payload)
        ->and($editor->isHtmlSanitized())->toBeFalse();
});

it('keeps a TiptapEditor JSON value in the shape it came in', function () {
    $editor = TiptapEditor::make('body')->outputJson();
    $doc = ['type' => 'doc', 'content' => [['type' => 'iframe']]];

    expect($editor->dehydrateState($doc))->toBe(['type' => 'doc', 'content' => []])
        ->and($editor->dehydrateState(json_encode($doc)))->toBe('{"type":"doc","content":[]}');
});

it('lets a RichEditor keep its own vocabulary and nothing it cannot write', function () {
    $editor = RichEditor::make('body');

    expect($editor->dehydrateState('<div><b>a</b><img src="/a.png"><table><tr><td>t</td></tr></table></div>'))
        ->toBe('<b>a</b>t')
        ->and($editor->hydrateState('<p onclick="x">a</p>'))->toBe('<p>a</p>')
        ->and($editor->dehydrateState(null))->toBeNull()
        ->and($editor->hydrateState(['not' => 'html']))->toBe(['not' => 'html'])
        ->and($editor->dangerouslySkipSanitization()->dehydrateState('<p onclick="x">a</p>'))->toBe('<p onclick="x">a</p>');
});

it('sanitises a rich-text field inside a builder block on the way out', function () {
    $schema = [
        Builder::make('content')->blocks([
            Block::make('text')->schema([TiptapEditor::make('body')]),
            Block::make('price')->schema([TextInput::make('amount')->numeric()]),
        ]),
    ];

    $state = ['content' => [
        ['type' => 'text', 'data' => ['body' => '<p>a<img src=x onerror=alert(1)></p>']],
        ['type' => 'price', 'data' => ['amount' => '']],
        ['type' => 'text', 'data' => 'not a bag'],
        'not an item',
    ]];

    expect((new StateDehydrator)->dehydrate($state, $schema))->toBe(['content' => [
        ['type' => 'text', 'data' => ['body' => '<p>a</p>']],
        ['type' => 'price', 'data' => ['amount' => null]],
        ['type' => 'text', 'data' => []],
        'not an item',
    ]]);
});

it('keeps no data from a builder item whose type names no declared block', function (array $item) {
    $schema = [Builder::make('content')->blocks([Block::make('text')->schema([TiptapEditor::make('body')])])];

    $clean = (new StateDehydrator)->dehydrate(['content' => [$item]], $schema);

    // Naming a type nobody declared must not be a way past the sanitiser.
    expect($clean['content'][0]['data'])->toBe([])
        ->and(json_encode($clean))->not->toContain('onerror');
})->with([
    'unknown type' => [['type' => 'evil', 'data' => ['body' => '<p><img src=x onerror=alert(1)></p>']]],
    'missing type' => [['data' => ['body' => '<p><img src=x onerror=alert(1)></p>']]],
    'type not a string' => [['type' => ['text'], 'data' => ['body' => '<p><img src=x onerror=alert(1)></p>']]],
]);

it('sanitises a rich-text field inside a repeater row on the way out', function () {
    $schema = [Repeater::make('sections')->schema([RichEditor::make('body')])];

    expect((new StateDehydrator)->dehydrate(['sections' => [['body' => '<p onclick="x">a</p>']]], $schema))
        ->toBe(['sections' => [['body' => '<p>a</p>']]]);
});
