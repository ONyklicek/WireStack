<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\FilesystemException;
use League\Flysystem\Local\LocalFilesystemAdapter;
use NyonCode\WireModuleMedia\Exceptions\MediaException;

/**
 * Moving bytes between a disk and the local scratch space image work needs.
 *
 * GD, Imagick and every other resizer read and write *files*, and a disk is not
 * one: on S3, GCS or any other Flysystem adapter a stored path is a key, and
 * `Storage::path()` answers a string that names nothing on this server. So the
 * original is read through the disk's own stream into a temporary file, the
 * work happens there, and every result is written back through the disk —
 * with a visibility and a content type, because a bucket infers neither.
 *
 * **A local disk is read in place.** Copying a photograph to read it is a cost
 * a local disk does not need to pay, and its adapter is the one case where a
 * path is known to be a file. Nothing else is asked for `path()`.
 *
 * The scratch directory is removed when the work returns or throws, so a
 * failed resize leaves nothing behind in the temp directory either.
 */
final class DiskFiles
{
    /**
     * Run `$work` with a local file holding the stored bytes, and a scratch
     * directory for whatever it makes.
     *
     * @template TResult
     *
     * @param  Closure(string $source, string $scratch): TResult  $work
     * @return TResult
     *
     * @throws MediaException when the disk will not hand the file over
     * @throws FilesystemException when a disk configured to throw does so
     */
    public function withLocalCopy(Filesystem $disk, string $path, Closure $work, ?string $local = null): mixed
    {
        $scratch = $this->scratch();

        try {
            $source = $local !== null && is_file($local) ? $local : ($this->inPlace($disk, $path) ?? $this->download($disk, $path, $scratch));

            return $work($source, $scratch);
        } finally {
            $this->remove($scratch);
        }
    }

    /**
     * Write a local file to the disk, with the content type and visibility a
     * remote disk would otherwise guess.
     *
     * Overwrites whatever is at `$path`: writing the same thumbnail twice is the
     * same thumbnail, which is what makes a retried job safe.
     *
     * @throws MediaException when the disk refuses the bytes
     * @throws FilesystemException when a disk configured to throw does so
     */
    public function put(Filesystem $disk, string $path, string $local, string $mimeType, ?string $visibility): void
    {
        $stream = @fopen($local, 'rb') ?: throw MediaException::unwritable($path);

        // `mimetype` is Flysystem's own option and what most adapters read;
        // `ContentType` is the S3 parameter, passed through as written.
        $options = ['mimetype' => $mimeType, 'ContentType' => $mimeType];

        if ($visibility !== null) {
            $options['visibility'] = $visibility;
        }

        try {
            $written = $disk->writeStream($path, $stream, $options);
        } finally {
            is_resource($stream) && fclose($stream);
        }

        if ($written === false) {
            throw MediaException::unwritable($path);
        }
    }

    /**
     * The visibility a copy of this file is written with.
     *
     * `wire-module-media.thumbnails.visibility` when it is set, otherwise the
     * original's own — a thumbnail of a private file is as private as the file.
     * Null where the disk cannot say (a bucket with ACLs switched off answers
     * by throwing), and the disk's default then applies.
     */
    public function visibilityFor(Filesystem $disk, string $original): ?string
    {
        $configured = config('wire-module-media.thumbnails.visibility');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        try {
            return $disk->getVisibility($original);
        } catch (FilesystemException) {
            // A probe, not a swallowed failure: "the disk keeps no visibility"
            // is an answer, and the write below then takes the disk's default.
            return null;
        }
    }

    /** The real file behind a path on a local disk — and nowhere else. */
    private function inPlace(Filesystem $disk, string $path): ?string
    {
        if (! $disk instanceof FilesystemAdapter || ! $disk->getAdapter() instanceof LocalFilesystemAdapter) {
            return null;
        }

        $absolute = $disk->path($path);

        return is_file($absolute) ? $absolute : null;
    }

    private function download(Filesystem $disk, string $path, string $scratch): string
    {
        $stream = $disk->readStream($path);

        if (! is_resource($stream)) {
            throw MediaException::unreadable($path);
        }

        $target = $scratch.'/source';

        try {
            file_put_contents($target, $stream) !== false || throw MediaException::unreadable($path);
        } finally {
            fclose($stream);
        }

        return $target;
    }

    private function scratch(): string
    {
        $directory = sys_get_temp_dir().'/wire-media-'.bin2hex(random_bytes(8));

        mkdir($directory, 0700, true);

        return $directory;
    }

    private function remove(string $directory): void
    {
        foreach (glob($directory.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($directory);
    }
}
