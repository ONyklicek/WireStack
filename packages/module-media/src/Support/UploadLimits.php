<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use NyonCode\WireForms\Validation\Rules\AcceptedFileTypes;
use NyonCode\WireModuleMedia\Actions\StoreUpload;

/**
 * What the library takes: `wire-module-media.accepts`, `refuses` and `max_size`, as rules.
 *
 * One owner, because a file reaches the library four ways — the drop zone, the
 * picker, the image editor and the resource's create page — and the two keys
 * used to reach exactly one of them. The create page's `FileUpload` was told the
 * limits; the manager stored whatever arrived, so a library configured for
 * two-megabyte images still took a ten-megabyte PDF from its own drop zone.
 * {@see StoreUpload} asks here before it writes a byte, which covers every path
 * that goes through it.
 *
 * What an entry of `accepts` means is {@see AcceptedFileTypes}'s to say — the
 * same rule a form's `FileUpload` checks its accepted types with.
 */
final class UploadLimits
{
    /** Kilobytes, the unit Laravel's `max` rule uses for a file. */
    public static function maxSize(): int
    {
        return max(1, (int) config('wire-module-media.max_size', 10240));
    }

    /**
     * @return list<string>
     */
    public static function accepts(): array
    {
        return array_values(array_filter(
            array_map(static fn (mixed $entry): string => trim((string) $entry), (array) config('wire-module-media.accepts', [])),
            static fn (string $entry): bool => $entry !== '',
        ));
    }

    /**
     * What is refused whatever `accepts` says — the types a browser runs.
     *
     * @return list<string> Lower case, extensions without their dot.
     */
    public static function refuses(): array
    {
        return array_values(array_filter(
            array_map(static fn (mixed $entry): string => ltrim(strtolower(trim((string) $entry)), '.'), (array) config('wire-module-media.refuses', [])),
            static fn (string $entry): bool => $entry !== '',
        ));
    }

    /**
     * Whether any of these extensions or MIME types is one the library refuses.
     *
     * Several of each, because a file has more than one answer to "what is
     * this": the name it arrived with, the type the browser claimed, and the
     * type its bytes are — and a page named `photo.png` is stored as `.html`.
     *
     * @param  array<int, string|null>  $types
     */
    public static function isRefused(array $types): bool
    {
        $refused = self::refuses();

        foreach ($types as $type) {
            $type = strtolower(trim(explode(';', (string) $type)[0]));

            if ($type !== '' && in_array($type, $refused, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refuse a file already stored — the create page's, which its field wrote
     * before the library saw it.
     *
     * It does not delete the file. The path may have come from the client, and
     * only the caller knows whether it wrote it — {@see StoreUpload::record()}
     * removes it when it did.
     *
     * @throws ValidationException
     */
    public static function checkStored(Filesystem $storage, string $path, string $attribute = 'file'): void
    {
        $exists = $path !== '' && $storage->exists($path);
        $type = $exists ? $storage->mimeType($path) : null;

        if (self::isRefused([pathinfo($path, PATHINFO_EXTENSION), is_string($type) ? $type : null])) {

            throw ValidationException::withMessages([$attribute => __('wire-module-media::messages.refused_type')]);
        }
    }

    /**
     * The `accept` attribute for a file input, or null when anything goes.
     *
     * The browser's picker is a convenience and nothing more — a person can
     * still drop any file, so the rules below are what decides.
     */
    public static function acceptAttribute(): ?string
    {
        $accept = array_map(
            static fn (string $entry): string => str_contains($entry, '/') || str_starts_with($entry, '.') ? $entry : '.'.$entry,
            self::accepts(),
        );

        return $accept === [] ? null : implode(',', $accept);
    }

    /**
     * @return list<mixed>
     */
    public static function rules(): array
    {
        $rules = ['file', 'max:'.self::maxSize()];
        $accepted = new AcceptedFileTypes(self::accepts());

        if (! $accepted->isEmpty()) {
            $rules[] = $accepted;
        }

        $rules[] = static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value instanceof UploadedFile && self::isRefused([
                $value->getClientOriginalExtension(), $value->guessExtension(), $value->getMimeType(), $value->getClientMimeType(),
            ])) {
                $fail(__('wire-module-media::messages.refused_type'));
            }
        };

        return $rules;
    }

    /**
     * Refuse a file the library does not take.
     *
     * @throws ValidationException naming what was wrong with it
     */
    public static function check(UploadedFile $upload): void
    {
        Validator::make(['file' => $upload], ['file' => self::rules()], [], ['file' => $upload->getClientOriginalName()])->validate();
    }
}
