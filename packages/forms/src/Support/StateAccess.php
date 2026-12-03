<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support;

use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\Hidden;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Forms\Form;

/**
 * Whether the person filling a form could have set a component's value.
 *
 * Every value a save reads comes back from the browser, and the browser can
 * send a value for any key — a disabled input, a read-only one, a field it was
 * never shown. Rendering a field disabled or hiding it is only a promise in the
 * markup; this is the one place the server keeps it. The validation resolver,
 * the save handler and {@see Form::writableData()}
 * all ask here, so a field is locked the same way whichever door its value
 * tries.
 */
final class StateAccess
{
    /**
     * Whether a component is shown. A layout or a field that is hidden — or a
     * `visibleWhen()` that does not hold — carries a value that is nobody's.
     *
     * {@see Hidden} is the exception: it is never shown by design, its value is
     * filled and written on purpose, and its rules are the only thing standing
     * between the record and whatever came back.
     */
    public static function isShown(object $component): bool
    {
        if ($component instanceof Hidden) {
            return true;
        }

        return ! method_exists($component, 'isVisible') || $component->isVisible();
    }

    /**
     * Whether the user could edit a shown component's value: not disabled (on
     * its own, by its layout or by the whole form) and not read-only.
     */
    public static function isEditable(Field|Repeater $component): bool
    {
        if ($component->isDisabled()) {
            return false;
        }

        return ! $component instanceof Field || ! $component->isReadOnly();
    }

    /**
     * Whether a shown component's browser value may be written.
     *
     * An owner who calls `->dehydrated()` on a disabled or read-only field says
     * the value is theirs to write — typically one set on the server through
     * `$set` — and accepts that the browser can change it as well.
     */
    public static function acceptsBrowserValue(Field|Repeater $component): bool
    {
        return self::isEditable($component) || $component->isDehydratedExplicitly();
    }
}
