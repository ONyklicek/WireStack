<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Html;

use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;
use NyonCode\WireCore\Foundation\Mentions\MentionRenderer;

/**
 * Stored rich content, made ready to print: sanitised, then its mentions read
 * back from the database.
 *
 * The one path every display surface takes — `<x-wire::rich-content>`,
 * `HtmlEntry`, `TextColumn::richContent()` — so the order cannot differ between
 * them. Sanitising comes first: a mention is rebuilt from the identity the
 * document stores, by code, with a name and URL the application resolves, so
 * nothing the author typed reaches the page after the sanitiser has seen it.
 */
final class RichContentRenderer
{
    public function __construct(
        private readonly SanitizesHtml $sanitizer,
        private readonly MentionRenderer $mentions,
    ) {}

    /**
     * @param  string|null  $zone  The mount point the calling page read in `mount()`,
     *                             for mentions linked through a resource's own pages.
     */
    public function render(string $html, HtmlPolicy $policy, ?string $zone = null): string
    {
        return $this->mentions->render($this->sanitizer->sanitize($html, $policy), $zone);
    }

    /**
     * The markup exactly as stored, mentions resolved — for content only
     * trusted authors can write. Reached only through a
     * `dangerouslySkipSanitization()` switch.
     */
    public function renderTrusted(string $html, ?string $zone = null): string
    {
        return $this->mentions->render($html, $zone);
    }
}
