<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Validation\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use NyonCode\WireForms\Support\ConstraintRules;

/**
 * Counts characters where Laravel's `min:` / `max:` would count something else.
 *
 * Laravel's size rules change meaning with the rest of the rule set: next to
 * `numeric` or `integer`, `max:5` caps the *value* at five, not the length. And
 * on a rich editor the stored string is HTML (or Tiptap JSON), whose length is
 * not what the editor's counter shows. {@see ConstraintRules} reaches for this
 * rule in exactly those two cases; everywhere else it emits plain `min:` / `max:`.
 *
 * Rich text is measured as the text a reader sees — tags stripped, entities
 * decoded, or the `text` of every Tiptap JSON node — which is what the editor's
 * own counter counts, so the server never refuses what the counter allowed.
 *
 * An empty value passes: whether the field must be filled is `required()`'s
 * question, not the length's.
 */
final class CharacterLength implements ValidationRule
{
    public function __construct(
        private readonly ?int $min = null,
        private readonly ?int $max = null,
        private readonly bool $richText = false,
        private readonly ?string $minMessage = null,
        private readonly ?string $maxMessage = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_scalar($value) || is_bool($value)) {
            $fail('validation.string')->translate();

            return;
        }

        $length = $this->measure((string) $value);

        if ($this->min !== null && $length < $this->min) {
            $fail($this->minMessage ?? 'validation.min.string')->translate(['min' => (string) $this->min]);

            return;
        }

        if ($this->max !== null && $length > $this->max) {
            $fail($this->maxMessage ?? 'validation.max.string')->translate(['max' => (string) $this->max]);
        }
    }

    private function measure(string $value): int
    {
        if (! $this->richText) {
            return mb_strlen($value);
        }

        $document = str_starts_with(ltrim($value), '{') ? json_decode($value, true) : null;

        if (is_array($document) && ($document['type'] ?? null) === 'doc') {
            return mb_strlen(self::nodeText($document));
        }

        return mb_strlen(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * The text of a Tiptap JSON node and everything under it.
     *
     * @param  array<array-key, mixed>  $node
     */
    private static function nodeText(array $node): string
    {
        $text = is_string($node['text'] ?? null) ? $node['text'] : '';

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (is_array($child)) {
                $text .= self::nodeText($child);
            }
        }

        return $text;
    }
}
