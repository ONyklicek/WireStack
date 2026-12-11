<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireForms\Components\Mention;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Services\TiptapContentSanitizer;

/*
 * A TipTap JSON document checked against the schema of the editor that wrote it.
 * Nothing in a JSON document is HTML, so the risk sits in its node types and
 * attributes — an href, a src, a class — and that is what the walk checks.
 */

function tiptapDoc(array ...$content): array
{
    return ['type' => 'doc', 'content' => $content];
}

function tiptapParagraph(array ...$content): array
{
    return ['type' => 'paragraph', 'content' => $content];
}

function sanitizeTiptap(mixed $state, ?TiptapEditor $editor = null): mixed
{
    $editor ??= TiptapEditor::make('body')->outputJson();

    return app(TiptapContentSanitizer::class)->sanitize(
        $state,
        $editor->getOutputFormat(),
        $editor->getDocumentSchema(),
        $editor->getHtmlPolicy(),
    );
}

it('keeps a document the editor wrote exactly as it was', function () {
    $doc = tiptapDoc(
        ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Nadpis']]],
        tiptapParagraph(
            ['type' => 'text', 'text' => 'tučně', 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => ' odkaz', 'marks' => [[
                'type' => 'link',
                'attrs' => ['href' => 'https://example.cz', 'target' => '_blank', 'rel' => HtmlPolicy::LINK_REL, 'class' => null],
            ]]],
            ['type' => 'hardBreak'],
        ),
        ['type' => 'orderedList', 'attrs' => ['start' => 3, 'type' => null], 'content' => [
            ['type' => 'listItem', 'content' => [tiptapParagraph(['type' => 'text', 'text' => 'a'])]],
        ]],
        ['type' => 'codeBlock', 'attrs' => ['language' => 'php'], 'content' => [['type' => 'text', 'text' => '<?php echo 1;']]],
        ['type' => 'horizontalRule'],
    );

    expect(sanitizeTiptap($doc))->toBe($doc);
});

it('drops a node type the editor does not have, with everything in it', function () {
    $doc = ['type' => 'doc', 'content' => [
        tiptapParagraph(['type' => 'text', 'text' => 'kept']),
        ['type' => 'iframe', 'attrs' => ['src' => 'https://evil.example'], 'content' => [tiptapParagraph(['type' => 'text', 'text' => 'gone'])]],
        ['type' => 'image', 'attrs' => ['src' => '/a.png']],
        'not a node',
        ['no' => 'type'],
    ]];

    expect(sanitizeTiptap($doc))->toBe(tiptapDoc(tiptapParagraph(['type' => 'text', 'text' => 'kept'])));
});

it('drops a link mark whose href is not safe, and keeps its text', function (string $href) {
    $doc = tiptapDoc(tiptapParagraph(['type' => 'text', 'text' => 'click', 'marks' => [
        ['type' => 'link', 'attrs' => ['href' => $href]],
        ['type' => 'italic'],
    ]]));

    expect(sanitizeTiptap($doc))->toBe(tiptapDoc(tiptapParagraph(
        ['type' => 'text', 'text' => 'click', 'marks' => [['type' => 'italic']]],
    )));
})->with([
    'javascript' => ['javascript:alert(1)'],
    'javascript, split by a tab' => ["java\tscript:alert(1)"],
    'data' => ['data:text/html;base64,PHNjcmlwdD4='],
    'vbscript' => ['VBScript:x'],
]);

it('drops unknown marks and attributes, forces the link rel and filters its target and class', function () {
    $doc = tiptapDoc(tiptapParagraph(['type' => 'text', 'text' => 'x', 'marks' => [
        ['type' => 'link', 'attrs' => [
            'href' => '/clanky/1', 'target' => 'evil', 'rel' => 'opener', 'class' => 'underline fixed inset-0', 'onclick' => 'alert(1)',
        ]],
        ['type' => 'script'],
        'not a mark',
    ]]));

    expect(sanitizeTiptap($doc)['content'][0]['content'][0]['marks'])->toBe([
        ['type' => 'link', 'attrs' => ['href' => '/clanky/1', 'rel' => HtmlPolicy::LINK_REL, 'class' => 'underline']],
    ]);
});

it('checks every attribute against its rule', function () {
    $doc = tiptapDoc(
        ['type' => 'heading', 'attrs' => ['level' => 7, 'textAlign' => 'center'], 'content' => [['type' => 'text', 'text' => 'h']]],
        ['type' => 'orderedList', 'attrs' => ['start' => 'x', 'type' => 'disc']],
        ['type' => 'codeBlock', 'attrs' => ['language' => 'js" onload="x']],
        ['type' => 'paragraph', 'attrs' => ['style' => 'position:fixed']],
    );

    expect(sanitizeTiptap($doc))->toBe(tiptapDoc(
        ['type' => 'heading', 'content' => [['type' => 'text', 'text' => 'h']]],
        ['type' => 'orderedList'],
        ['type' => 'codeBlock'],
        ['type' => 'paragraph'],
    ));
});

it('allows what an enabled extension adds, and checks its urls', function () {
    $editor = TiptapEditor::make('body')->outputJson()
        ->withImages()->withTables()->withHighlight()->withTextAlign()
        ->mentions(Mention::make('@'));

    $doc = tiptapDoc(
        ['type' => 'paragraph', 'attrs' => ['textAlign' => 'right'], 'content' => [
            ['type' => 'text', 'text' => 'hi', 'marks' => [['type' => 'highlight', 'attrs' => ['color' => '#ff0']]]],
            ['type' => 'mention@', 'attrs' => ['id' => '5', 'mentionType' => 'user', 'trigger' => '@', 'label' => 'Jan']],
        ]],
        ['type' => 'image', 'attrs' => ['src' => '/storage/a.png', 'alt' => 'A', 'width' => '300', 'mediaId' => 9]],
        ['type' => 'image', 'attrs' => ['src' => 'javascript:alert(1)']],
        ['type' => 'image', 'attrs' => ['alt' => 'no source']],
        ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [
            ['type' => 'tableCell', 'attrs' => ['colspan' => 1, 'rowspan' => 1, 'colwidth' => [120]], 'content' => [tiptapParagraph()]],
            ['type' => 'tableHeader', 'attrs' => ['colspan' => 1, 'rowspan' => 1, 'colwidth' => ['x']]],
        ]]]],
    );

    expect(sanitizeTiptap($doc, $editor))->toBe(tiptapDoc(
        ['type' => 'paragraph', 'attrs' => ['textAlign' => 'right'], 'content' => [
            ['type' => 'text', 'text' => 'hi', 'marks' => [['type' => 'highlight', 'attrs' => ['color' => '#ff0']]]],
            ['type' => 'mention@', 'attrs' => ['id' => '5', 'mentionType' => 'user', 'trigger' => '@', 'label' => 'Jan']],
        ]],
        ['type' => 'image', 'attrs' => ['src' => '/storage/a.png', 'alt' => 'A', 'width' => '300', 'mediaId' => '9']],
        ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [
            ['type' => 'tableCell', 'attrs' => ['colspan' => 1, 'rowspan' => 1, 'colwidth' => [120]], 'content' => [tiptapParagraph()]],
            ['type' => 'tableHeader', 'attrs' => ['colspan' => 1, 'rowspan' => 1]],
        ]]]],
    ));
});

it('drops an attribute whose value is not a scalar, and a malformed column width list', function () {
    $editor = TiptapEditor::make('body')->outputJson()->withTables();

    $doc = tiptapDoc(
        tiptapParagraph(['type' => 'text', 'text' => 'x', 'marks' => [
            ['type' => 'link', 'attrs' => ['href' => '/a', 'title' => ['not' => 'text']]],
        ]]),
        ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [
            ['type' => 'tableCell', 'attrs' => ['colwidth' => 'wide']],
            ['type' => 'tableCell', 'attrs' => ['colwidth' => ['a' => 1]]],
            ['type' => 'tableCell', 'attrs' => ['colwidth' => [100, null]]],
        ]]]],
    );

    expect(sanitizeTiptap($doc, $editor))->toBe(tiptapDoc(
        tiptapParagraph(['type' => 'text', 'text' => 'x', 'marks' => [
            ['type' => 'link', 'attrs' => ['href' => '/a', 'rel' => HtmlPolicy::LINK_REL]],
        ]]),
        ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [
            ['type' => 'tableCell'],
            ['type' => 'tableCell'],
            ['type' => 'tableCell', 'attrs' => ['colwidth' => [100, null]]],
        ]]]],
    ));
});

it('drops text nodes that are not text', function () {
    $doc = tiptapDoc(tiptapParagraph(
        ['type' => 'text', 'text' => ''],
        ['type' => 'text', 'text' => ['x']],
        ['type' => 'text', 'text' => 'ok'],
    ));

    expect(sanitizeTiptap($doc))->toBe(tiptapDoc(tiptapParagraph(['type' => 'text', 'text' => 'ok'])));
});

it('replaces a root that is not a document with an empty one', function () {
    expect(sanitizeTiptap(['type' => 'paragraph']))->toBe(['type' => 'doc', 'content' => []]);
});

it('cuts a document nested deeper than anybody writes', function () {
    $node = ['type' => 'text', 'text' => 'deep'];

    for ($i = 0; $i < TiptapContentSanitizer::MAX_DEPTH + 5; $i++) {
        $node = ['type' => 'blockquote', 'content' => [$node]];
    }

    $clean = sanitizeTiptap(tiptapDoc($node));

    expect(json_encode($clean))->not->toContain('deep');
});

it('keeps the shape it was given: a JSON string stays a string', function () {
    $json = json_encode(tiptapDoc(tiptapParagraph(['type' => 'text', 'text' => 'Čeština / "uvozovky"'])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect(sanitizeTiptap($json))->toBe($json);
});

it('sanitises a JSON-mode value that is not JSON as HTML, and JSON that is no document as an empty one', function () {
    expect(sanitizeTiptap('<p>Draft <img src=x onerror=alert(1)></p>'))->toBe('<p>Draft </p>')
        ->and(sanitizeTiptap('{"no":"type"}'))->toBe('{"type":"doc","content":[]}');
});

it('passes empty and non-text values through', function () {
    expect(sanitizeTiptap(null))->toBeNull()
        ->and(sanitizeTiptap(''))->toBe('')
        ->and(sanitizeTiptap(42))->toBe(42);
});
