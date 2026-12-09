<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Modals\Support;

use NyonCode\WireCore\Exceptions\ModalCloseException;

/**
 * The JavaScript a modal shell runs to tell the server it was dismissed.
 *
 * Escape, the backdrop, the X and the sheet grabber all call the host's close
 * action. Without an island that call renders the whole component: on a page
 * whose modal sits over a large table, cancelling a dialog that changed nothing
 * answered with every row again (2.6 MB on a 104-row order, three seconds of
 * main thread on an office PC). A host that draws its modals in an island names
 * it, and the close call targets that island alone — `$wire.$island(name)`, the
 * same targeting a `wire:island` attribute gives a click.
 *
 * Only for a close that changes nothing outside the modal. A submit still
 * renders the component, because what it wrote is drawn behind the dialog.
 */
final class ModalClose
{
    private const TOKEN = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    private const ISLAND = '/^[A-Za-z0-9_-]+$/';

    /** `$wire.close()` or `$wire.$island('name').close()`; null when nothing is called. */
    public static function call(?string $action, ?string $island = null): ?string
    {
        if ($action === null || $action === '') {
            return null;
        }

        // Both land inside an Alpine attribute: anything but a plain name would
        // be code, not a name.
        if (! preg_match(self::TOKEN, $action)) {
            throw ModalCloseException::invalidAction($action);
        }

        if ($island === null || $island === '') {
            return '$wire.'.$action.'()';
        }

        if (! preg_match(self::ISLAND, $island)) {
            throw ModalCloseException::invalidIsland($island);
        }

        return "\$wire.\$island('".$island."').".$action.'()';
    }
}
