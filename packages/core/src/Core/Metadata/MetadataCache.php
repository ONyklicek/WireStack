<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Metadata;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Model;

/**
 * Cache layer for metadata registry.
 *
 * Uses Laravel cache with keys: wire_meta:{model}:{hash}
 */
final class MetadataCache
{
    private const PREFIX = 'wire_meta';

    public function __construct(
        private readonly CacheRepository $cache,
    ) {}

    /**
     * @param  class-string<Model>  $modelClass
     */
    public function getModelMetadata(string $modelClass): ?ModelMetadata
    {
        $key = $this->buildKey($modelClass, 'model');

        /** @var ModelMetadata|null */
        return $this->cache->get($key);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    public function putModelMetadata(string $modelClass, ModelMetadata $metadata): void
    {
        $key = $this->buildKey($modelClass, 'model');
        $this->cache->forever($key, $metadata);
        $this->remember($modelClass);
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, RelationMetadata>  $relations
     */
    public function putRelations(string $modelClass, array $relations): void
    {
        $key = $this->buildKey($modelClass, 'relations');
        $this->cache->forever($key, $relations);
        $this->remember($modelClass);
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return array<string, RelationMetadata>|null
     */
    public function getRelations(string $modelClass): ?array
    {
        $key = $this->buildKey($modelClass, 'relations');

        /** @var array<string, RelationMetadata>|null */
        return $this->cache->get($key);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    public function forget(string $modelClass): void
    {
        $this->cache->forget($this->buildKey($modelClass, 'model'));
        $this->cache->forget($this->buildKey($modelClass, 'relations'));
    }

    /**
     * Forget every model this cache stored.
     *
     * Not every store supports tags, so the stored classes are tracked in an
     * index entry of their own and forgotten one by one.
     */
    public function flush(): void
    {
        foreach ($this->stored() as $modelClass) {
            $this->forget($modelClass);
        }

        $this->cache->forget(self::PREFIX.':index');
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function remember(string $modelClass): void
    {
        $stored = $this->stored();

        if (! in_array($modelClass, $stored, true)) {
            $this->cache->forever(self::PREFIX.':index', [...$stored, $modelClass]);
        }
    }

    /**
     * @return list<class-string<Model>>
     */
    private function stored(): array
    {
        /** @var list<class-string<Model>> */
        return $this->cache->get(self::PREFIX.':index', []);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function buildKey(string $modelClass, string $segment): string
    {
        $hash = md5($modelClass);

        return self::PREFIX.':'.$hash.':'.$segment;
    }
}
