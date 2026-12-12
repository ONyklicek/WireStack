<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Contracts;

use NyonCode\WireCore\Foundation\Html\HtmlPolicy;

/**
 * Reduces untrusted HTML to what an {@see HtmlPolicy} allows.
 *
 * The one owner of HTML sanitisation in the stack: rich-text fields call it on
 * the way into the database, and every surface that prints rich content calls
 * it again on the way out, because what is already stored was written before
 * either rule existed. Bind your own implementation to replace it everywhere at
 * once.
 *
 * An implementation must be idempotent — sanitising its own output changes
 * nothing — and must never return markup the policy does not allow.
 */
interface SanitizesHtml
{
    /** The HTML with everything the policy does not allow removed. */
    public function sanitize(string $html, HtmlPolicy $policy): string;
}
