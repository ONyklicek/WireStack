<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use NyonCode\WireModuleMedia\Actions\MakeThumbnail;
use NyonCode\WireModuleMedia\Actions\StoreUpload;

/**
 * What a stored file actually is, read from the disk.
 *
 * The module's oldest rule — *what a browser says a file is, is a claim; what
 * the stored file is, is a fact* — used to live inside {@see StoreUpload}
 * as two private methods. Replacing an original has to establish exactly the
 * same facts about exactly the same kind of file, and a second copy of "hash it,
 * measure it, suppress the warning a PDF raises" would be the copy that drifts.
 *
 * Every method takes a **local** file. On a disk that has none — S3, any
 * remote adapter — the caller hands in the upload's own temporary file or a
 * copy read through the disk's stream ({@see DiskFiles}), so the facts are the
 * same whichever disk the bytes went to.
 *
 * The answers are allowed to be null, and null is ordinary: a PDF has no
 * pixels to measure, and a file that is not there has nothing to hash.
 */
final class StoredFileFacts
{
    /** The sha-256 of the bytes, or null for a file that is not there. */
    public static function checksum(string $absolute): ?string
    {
        if (! is_file($absolute)) {
            return null;
        }

        $hash = @hash_file('sha256', $absolute);

        return is_string($hash) ? $hash : null;
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    public static function dimensions(string $absolute): array
    {
        if (! is_file($absolute)) {
            return [null, null];
        }

        // Suppressed on purpose: this is asked of every stored file, and a PDF
        // is not an image — which getimagesize() reports by warning rather than
        // by answering.
        $size = @getimagesize($absolute);

        return $size === false ? [null, null] : [(int) $size[0], (int) $size[1]];
    }

    /**
     * The picture's average colour, as `#rrggbb`.
     *
     * A one-pixel downscale of the smallest copy {@see MakeThumbnail} has just
     * made, read from its local scratch file — free where the resize is already
     * happening, and enough for a grid to have its shape and its rough colours
     * before a single image has arrived. A blurhash would
     * be prettier and is a dependency; this is one GD call.
     *
     * Null on a server without GD, exactly like everything else here: a
     * thumbnail is a convenience and nothing about it may fail an upload.
     */
    public static function averageColour(string $absolute): ?string
    {
        if (! extension_loaded('gd') || ! is_file($absolute)) {
            return null;
        }

        $image = @imagecreatefromstring((string) @file_get_contents($absolute));

        if ($image === false) {
            return null;
        }

        $pixel = imagecreatetruecolor(1, 1);
        imagecopyresampled($pixel, $image, 0, 0, 0, 0, 1, 1, imagesx($image), imagesy($image));

        $rgb = imagecolorat($pixel, 0, 0);

        imagedestroy($image);
        imagedestroy($pixel);

        return sprintf('#%02x%02x%02x', ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
    }
}
