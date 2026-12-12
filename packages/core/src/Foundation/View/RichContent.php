<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\View;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;
use NyonCode\WireCore\Foundation\Html\RichContentRenderer;
use NyonCode\WireForms\Components\TiptapEditor;

/**
 * Rich-text content, with its mentions read back from the database:
 * `<x-wire::rich-content :html="$post->body" />`.
 *
 * This is how content written in a {@see TiptapEditor}
 * with mentions is displayed. `{!! $post->body !!}` would print the identities
 * the document stores and no links at all — the mention's name and URL are
 * deliberately not in there, so that a renamed record reads renamed everywhere
 * it was ever mentioned and a link cannot outlive the permission behind it.
 *
 * The markup is sanitised first ({@see SanitizesHtml}, against
 * {@see HtmlPolicy::richContent()} plus the application's
 * {@see RichContentExtensions} unless a `policy` is passed), so a stored
 * `<img onerror>` or `javascript:` link is gone before anything is printed —
 * including content saved before the editors sanitised on write. Content that
 * only trusted authors can write may opt out, loudly:
 * `<x-wire::rich-content :html="$page->body" dangerously-skip-sanitization />`.
 */
class RichContent extends Component
{
    public string $content;

    /**
     * @param  string|null  $html  The stored document.
     * @param  string|null  $zone  The mount point the calling page read in `mount()`,
     *                             for mentions linked through a resource's own pages.
     * @param  HtmlPolicy|null  $policy  What survives sanitisation; default {@see HtmlPolicy::richContent()}
     *                                   with the registered {@see RichContentExtensions}.
     * @param  bool  $dangerouslySkipSanitization  Print the stored markup as it is. Trusted content only.
     */
    public function __construct(
        ?string $html = null,
        ?string $zone = null,
        public ?string $class = null,
        ?HtmlPolicy $policy = null,
        bool $dangerouslySkipSanitization = false,
    ) {
        $renderer = app(RichContentRenderer::class);

        $this->content = $dangerouslySkipSanitization
            ? $renderer->renderTrusted($html ?? '', $zone)
            : $renderer->render($html ?? '', $policy ?? app(RichContentExtensions::class)->htmlPolicy(), $zone);
    }

    public function render(): View
    {
        return view('wire-core::foundation.rich-content');
    }
}
