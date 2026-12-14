<?php

declare(strict_types=1);

namespace Yiisoft\Cache;

use DateInterval;
use Psr\SimpleCache\CacheInterface as PsrSimpleCacheInterface;
use Yiisoft\Cache\Metadata\CacheItem;

use function is_array;

/**
 * Cache provides support for the data caching, including dependencies.
 * The actual data caching is performed via {@see DependencyAwareCache::handler()}.
 *
 * @internal
 */
final class DependencyAwareCache implements PsrSimpleCacheInterface
{
    /**
     * @param CacheInterface $cache The actual cache.
     * @param PsrSimpleCacheInterface $handler The actual cache handler.
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly PsrSimpleCacheInterface $handler,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->handler->get($key, $default);
        return $this->checkAndGetValue($key, $value, $default);
    }

    /**
     * @param Ttl|int|DateInterval|null $ttl The TTL value of this item. `Ttl` is converted to seconds, other types are
     * passed to the underlying cache as is.
     *
     * Passing a `Ttl` object is deprecated. Use the number of seconds (`Ttl::toSeconds()`), a `DateInterval` or `null`
     * instead. It will be removed in the next major version.
     */
    public function set(string $key, mixed $value, Ttl|int|DateInterval|null $ttl = null): bool
    {
        return $this->handler->set($key, $value, $ttl instanceof Ttl ? $ttl->toSeconds() : $ttl);
    }

    public function delete($key): bool
    {
        return $this->handler->delete($key);
    }

    public function clear(): bool
    {
        return $this->handler->clear();
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $values = [];

        foreach ($this->handler->getMultiple($keys, $default) as $key => $value) {
            $values[$key] = $this->checkAndGetValue($key, $value, $default);
        }

        return $values;
    }

    /**
     * @param Ttl|int|DateInterval|null $ttl The TTL value of the items. `Ttl` is converted to seconds, other types are
     * passed to the underlying cache as is.
     *
     * Passing a `Ttl` object is deprecated. Use the number of seconds (`Ttl::toSeconds()`), a `DateInterval` or `null`
     * instead. It will be removed in the next major version.
     */
    public function setMultiple(iterable $values, Ttl|int|DateInterval|null $ttl = null): bool
    {
        return $this->handler->setMultiple($values, $ttl instanceof Ttl ? $ttl->toSeconds() : $ttl);
    }

    public function deleteMultiple($keys): bool
    {
        return $this->handler->deleteMultiple($keys);
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * Gets the raw cache value.
     *
     * @param string $key The unique key of this item in the cache.
     *
     * @return mixed The raw cache value or `null if the cache is outdated.
     */
    public function getRaw(string $key)
    {
        return $this->handler->get($key);
    }

    /**
     * Checks if the cache dependency has expired and returns a value.
     *
     * @param string $key The unique key of this item in the cache.
     * @param mixed $value The value of this item in the cache.
     * @param mixed $default Default value to return if the dependency has been changed.
     *
     * @return mixed The cache value or `$default` if the dependency has been changed.
     */
    private function checkAndGetValue(string $key, mixed $value, mixed $default = null): mixed
    {
        if (is_array($value) && isset($value[1]) && $value[1] instanceof CacheItem) {
            [$value, $item] = $value;
            $dependency = $item->dependency();

            if ($item->key() !== $key || ($dependency !== null && $dependency->isChanged($this->cache))) {
                return $default;
            }
        }

        return $value;
    }
}
