<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use DateTimeInterface;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Routing\MediaRoutes;

/**
 * Where a stored file — the original, a named size, a width — can be read.
 *
 * Three answers, asked in order:
 *
 *  1. **A published disk answers its own URL**, and the browser fetches the
 *     file directly. "Published" is the disk's own `url` key, not what
 *     `Storage::url()` says: Laravel answers `/storage/{path}` for *any* local
 *     disk, whether or not that address resolves.
 *  2. **A temporary URL**, where `wire-module-media.urls.temporary` is on and
 *     the disk can sign one (S3, and a local disk that serves its files). It
 *     is a bearer address — whoever holds it can fetch the file until it
 *     expires — so it is only handed out where the file route would have
 *     served the file too: inside the file's own tenant ({@see MediaTenancy})
 *     and past the Media policy ({@see MediaAccess}). Everywhere else the
 *     answer falls through to the route, which asks both again on every fetch.
 *  3. **The module's route**, which streams the file behind the application's
 *     middleware, the policy and the tenant check. Null where it is switched
 *     off — the library then has no address for a private file, as before.
 *
 * Every address carries the row's version, so replacing the bytes under a
 * path is seen by every cache the moment it happens.
 */
final class MediaUrls
{
    /** The address of one stored path of this file; `$variant` names the copy for the route. */
    public function address(Media $media, string $path, ?string $variant = null): ?string
    {
        if ($this->published($media)) {
            return $this->versioned($media, Storage::disk((string) $media->disk)->url($path));
        }

        return $this->temporary($media, $path) ?? $this->route($media, MediaRoutes::SHOW, $variant);
    }

    /** One of the module's named routes for this file, or null when it is switched off. */
    public function route(Media $media, string $name, ?string $variant = null): ?string
    {
        if (! config('wire-module-media.route.enabled', true) || ! Route::has($name)) {
            return null;
        }

        $parameters = ['media' => $media->getKey(), 'v' => $this->version($media)];

        // Named, so a private disk gets scaled copies too. Without it the route
        // could only ever stream the original, and a grid of a hundred private
        // files was a hundred full-size photographs.
        if ($variant !== null && $media->thumbPathFor($variant) !== null) {
            $parameters['variant'] = $variant;
        }

        return route($name, $parameters);
    }

    /**
     * The row's version — `updated_at` as a timestamp.
     *
     * Replacing an original writes new bytes **to the same path** on purpose:
     * moving them would change the URL of a file a published page already
     * links to. The cost of keeping the path is that the same address now
     * answers with different content, which is precisely what a browser and a
     * CDN get wrong — so the address carries this, and changes when it does.
     */
    public function version(Media $media): string
    {
        return (string) ($media->updated_at?->timestamp ?? 0);
    }

    private function published(Media $media): bool
    {
        return config("filesystems.disks.{$media->disk}.url") !== null;
    }

    private function versioned(Media $media, string $url): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').'v='.$this->version($media);
    }

    /**
     * A signed, expiring address straight to the disk, or null for the route.
     *
     * The expiry is rounded to a window of `urls.expiry` minutes and lasts one
     * to two of them, so the same file answers the same address for a while:
     * an address that changed on every render is an image no browser caches.
     */
    private function temporary(Media $media, string $path): ?string
    {
        if (! filter_var(config('wire-module-media.urls.temporary', false), FILTER_VALIDATE_BOOL)) {
            return null;
        }

        $disk = Storage::disk((string) $media->disk);

        if (! $disk instanceof FilesystemAdapter || ! $disk->providesTemporaryUrls()) {
            return null;
        }

        if (! app(MediaTenancy::class)->owns($media) || MediaAccess::denies('view', $media)) {
            return null;
        }

        $window = max(1, (int) config('wire-module-media.urls.expiry', 60)) * 60;

        return $disk->temporaryUrl($path, $this->expiry($window), $this->options($media, $window));
    }

    private function expiry(int $window): DateTimeInterface
    {
        $now = Carbon::now()->getTimestamp();

        return Carbon::createFromTimestamp(intdiv($now, $window) * $window + 2 * $window);
    }

    /**
     * What the disk is asked to answer the fetch with.
     *
     * On S3 the signed address can carry the response's own `Cache-Control`,
     * so the browser keeps the picture for as long as the address is good and
     * no shared cache keeps it at all — the file is private. Other drivers sign
     * without options.
     *
     * @return array<string, string>
     */
    private function options(Media $media, int $window): array
    {
        return config("filesystems.disks.{$media->disk}.driver") === 's3'
            ? ['ResponseCacheControl' => 'private, max-age='.$window]
            : [];
    }
}
