<?php

declare(strict_types=1);

/**
 * An icon's size is the `$size` argument of `icon()`, and only that.
 *
 * `icon($name, $size = 'w-4 h-4', $class = '')` puts both on the same `<svg>`,
 * so a size written into `$class` does not replace the size, it adds a second
 * one: `class="w-4 h-4 h-6 w-6"`. Which of the two the browser draws is then
 * decided by the order of the rules in the stylesheet, not by anything in the
 * view — Tailwind 4 happens to emit the larger value last, so `h-6` won and
 * `w-3.5` lost, silently. A hundred calls had drifted into that shape.
 *
 * ## What counts
 *
 * A call whose third argument starts with a string literal holding a bare
 * width/height utility (`w-5`, `h-3.5`, `size-4`, `w-[18px]`). A responsive or
 * state variant (`sm:w-5`) is a deliberate override and passes; a size held in a
 * variable is out of reach of a source scan — pass it as `$size` instead.
 */

/**
 * The source of each `icon()` call's arguments, split at top-level commas.
 *
 * @return list<array{0: int, 1: list<string>}> offset of the call and its raw arguments
 */
function iconCallArguments(string $source): array
{
    $calls = [];

    preg_match_all('/(?<![\w>$:])icon\(/', $source, $matches, PREG_OFFSET_CAPTURE);

    foreach ($matches[0] as [$opening, $start]) {
        $arguments = [];
        $from = $start + strlen($opening);
        $depth = 0;
        $quote = null;
        $length = strlen($source);

        for ($i = $from; $i < $length; $i++) {
            $char = $source[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(' || $char === '[') {
                $depth++;
            } elseif (($char === ')' || $char === ']') && $depth > 0) {
                $depth--;
            } elseif ($char === ',' && $depth === 0) {
                $arguments[] = trim(substr($source, $from, $i - $from));
                $from = $i + 1;
            } elseif ($char === ')') {
                $arguments[] = trim(substr($source, $from, $i - $from));

                break;
            }
        }

        $calls[] = [$start, $arguments];
    }

    return $calls;
}

function iconClassCarriesSize(string $argument): bool
{
    if (preg_match("/^'([^']*)'/", $argument, $literal) !== 1) {
        return false;
    }

    return preg_match('/(?<![\w:-])(?:w|h|size)-(?:\d+(?:\.\d+)?|px|\[[^\]]+\])(?![\w.-])/', $literal[1]) === 1;
}

it('sizes every shipped icon through its size argument alone', function () {
    $offenders = [];

    $root = dirname(__DIR__, 2);
    $views = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/packages', FilesystemIterator::SKIP_DOTS)),
        '#/packages/[^/]+/resources/views/.+\.blade\.php$#',
    );

    foreach ($views as $view) {
        $source = (string) file_get_contents($view->getPathname());

        foreach (iconCallArguments($source) as [$offset, $arguments]) {
            if (isset($arguments[2]) && iconClassCarriesSize($arguments[2])) {
                $offenders[] = substr($view->getPathname(), strlen($root) + 1).':'.(substr_count($source, "\n", 0, $offset) + 1);
            }
        }
    }

    expect($offenders)->toBe([], "A size in icon()'s class argument stacks on top of its size argument — pass it as the second argument:\n".implode("\n", $offenders));
});

it('reads an icon call through nested brackets and quoted commas', function () {
    $calls = iconCallArguments("{!! icon('chevron-down', 'w-4 h-4', 'h-5, w-5', '', [':class' => \"{ 'a': f(1, 2) }\"]) !!} ->icon('x')");

    expect($calls)->toHaveCount(1)
        ->and($calls[0][1])->toBe(["'chevron-down'", "'w-4 h-4'", "'h-5, w-5'", "''", "[':class' => \"{ 'a': f(1, 2) }\"]"]);
});

it('tells a size in the class argument from a variant or a colour', function (string $argument, bool $carries) {
    expect(iconClassCarriesSize($argument))->toBe($carries);
})->with([
    'bare width' => ["'w-5'", true],
    'fraction' => ["'shrink-0 h-3.5 w-3.5'", true],
    'size utility' => ["'size-4 text-gray-400'", true],
    'arbitrary' => ["'w-[18px]'", true],
    'before a concatenation' => ["'h-5 w-5 '.\$x", true],
    'responsive variant' => ["'sm:w-5 sm:h-5'", false],
    'colour only' => ["'text-gray-400 dark:text-gray-500'", false],
    'full width' => ["'w-full'", false],
    'a variable' => ['$iconClass', false],
]);
