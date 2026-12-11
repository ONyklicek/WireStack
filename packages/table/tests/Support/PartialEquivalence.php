<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Tests\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Assert;

/**
 * Proves a partial answer leaves the page a full render would have left.
 *
 * A request answered with partials is correct only if the page the browser ends
 * up with — the last full render, with each partial morphed over its anchor — is
 * the page a full render of the new state would have drawn. Comparing a partial
 * with its own region proves the region; this compares the whole page, so a
 * region the answer forgot (a total that moved, a scope toggle that appeared) is
 * a failure rather than a gap.
 *
 * Requests go through the real update endpoint with the updates and calls in one
 * payload, as the browser sends them: a property update and the `$commit` that
 * carries it are one request, and the coverage rule is decided per request.
 */
final class PartialEquivalence
{
    /** @var array<string, mixed> */
    public array $snapshot;

    /** The page as the browser has it now: the last full render, with every partial since applied. */
    public string $page;

    /** @var array<string, mixed> */
    public array $effects = [];

    /**
     * @param  class-string<Component>  $component
     * @param  array<string, mixed>  $mount
     */
    public static function mount(string $component, array $mount = []): self
    {
        $test = Livewire::test($component, $mount);
        $self = new self;
        $self->snapshot = $test->snapshot;

        // The page the browser holds is drawn by an update, not by the mount:
        // the two stamp the root differently, and every later answer is an update.
        $self->page = $self->fullRender();

        return $self;
    }

    /**
     * Send one request and apply its answer to the page.
     *
     * @param  array<string, mixed>  $updates
     * @param  list<array{0: string, 1?: array<int, mixed>, 2?: array<string, mixed>}>  $calls
     */
    public function send(array $updates = [], array $calls = [['$commit']]): self
    {
        $response = test()->withHeader('X-Livewire', 'true')->postJson(
            app('livewire')->getUpdateUri(),
            ['components' => [[
                'snapshot' => json_encode($this->snapshot),
                'updates' => $updates,
                'calls' => array_map(fn (array $call): array => [
                    'method' => $call[0],
                    'params' => $call[1] ?? [],
                    'path' => '',
                    'id' => (string) random_int(1, 99999),
                    'metadata' => $call[2] ?? [],
                ], $calls),
            ]]],
        );

        $response->assertOk();

        $this->snapshot = json_decode($response->json('components.0.snapshot'), true);
        $this->effects = $response->json('components.0.effects') ?? [];

        if (isset($this->effects['html'])) {
            $this->page = $this->effects['html'];
        } else {
            $this->page = self::applyIslands($this->page, $this->effects['islandFragments'] ?? []);

            if (isset($this->effects['wirePartials'])) {
                $this->page = self::apply($this->page, $this->effects['wirePartials']);
            }
        }

        return $this;
    }

    /** Whether the last answer was partials alone. */
    public function answeredWithPartials(): bool
    {
        return ! isset($this->effects['html']) && ($this->effects['wirePartials'] ?? []) !== [];
    }

    /** @return list<string> */
    public function partialNames(): array
    {
        return array_keys($this->effects['wirePartials'] ?? []);
    }

    /** What a full render of the current state draws. */
    public function fullRender(): string
    {
        $copy = clone $this;
        $copy->send(calls: [['$refresh']]);

        Assert::assertArrayHasKey('html', $copy->effects, '$refresh renders the component');

        return $copy->page;
    }

    /** The page the browser holds is the page a full render draws. */
    public function assertMatchesFullRender(): self
    {
        Assert::assertSame(self::normalise($this->fullRender()), self::normalise($this->page));

        return $this;
    }

    /** @return list<string> The islands the last answer sent, by name. */
    public function islandNames(): array
    {
        return array_values(array_map(
            fn (string $fragment): string => preg_match('/FRAGMENT:[^\]]*name=([^|\]]+)/', $fragment, $m) ? $m[1] : '',
            $this->effects['islandFragments'] ?? [],
        ));
    }

    /**
     * Put each island fragment's content between its markers in the page, the
     * way Livewire's island morph does.
     *
     * @param  array<int, string>  $fragments
     */
    public static function applyIslands(string $page, array $fragments): string
    {
        foreach ($fragments as $fragment) {
            Assert::assertMatchesRegularExpression('/^<!--\[if FRAGMENT:[^\]]*name=([^|\]]+)\|token=([^|\]]+)/', $fragment);
            preg_match('/^<!--\[if FRAGMENT:[^\]]*name=([^|\]]+)\|token=([^|\]]+)[^\]]*\]><!\[endif\]-->(.*)<!--\[if ENDFRAGMENT:[^\]]*\]><!\[endif\]-->$/s', $fragment, $m);
            [, $name, $token, $content] = $m;

            $island = '/(<!--\[if FRAGMENT:[^\]]*name='.preg_quote($name, '/').'\|token='.preg_quote($token, '/').'[^\]]*\]><!\[endif\]-->)(.*?)(<!--\[if ENDFRAGMENT:[^\]]*name='.preg_quote($name, '/').'\|token='.preg_quote($token, '/').'[^\]]*\]><!\[endif\]-->)/s';

            Assert::assertMatchesRegularExpression($island, $page, "the page holds the island {$name}");

            $page = (string) preg_replace_callback($island, fn (array $parts): string => $parts[1].$content.$parts[3], $page, 1);
        }

        return $page;
    }

    /**
     * Morph each partial over its anchor, the way `support/partials.js` does.
     *
     * @param  array<string, string>  $partials
     */
    public static function apply(string $page, array $partials): string
    {
        [$document, $root] = self::parse($page);
        $xpath = new DOMXPath($document);

        foreach ($partials as $name => $html) {
            $anchors = $xpath->query('//*[@*[name()="wire:partial"]="'.$name.'"]');

            // Zero anchors is a normal outcome in the browser (the row left the
            // page), and the partial is dropped there too.
            if ($anchors === false || $anchors->length !== 1) {
                continue;
            }

            $anchor = $anchors->item(0);
            $incoming = self::fragment($document, $html, $anchor->parentNode instanceof DOMElement ? $anchor->parentNode->tagName : 'div');

            if ($incoming !== null) {
                $anchor->parentNode->replaceChild($incoming, $anchor);
            }
        }

        return $document->saveHTML($root);
    }

    /**
     * Two renders of one state differ only where Livewire stamps the request:
     * the snapshot, the effects and the id.
     */
    public static function normalise(string $html): string
    {
        [$document, $root] = self::parse($html);

        foreach (['wire:snapshot', 'wire:effects', 'wire:id'] as $attribute) {
            $root->removeAttribute($attribute);
        }

        return $document->saveHTML($root);
    }

    /** @return array{0: DOMDocument, 1: DOMElement} */
    private static function parse(string $html): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);
        $root = null;

        foreach ($body->childNodes as $node) {
            if ($node instanceof DOMElement) {
                $root = $node;

                break;
            }
        }

        Assert::assertInstanceOf(DOMElement::class, $root, 'the render has a root element');

        return [$document, $root];
    }

    private static function fragment(DOMDocument $into, string $html, string $parentTag): ?DOMElement
    {
        // A row or a footer cannot be parsed outside a table: the parser drops
        // the tags. The browser builds the wrapper from the anchor's parent for
        // the same reason.
        $wrapped = match ($parentTag) {
            'tbody', 'thead', 'tfoot' => '<table><'.$parentTag.'>'.$html.'</'.$parentTag.'></table>',
            'table' => '<table>'.$html.'</table>',
            default => '<div>'.$html.'</div>',
        };

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><html><body>'.$wrapped.'</body></html>', LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        $container = $xpath->query('//body/*')->item(0);

        if ($parentTag !== 'div' && $parentTag !== 'table') {
            $container = $container?->getElementsByTagName($parentTag)->item(0);
        }

        foreach ($container?->childNodes ?? [] as $node) {
            if ($node instanceof DOMElement) {
                $imported = $into->importNode($node, true);

                return $imported instanceof DOMElement ? $imported : null;
            }
        }

        return null;
    }
}
