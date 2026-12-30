<?php

declare(strict_types=1);

namespace ScraperCheck\Laravel;

use Illuminate\Contracts\Cache\Repository;
use ScraperCheck\Store;

/**
 * Counting in one of Laravel's cache stores.
 */
final class CacheStore implements Store
{
    public function __construct(private readonly Repository $cache)
    {
    }

    public function add(string $key, string $value, int $seconds): bool
    {
        return $this->cache->add($key, $value, $seconds);
    }

    public function incr(string $key, int $seconds): int
    {
        $this->cache->add($key, 0, $seconds);

        return (int) $this->cache->increment($key);
    }

    public function get(string $key): ?string
    {
        $found = $this->cache->get($key);

        return is_scalar($found) ? (string) $found : null;
    }

    public function set(string $key, string $value, int $seconds): void
    {
        $this->cache->put($key, $value, $seconds);
    }

    public function delete(string $key): void
    {
        $this->cache->forget($key);
    }
}
