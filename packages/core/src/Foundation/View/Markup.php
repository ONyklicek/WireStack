<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\View;

/**
 * Markup that is repeated per row, with the indentation of its Blade source taken out.
 *
 * A view is written to be read, so it is indented and split over lines. When the same
 * view is compiled once and spliced into every row (see {@see Skeleton}), that layout
 * is paid for again on every row: an editable cell was 2.7 kB of which about a third
 * was newlines and indentation, and each run of it between two tags is a text node
 * the browser builds and Livewire's morph walks on every update — fourteen of them in
 * one text-input cell, for nothing that is ever drawn.
 *
 * Two things are taken out, and nothing else:
 *
 * - **whitespace between two tags** — a text node holding nothing but whitespace;
 * - **line breaks inside a tag** — between attributes, and inside an attribute value
 *   (an `x-data` object written over several lines), each run of whitespace that
 *   contains a line break becomes one space.
 *
 * Text with something in it is left as it is, and so is a value without a line break.
 *
 * **Only for markup whose layout does not depend on that whitespace.** Between two
 * inline elements a run of whitespace renders as a space, so this is for the views
 * that own their markup and are laid out with flex, grid or positioning — an editable
 * cell — and never for content, a `<pre>` or a `<textarea>`, which this does not
 * recognise.
 */
final class Markup
{
    /** One opening or closing tag, with its quoted attribute values kept whole. */
    private const TAG = '~<[a-zA-Z/!][^\s>"\'/]*(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>~';

    public static function squeeze(string $html): string
    {
        $html = preg_replace_callback(self::TAG, static fn (array $tag): string => self::squeezeTag($tag[0]), $html) ?? $html;

        return trim(preg_replace('~>\s+<~', '><', $html) ?? $html);
    }

    private static function squeezeTag(string $tag): string
    {
        if (! str_contains($tag, "\n")) {
            return $tag;
        }

        $parts = preg_split('~("[^"]*"|\'[^\']*\')~', $tag, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$tag];

        foreach ($parts as $i => $part) {
            $parts[$i] = $i % 2 === 1
                // A quoted value: only the runs that break a line.
                ? (preg_replace('~[ \t]*\R\s*~', ' ', $part) ?? $part)
                // Between attributes: any run, and none before the end of the tag.
                : (preg_replace('~\s+~', ' ', $part) ?? $part);
        }

        return preg_replace('~\s+(/?>)$~', '$1', implode('', $parts)) ?? $tag;
    }
}
