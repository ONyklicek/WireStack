<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Support;

/**
 * Which parts of the table's modal state the browser may write.
 *
 * The modal stack and the halt live in the public `tableState`, so every key of
 * them is one `$wire.set()` away. Most of it is the server's decision about the
 * modal and is read back as such: which action a frame runs and on which record,
 * what kind of action it is, a halt's validation rules, the redirect after it.
 * A forged write to any of those runs a different action, on a different
 * record, past rules the server never chose.
 *
 * What the browser legitimately writes is what the modals bind: the form fields
 * (each frame's `data`, the halt's `formData`) and the two visibility flags the
 * close buttons and Escape clear. Everything else under `modal` is refused.
 */
final class ModalStateWrites
{
    public static function allows(string $path): bool
    {
        if ($path !== 'modal' && ! str_starts_with($path, 'modal.')) {
            return true;
        }

        return in_array($path, ['modal.open', 'modal.halt.show'], true)
            || self::within($path, 'modal.halt.formData')
            || preg_match('/^modal\.actions\.\d+\.data(\.|$)/', $path) === 1;
    }

    private static function within(string $path, string $root): bool
    {
        return $path === $root || str_starts_with($path, $root.'.');
    }
}
