<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;
use NyonCode\WireTable\Columns\TextColumn;

/*
 * A richContent() cell prints stored editor markup raw. What was stored is not
 * necessarily what the editor wrote, so the cell must not print what runs.
 */

class RichCellXssRecord extends Model
{
    protected $guarded = [];
}

it('prints nothing executable in a richContent() cell', function (string $payload) {
    $cell = strtolower(TextColumn::make('body')->richContent()
        ->formatValue($payload, new RichCellXssRecord(['body' => $payload])));

    expect($cell)
        ->not->toContain('<script')
        ->not->toContain('onerror')
        ->not->toContain('javascript:')
        ->not->toContain('<iframe');
})->with([
    'img onerror' => ['<p><img src=x onerror=alert(1)></p>'],
    'javascript link' => ['<a href="javascript:alert(1)">x</a>'],
    'script element' => ['<p>a</p><script>alert(1)</script>'],
    'iframe' => ['<iframe src="https://evil.example"></iframe>'],
]);

it('narrows the cell to a policy of its own', function () {
    $column = TextColumn::make('body')->richContent()
        ->sanitizeUsing(fn ($policy) => $policy->withoutElements('img'));

    expect($column->formatValue('<p>a<img src="/a.png"></p>', new RichCellXssRecord))->toBe('<p>a</p>');
});

it('prints the cell as stored only when told to, loudly', function () {
    $payload = '<p><img src=x onerror=alert(1)></p>';

    expect(TextColumn::make('body')->richContent()->dangerouslySkipSanitization()
        ->formatValue($payload, new RichCellXssRecord))->toBe($payload);
});

it('leaves a plain html() column exactly as it always was', function () {
    $payload = '<p><img src=x onerror=alert(1)></p>';

    expect(TextColumn::make('body')->html()->formatValue($payload, new RichCellXssRecord))->toBe($payload);
});

it('prints what the application registered, held to its rules', function () {
    app(RichContentExtensions::class)->allowNode(
        'nexusLink',
        attributes: ['documentId' => '/^[0-9A-Z]{26}$/'],
        renderedAs: ['a' => ['data-type' => ['nexus-link'], 'data-document-id' => '/^[0-9A-Z]{26}$/']],
    );

    $stored = '<p><a data-type="nexus-link" data-document-id="01HZY3K4M5N6P7Q8R9S0T1V2W3">A</a>'
        .'<a data-type="evil" data-document-id="x" onclick="alert(1)">B</a></p>';
    $rel = ' rel="'.HtmlPolicy::LINK_REL.'"';

    expect(TextColumn::make('body')->richContent()->formatValue($stored, new RichCellXssRecord))->toBe(
        '<p><a data-type="nexus-link" data-document-id="01HZY3K4M5N6P7Q8R9S0T1V2W3"'.$rel.'>A</a><a'.$rel.'>B</a></p>'
    );
});
