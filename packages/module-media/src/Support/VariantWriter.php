<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use League\Flysystem\FilesystemException;
use NyonCode\WireModuleMedia\Contracts\CropsThumbnails;
use NyonCode\WireModuleMedia\Contracts\MakesThumbnails;
use NyonCode\WireModuleMedia\Exceptions\MediaException;
use NyonCode\WireModuleMedia\ValueObjects\CropBox;

/**
 * One copy of one image: resized — or cut to a box — into scratch space, then
 * written to the disk.
 *
 * The format is the destination's extension: `.webp` for every copy, `.avif`
 * for the twin {@see AvifVariants} asks for. A box goes to a thumbnailer that
 * can crop ({@see CropsThumbnails}); one that cannot makes an ordinary scaled
 * copy at the box's longest side instead, which a view still frames around the
 * focal point with `object-fit: cover`.
 */
final readonly class VariantWriter
{
    public function __construct(private MakesThumbnails $thumbnailer, private DiskFiles $files = new DiskFiles) {}

    /**
     * One copy and, where `$avif`, its AVIF twin beside it.
     *
     * `$kept` is the copy the row already lists and is to keep — null to make
     * it. A WebP that is made takes a new AVIF twin with it, so a crop around a
     * moved focal point never leaves an AVIF of the old crop behind; a kept one
     * keeps its twin, and gains one where it had none.
     *
     * @return array{webp: string|null, avif: string|null, local: string|null} The stored paths, and the local copy made in this run.
     *
     * @throws MediaException when the disk refuses a copy
     * @throws FilesystemException when a disk configured to throw does so
     */
    public function pair(Filesystem $storage, string $source, string $scratch, string $key, string $relative, int $edge, ?CropBox $box, ?string $kept, ?string $keptAvif, bool $avif, ?string $visibility): array
    {
        $local = null;
        $webp = $kept;

        if ($webp === null && $this->write($storage, $source, $scratch.'/'.$key.'.webp', $relative, $edge, $box, $visibility)) {
            [$webp, $local] = [$relative, $scratch.'/'.$key.'.webp'];
        }

        if (! $avif || $webp === null) {
            return ['webp' => $webp, 'avif' => null, 'local' => $local];
        }

        if ($kept !== null && $keptAvif !== null) {
            return ['webp' => $webp, 'avif' => $keptAvif, 'local' => $local];
        }

        $twin = AvifVariants::pathFor($webp);
        $made = $this->write($storage, $source, $scratch.'/'.$key.'.avif', $twin, $edge, $box, $visibility);

        return ['webp' => $webp, 'avif' => $made ? $twin : null, 'local' => $local];
    }

    /**
     * @param  int  $edge  The longest edge — or, for a box, the width of the copy.
     * @return bool False when the thumbnailer made nothing.
     *
     * @throws MediaException when the disk refuses the copy
     * @throws FilesystemException when a disk configured to throw does so
     */
    public function write(Filesystem $storage, string $source, string $local, string $relative, int $edge, ?CropBox $box, ?string $visibility): bool
    {
        $made = match (true) {
            $box === null => $this->thumbnailer->make($source, $local, $edge),
            $this->thumbnailer instanceof CropsThumbnails => $this->thumbnailer->crop($source, $local, $box, $edge),
            default => $this->thumbnailer->make($source, $local, (int) max($edge, round($edge / $box->ratio()))),
        };

        if (! $made || ! is_file($local)) {
            return false;
        }

        $this->files->put($storage, $relative, $local, self::typeOf($local), $visibility);

        return true;
    }

    /**
     * What the copy is, read from the copy: GD writes WebP, and a thumbnailer
     * bound in its place may not. An `.avif` is what it was asked to be — the
     * thumbnailer promised as much, and not every `libmagic` knows the type.
     */
    private static function typeOf(string $local): string
    {
        if (str_ends_with(strtolower($local), '.avif')) {
            return 'image/avif';
        }

        $type = @mime_content_type($local);

        return is_string($type) && str_starts_with($type, 'image/') ? $type : 'image/webp';
    }
}
