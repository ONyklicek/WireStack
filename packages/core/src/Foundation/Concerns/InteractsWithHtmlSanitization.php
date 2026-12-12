<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Contracts\SanitizesHtml;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;

/**
 * The owner-facing switches for how much of a rich-text value survives
 * sanitisation — shared by the editors that store it and the surfaces that
 * print it, so both are configured the same way.
 *
 * Sanitisation is on by default and always has a policy: the host's own
 * {@see defaultHtmlPolicy()} (an editor's is what its extensions can produce),
 * replaced or adjusted through {@see sanitizeUsing()}. The work itself is the
 * {@see SanitizesHtml} contract's; this only decides which policy it gets.
 */
trait InteractsWithHtmlSanitization
{
    protected HtmlPolicy|Closure|null $htmlPolicy = null;

    protected bool $skipsHtmlSanitization = false;

    /**
     * Set the HTML policy: an HtmlPolicy, or a Closure that receives the
     * default policy and returns the one to use — `fn (HtmlPolicy $policy) => $policy->withoutElements('img')`.
     */
    public function sanitizeUsing(HtmlPolicy|Closure|null $policy): static
    {
        $this->htmlPolicy = $policy;

        return $this;
    }

    /**
     * Keep the HTML exactly as written — no sanitisation at all. Only for content
     * that nobody but trusted authors can write; never for user input.
     */
    public function dangerouslySkipSanitization(bool $condition = true): static
    {
        $this->skipsHtmlSanitization = $condition;

        return $this;
    }

    public function isHtmlSanitized(): bool
    {
        return ! $this->skipsHtmlSanitization;
    }

    /** The policy in force: the default, or what {@see sanitizeUsing()} made of it. */
    public function getHtmlPolicy(): HtmlPolicy
    {
        if ($this->htmlPolicy instanceof HtmlPolicy) {
            return $this->htmlPolicy;
        }

        $default = $this->defaultHtmlPolicy();

        return $this->htmlPolicy instanceof Closure
            ? ($this->htmlPolicy)($default)
            : $default;
    }

    /** The HTML reduced to the policy, or untouched when sanitisation is skipped. */
    public function sanitizeHtml(string $html): string
    {
        if ($this->skipsHtmlSanitization) {
            return $html;
        }

        return app(SanitizesHtml::class)->sanitize($html, $this->getHtmlPolicy());
    }

    /**
     * What survives when nothing was configured: {@see HtmlPolicy::richContent()}
     * plus what the application registered in {@see RichContentExtensions}. An
     * editor narrows this to its extensions.
     */
    protected function defaultHtmlPolicy(): HtmlPolicy
    {
        return app(RichContentExtensions::class)->htmlPolicy();
    }
}
