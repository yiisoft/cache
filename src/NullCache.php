<?php

declare(strict_types=1);

namespace Yiisoft\Cache;

use DateInterval;
use Traversable;
use Yiisoft\Cache\Exception\InvalidArgumentException;
use Psr\SimpleCache\CacheInterface;

use function array_fill_keys;
use function array_keys;
use function array_map;
use function is_string;
use function iterator_to_array;
use function strpbrk;
use function strval;

/**
 * NullCache does not cache anything reporting success for all methods calls.
 *
 * By replacing it with some other cache component, one can quickly switch from non-caching mode to caching mode.
 *
 * See {@see CacheInterface} for common cache operations that NullCache supports.
 */
final class NullCache implements CacheInterface
{
    public function get(string $key, mixed $default = null): mixed
    {
        $this->validateKey($key);
        return $default;
    }

    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $this->validateKey($key);
        return true;
    }

    public function delete($key): bool
    {
        $this->validateKey($key);
        return true;
    }

    public function clear(): bool
    {
        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $keys = $this->iterableToArray($keys);
        $this->validateKeys($keys);
        return array_fill_keys($keys, $default);
    }

    /**
     * @param iterable<array-key, mixed> $values
     */
    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        $values = $this->iterableToArray($values);
        $this->validateKeysOfValues($values);
        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        $keys = $this->iterableToArray($keys);
        $this->validateKeys($keys);
        return true;
    }

    public function has(string $key): bool
    {
        $this->validateKey($key);
        return false;
    }

    /**
     * Converts iterable to array.
     *
     * @template T
     * @param iterable<T> $iterable
     * @return array<array-key,T>
     */
    private function iterableToArray(iterable $iterable): array
    {
        return $iterable instanceof Traversable ? iterator_to_array($iterable) : $iterable;
    }

    private function validateKey(mixed $key): void
    {
        if (!is_string($key) || $key === '' || strpbrk($key, '{}()/\@:')) {
            throw new InvalidArgumentException('Invalid key value.');
        }
    }

    /**
     * @param string[] $keys
     */
    private function validateKeys(array $keys): void
    {
        foreach ($keys as $key) {
            $this->validateKey($key);
        }
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private function validateKeysOfValues(array $values): void
    {
        $keys = array_map(strval(...), array_keys($values));
        $this->validateKeys($keys);
    }
}
