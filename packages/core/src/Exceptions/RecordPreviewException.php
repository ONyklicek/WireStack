<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Exceptions;

use InvalidArgumentException;
use NyonCode\WireCore\Foundation\Contracts\WireException;
use NyonCode\WireCore\Foundation\Enums\PreviewDevice;

/**
 * Thrown when a record preview is given a device it does not know.
 *
 * Dropping the name instead would draw a switcher one button short, with nothing
 * pointing at the typo that removed it.
 */
final class RecordPreviewException extends InvalidArgumentException implements WireException
{
    public static function unknownDevice(mixed $device): self
    {
        $given = is_scalar($device) ? (string) $device : get_debug_type($device);

        return new self(
            "Unknown preview device [{$given}]. Use one of ["
            .implode(', ', array_column(PreviewDevice::cases(), 'value')).'] or a PreviewDevice case.'
        );
    }
}
