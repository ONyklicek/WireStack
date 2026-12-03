<?php

declare(strict_types=1);

namespace NyonCode\WireModuleSettings\Support;

/**
 * The settings groups already read this request.
 *
 * {@see Settings} caches a group as one entry, which saves the database — and
 * still went to the cache store once a read: a page reading six values of one
 * group made six round trips to Redis. Bound as a scoped instance, so a group
 * read once is kept for one request (or one job) and no longer, and dropped
 * whenever {@see Settings::forget()} drops the cached one.
 */
final class RequestSettings
{
    /** @var array<string, array<string, mixed>> */
    private array $groups = [];

    /** @return array<string, mixed>|null */
    public function get(string $group): ?array
    {
        return $this->groups[$group] ?? null;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function put(string $group, array $values): array
    {
        return $this->groups[$group] = $values;
    }

    public function forget(string $group): void
    {
        unset($this->groups[$group]);
    }
}
