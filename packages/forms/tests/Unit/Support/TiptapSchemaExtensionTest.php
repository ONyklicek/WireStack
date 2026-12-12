<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Support\TiptapSchema;

/*
 * A custom TipTap extension's nodes and marks, declared once — for one field
 * through schemaUsing(), or for the whole application through
 * RichContentExtensions — and held to the same rules as the built-in ones:
 * every attribute checked, every child walked, nothing unknown kept.
 */

const FORMS_NEXUS_ULID = '01HZY3K4M5N6P7Q8R9S0T1V2W3';

function nexusSchema(TiptapSchema $schema): TiptapSchema
{
    return $schema
        ->allowNode(
            'nexusLink',
            attributes: [
                'documentId' => AttributeRule::pattern('/^[0-9A-Z]{26}$/')->required(),
                'href' => AttributeRule::url(),
                'variant' => ['inline', 'card'],
            ],
            renderedAs: ['a' => ['data-type' => ['nexus-link'], 'data-document-id' => '/^[0-9A-Z]{26}$/']],
        )
        ->allowNode(
            'mediaReference',
            attributes: ['mediaId' => AttributeRule::integer(1)->required(), 'src' => AttributeRule::mediaUrl()],
            content: false,
            renderedAs: ['figure' => ['data-media-id' => '/^\d+$/'], 'img' => ['src']],
        );
}

function nexusEditor(): TiptapEditor
{
    return TiptapEditor::make('body')->outputJson()->schemaUsing(nexusSchema(...));
}

function nexusLinkNode(array $attrs, array $content = [['type' => 'text', 'text' => 'Smlouva']]): array
{
    return ['type' => 'nexusLink', 'attrs' => $attrs, 'content' => $content];
}

function cleanDoc(TiptapEditor $editor, array ...$content): array
{
    return $editor->sanitizeState(['type' => 'doc', 'content' => $content]);
}

it('keeps a custom node whose attributes pass their rules', function () {
    $node = nexusLinkNode(['documentId' => FORMS_NEXUS_ULID, 'href' => 'https://nexus.example/d/1', 'variant' => 'card']);

    expect(cleanDoc(nexusEditor(), $node))->toBe(['type' => 'doc', 'content' => [$node]]);
});

it('drops an attribute value that fails its rule, and the node when the attribute is required', function () {
    expect(cleanDoc(nexusEditor(), nexusLinkNode(['documentId' => FORMS_NEXUS_ULID, 'variant' => 'popup']))['content'][0]['attrs'])
        ->toBe(['documentId' => FORMS_NEXUS_ULID])
        ->and(cleanDoc(nexusEditor(), nexusLinkNode(['documentId' => 'not-a-ulid']))['content'])->toBe([])
        ->and(cleanDoc(nexusEditor(), nexusLinkNode([]))['content'])->toBe([]);
});

it('drops an attribute the node did not declare', function () {
    $clean = cleanDoc(nexusEditor(), nexusLinkNode(['documentId' => FORMS_NEXUS_ULID, 'onclick' => 'alert(1)', 'style' => 'position:fixed']));

    expect($clean['content'][0]['attrs'])->toBe(['documentId' => FORMS_NEXUS_ULID]);
});

it('drops a javascript: value from a url-kind attribute', function (string $href) {
    $clean = cleanDoc(nexusEditor(), nexusLinkNode(['documentId' => FORMS_NEXUS_ULID, 'href' => $href]));

    expect($clean['content'][0]['attrs'])->toBe(['documentId' => FORMS_NEXUS_ULID]);
})->with(['javascript:alert(1)', ' JaVaScRiPt:alert(1)', "java\nscript:alert(1)", 'data:text/html,<script>alert(1)</script>']);

it('still walks a custom node children: an unknown child, a bad mark, a bad attribute all go', function () {
    $clean = cleanDoc(nexusEditor(), nexusLinkNode(['documentId' => FORMS_NEXUS_ULID], [
        ['type' => 'text', 'text' => 'ok', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']], ['type' => 'bold']]],
        ['type' => 'iframe', 'attrs' => ['src' => 'https://evil.example'], 'content' => [['type' => 'text', 'text' => 'smuggled']]],
        ['type' => 'paragraph', 'attrs' => ['onclick' => 'x'], 'content' => [['type' => 'text', 'text' => 'p']]],
    ]));

    expect($clean['content'][0]['content'])->toBe([
        ['type' => 'text', 'text' => 'ok', 'marks' => [['type' => 'bold']]],
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'p']]],
    ]);
});

it('keeps no children in a node declared without content', function () {
    $clean = cleanDoc(nexusEditor(), [
        'type' => 'mediaReference',
        'attrs' => ['mediaId' => '42', 'src' => '/media/42.jpg'],
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hidden']]]],
    ]);

    expect($clean['content'][0])->toBe(['type' => 'mediaReference', 'attrs' => ['mediaId' => 42, 'src' => '/media/42.jpg']]);
});

it('allows a custom mark the same way', function () {
    $editor = TiptapEditor::make('body')->outputJson()->schemaUsing(
        fn (TiptapSchema $schema) => $schema->allowMark('comment', ['commentId' => '/^\d+$/']),
    );
    $text = fn (array $attrs) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'x', 'marks' => [['type' => 'comment', 'attrs' => $attrs]]]]];

    expect(cleanDoc($editor, $text(['commentId' => '7']))['content'][0]['content'][0]['marks'])->toBe([['type' => 'comment', 'attrs' => ['commentId' => '7']]])
        ->and(cleanDoc($editor, $text(['commentId' => 'x', 'extra' => 1]))['content'][0]['content'][0]['marks'])->toBe([['type' => 'comment']]);
});

it('adds attributes to a built-in node it is declared on again', function () {
    $editor = TiptapEditor::make('body')->outputJson()->schemaUsing(
        fn (TiptapSchema $schema) => $schema->allowNode('paragraph', ['blockId' => '/^[a-z0-9-]{1,36}$/']),
    );

    $clean = cleanDoc($editor, ['type' => 'paragraph', 'attrs' => ['blockId' => 'b-1'], 'content' => [['type' => 'text', 'text' => 'x']]]);

    expect($clean['content'][0]['attrs'])->toBe(['blockId' => 'b-1'])
        ->and($editor->getDocumentSchema()->allowsContent('paragraph'))->toBeTrue();
});

it('lets a declaration make a leaf hold content again', function () {
    $schema = TiptapSchema::for(TiptapEditor::make('body'));

    expect($schema->allowsContent('hardBreak'))->toBeFalse()
        ->and($schema->allowNode('hardBreak')->allowsContent('hardBreak'))->toBeTrue();
});

it('keeps the HTML a custom node renders to when the editor stores HTML', function () {
    $editor = TiptapEditor::make('body')->schemaUsing(nexusSchema(...));
    $html = '<p><a data-type="nexus-link" data-document-id="'.FORMS_NEXUS_ULID.'" data-x="1">Smlouva</a></p>'
        .'<figure data-media-id="42"><img src="/media/42.jpg" onerror="alert(1)" /></figure>';

    expect($editor->sanitizeState($html))->toBe(
        '<p><a data-type="nexus-link" data-document-id="'.FORMS_NEXUS_ULID.'" rel="'.HtmlPolicy::LINK_REL.'">Smlouva</a></p>'
        .'<figure data-media-id="42"><img src="/media/42.jpg" /></figure>'
    );
});

it('strips that HTML from an editor that did not declare the node', function () {
    $html = '<figure data-media-id="42"><img src="/media/42.jpg" /></figure>';

    expect(TiptapEditor::make('body')->sanitizeState($html))->toBe('');
});

it('applies the application registry to every editor', function () {
    app(RichContentExtensions::class)
        ->allowNode('nexusLink', ['documentId' => AttributeRule::pattern('/^[0-9A-Z]{26}$/')->required()],
            renderedAs: ['a' => ['data-document-id' => '/^[0-9A-Z]{26}$/']])
        ->allowMark('comment', ['commentId' => '/^\d+$/'], renderedAs: ['span' => ['data-comment-id' => '/^\d+$/']]);

    $node = nexusLinkNode(['documentId' => FORMS_NEXUS_ULID]);
    $editor = TiptapEditor::make('body')->outputJson();

    expect(cleanDoc($editor, $node)['content'])->toBe([$node])
        ->and($editor->getDocumentSchema()->markAttributes('comment'))->toHaveKey('commentId')
        ->and(TiptapEditor::make('body')->getHtmlPolicy()->getAttributeRules())->toHaveKeys(['a', 'span']);
});

it('applies a field callback after the registry, so a field can narrow what was registered', function () {
    app(RichContentExtensions::class)->allowNode('nexusLink', ['documentId' => '/^[0-9A-Z]{26}$/'],
        renderedAs: ['a' => ['data-document-id' => '/^[0-9A-Z]{26}$/']]);

    $narrow = TiptapEditor::make('body')->outputJson()
        ->schemaUsing(fn (TiptapSchema $schema) => $schema->withoutNodes('nexusLink'));

    expect(cleanDoc($narrow, nexusLinkNode(['documentId' => FORMS_NEXUS_ULID]))['content'])->toBe([])
        ->and($narrow->getHtmlPolicy()->getAttributeRules())->not->toHaveKey('a');
});

it('takes a mark and the HTML it renders to away together', function () {
    app(RichContentExtensions::class)->allowMark('comment', ['commentId' => '/^\d+$/'], renderedAs: ['span' => ['data-comment-id' => '/^\d+$/']]);

    $schema = TiptapEditor::make('body')->schemaUsing(fn (TiptapSchema $s) => $s->withoutMarks('comment', 'bold'))->getDocumentSchema();

    expect($schema->markAttributes('comment'))->toBeNull()
        ->and($schema->markAttributes('bold'))->toBeNull()
        ->and($schema->htmlPolicy()->getAttributeRules())->toBe([])
        ->and($schema->htmlPolicy()->allowsElement('strong'))->toBeFalse()
        ->and($schema->htmlPolicy()->allowsElement('em'))->toBeTrue();
});

it('takes a built-in node HTML away with it, but not an element another type still writes', function () {
    $schema = TiptapSchema::for(TiptapEditor::make('body'))->withoutNodes('codeBlock', 'blockquote');

    expect($schema->htmlPolicy()->allowsElement('pre'))->toBeFalse()
        ->and($schema->htmlPolicy()->allowsElement('blockquote'))->toBeFalse()
        ->and($schema->htmlPolicy()->allowsElement('code'))->toBeTrue();
});

it('refuses a callback that forgot to return the schema', function () {
    TiptapEditor::make('body')
        ->schemaUsing(function (TiptapSchema $schema): void {
            $schema->allowNode('nexusLink');
        })
        ->getDocumentSchema();
})->throws(FormConfigurationException::class, 'returned null');

it('refuses a bad rule where the node is declared', function () {
    TiptapSchema::for(TiptapEditor::make('body'))->allowNode('x', renderedAs: ['div' => ['data-x' => 42]]);
})->throws(InvalidArgumentException::class);
