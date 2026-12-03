<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Registration;

use Closure;
use Illuminate\Filesystem\Filesystem;

/**
 * Keeps what {@see ClassDiscovery} found from one boot to the next — in
 * production only.
 *
 * Discovery walks a folder and autoloads every file in it, on every boot it is
 * configured for. That is the right cost while developing, where a class added
 * a second ago must be found on the next request, and the wrong one in
 * production, where the folder does not change between deploys.
 *
 * "Production" is read the way Laravel reads it: the configuration is cached.
 * The result is stored beside that cache and stamped with its modification
 * time, so caching the configuration again — every deploy's `php artisan
 * optimize`, or `optimize:clear` followed by it — is what rescans. There is no
 * separate command to remember and no state that outlives the cache it hangs
 * off: with the configuration not cached, nothing is read or written.
 */
final class DiscoveryCache
{
    /** @var array<string, array{stamp: int, found: array<int, string>}>|null */
    private ?array $entries = null;

    /**
     * @param  string  $path  Where the result is stored, e.g. `bootstrap/cache/wire-discovery.php`.
     * @param  string  $configCachePath  The cached configuration whose time stamps the result.
     */
    public function __construct(
        private readonly Filesystem $files,
        private readonly string $path,
        private readonly string $configCachePath,
    ) {}

    /**
     * The result stored under `$key` for the current configuration cache, or
     * `$scan`'s answer — stored when the configuration is cached.
     *
     * @template T of string
     *
     * @param  Closure(): array<int, T>  $scan
     * @return array<int, T>
     */
    public function remember(string $key, Closure $scan): array
    {
        if (! $this->files->exists($this->configCachePath)) {
            return $scan();
        }

        $stamp = (int) $this->files->lastModified($this->configCachePath);
        $entries = $this->entries();

        if (isset($entries[$key]) && $entries[$key]['stamp'] === $stamp) {
            /** @var array<int, T> */
            return $entries[$key]['found'];
        }

        $found = $scan();
        $this->entries[$key] = ['stamp' => $stamp, 'found' => $found];
        $this->files->replace($this->path, '<?php return '.var_export($this->entries, true).';'.PHP_EOL);
        // A production opcache does not revalidate; without this the next boot
        // would keep reading the copy compiled before the rewrite.
        function_exists('opcache_invalidate') && opcache_invalidate($this->path, true);

        return $found;
    }

    /**
     * @return array<string, array{stamp: int, found: array<int, string>}>
     */
    private function entries(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }

        $stored = $this->files->exists($this->path) ? $this->files->getRequire($this->path) : [];

        /** @var array<string, array{stamp: int, found: array<int, string>}> */
        return $this->entries = is_array($stored) ? $stored : [];
    }
}
