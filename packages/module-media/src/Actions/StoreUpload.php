<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Actions;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use NyonCode\WireModuleMedia\Exceptions\MediaException;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Models\MediaFolder;
use NyonCode\WireModuleMedia\Support\DiskFiles;
use NyonCode\WireModuleMedia\Support\MediaAccess;
use NyonCode\WireModuleMedia\Support\StoredFileFacts;
use NyonCode\WireModuleMedia\Support\Thumbnails;
use NyonCode\WireModuleMedia\Support\UploadLimits;
use Throwable;

/**
 * An upload becomes a row — the one place that decides what that means.
 *
 * Three surfaces put files into the library: the manager's drop zone, the picker
 * modal, and the resource's own create page — the last through {@see record()},
 * since its file is already stored by the time it arrives. They were about to grow three
 * versions of the same eight lines, and the version that drifts first is always
 * the one nobody is looking at.
 *
 * What it decides, in order:
 *
 * 1. **The bytes go to the disk the application configured.** A disk that
 *    refuses answers `false` or raises, depending on how it is configured, and
 *    both mean the same thing here: no row.
 * 2. **The same file is not stored twice.** The sha-256 of the stored bytes is
 *    matched against the library, and an upload of a file that is already there
 *    hands back the existing row and deletes the copy it just made. The same
 *    photo uploaded from three screens should be one row with one URL and one
 *    alt text, or every use of it drifts apart.
 * 3. **What is recorded is read from the disk**, never from the upload. What a
 *    browser says a file is, is a claim; what the stored file is, is a fact.
 *    {@see StoredFileFacts} owns that reading, because replacing an original has
 *    to establish the same facts about the same file.
 */
final readonly class StoreUpload
{
    public function __construct(private DiskFiles $files = new DiskFiles) {}

    /**
     * Store one upload, or answer null when the disk would not take it.
     *
     * The `$duplicate` flag says which of the two successes happened, because
     * "already in the library" is worth telling a person and is not an error.
     *
     * @throws ValidationException when the file is not one the library takes
     *                             ({@see UploadLimits}) — refused before a byte is written
     */
    public function __invoke(UploadedFile $upload, ?MediaFolder $folder = null, ?bool &$duplicate = null): ?Media
    {
        $duplicate = false;

        UploadLimits::check($upload);

        $disk = (string) config('wire-module-media.disk', 'public');
        $directory = (string) config('wire-module-media.directory', 'media');

        try {
            $path = $upload->store($directory, $disk);
        } catch (FilesystemException) {
            $path = false;
        }

        if (! is_string($path) || $path === '') {
            return null;
        }

        // The upload's own temporary file is the same bytes, and reading them
        // there spares a remote disk the round trip.
        return $this->record($disk, $path, $upload->getClientOriginalName(), $folder, $duplicate, $upload->getRealPath() ?: null);
    }

    /**
     * Turn a file already on the disk into a row.
     *
     * The half of an upload that does not care how the bytes arrived — the
     * resource's create page has its file stored by `FileUpload` and comes in
     * here, so its rows are hashed, measured, de-duplicated and thumbnailed
     * exactly like the drop zone's.
     *
     * On any disk: the bytes are hashed and measured from `$local` when the
     * caller has them on this server, and otherwise from a copy read through
     * the disk's stream — never from `Storage::path()`, which on S3 names
     * nothing.
     */
    public function record(string $disk, string $path, string $name, ?MediaFolder $folder = null, ?bool &$duplicate = null, ?string $local = null): Media
    {
        $duplicate = false;
        $storage = Storage::disk($disk);

        UploadLimits::checkStored($storage, $path);

        // Asked rather than assumed: the create page hands in whatever path its
        // field dehydrated to, and a disk that lost the file must not throw here.
        $exists = $path !== '' && $storage->exists($path);

        [$checksum, $width, $height] = $exists ? $this->facts($storage, $path, $local) : [null, null, null];

        if ($checksum !== null) {
            $existing = $this->existingCopy($checksum);

            if ($existing !== null) {
                // The copy just written is redundant the moment the row it would
                // have belonged to turns out to exist. Left behind, every repeat
                // upload would add a file nothing points at.
                $storage->delete($path);

                $duplicate = true;

                return $existing;
            }
        }

        try {
            $media = Media::create([
                'folder_id' => $folder?->id,
                'disk' => $disk,
                'path' => $path,
                'name' => $name !== '' ? $name : basename($path),
                'mime_type' => $exists ? ($storage->mimeType($path) ?: null) : null,
                'size' => $exists ? $storage->size($path) : 0,
                'width' => $width,
                'height' => $height,
                'checksum' => $checksum,
                'uploaded_by' => Auth::id() === null ? null : (string) Auth::id(),
            ]);
        } catch (Throwable $e) {
            // The bytes are on the disk and no row will ever point at them: on a
            // public disk, a file anybody with the URL can still fetch.
            $storage->delete($path);

            throw $e;
        }

        // After the row exists. On a queue where one is being worked, because
        // resizing a large photograph is seconds the person who dropped it spends
        // watching a spinner — and inline otherwise, because a queue nobody works
        // would mean thumbnails that never appear.
        Thumbnails::make($media);

        return $media;
    }

    /**
     * The checksum and the dimensions, read from a local copy of the bytes.
     *
     * A disk that cannot hand them over answers nulls rather than failing the
     * upload: both facts are conveniences — duplicate detection and a layout
     * that does not reflow — and the file itself is already stored.
     *
     * @return array{0: string|null, 1: int|null, 2: int|null}
     */
    private function facts(Filesystem $storage, string $path, ?string $local): array
    {
        try {
            return $this->files->withLocalCopy($storage, $path, static fn (string $source): array => [
                StoredFileFacts::checksum($source),
                ...StoredFileFacts::dimensions($source),
            ], $local);
        } catch (FilesystemException|MediaException $e) {
            report($e);

            return [null, null, null];
        }
    }

    /**
     * The row this library already has for these bytes — one the user may see.
     *
     * Library-wide on purpose (the same photo from three screens is one row),
     * but not past the policy: a row the user may not view was handed back in
     * answer to an upload of the same bytes — its key, its name and its URL. A
     * copy they cannot see is a new row of their own.
     */
    private function existingCopy(string $checksum): ?Media
    {
        return Media::query()
            ->where('checksum', $checksum)
            ->get()
            ->first(static fn (Media $media): bool => MediaAccess::allows('view', $media));
    }
}
