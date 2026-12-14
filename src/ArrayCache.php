<?php

declare(strict_types=1);

namespace Yiisoft\Cache;

use DateInterval;
use Traversable;
use Yiisoft\Cache\Exception\InvalidArgumentException;
use Psr\SimpleCache\CacheInterface;

use function array_keys;
use function array_map;
use function is_object;
use function is_string;
use function iterator_to_array;
use function strpbrk;
use function time;
use function strval;

/**
 * ArrayCache provides caching for the current request only by storing the values in an array.
 *
 * See {@see CacheInterface} for common cache operations that ArrayCache supports.
 */
final class ArrayCache implements CacheInterface
{
    private const EXPIRATION_INFINITY = 0;
    private const EXPIRATION_EXPIRED = -1;

    /** @psalm-var array<string, array{0: mixed, 1: int}> */
    private array $cache = [];

    public function get(string $key, mixed $default = null): mixed
    {
        if ($this->has($key)) {
            $value = $this->cache[$key][0];

            if (is_object($value)) {
                return clone $value;
            }

            return $value;
        }

        return $default;
    }

    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $this->validateKey($key);
        return $this->store($key, $value, $this->ttlToExpiration(Ttl::from($ttl)));
    }

    public function delete(string $key): bool
    {
        $this->validateKey($key);
        unset($this->cache[$key]);
        return true;
    }

    public function clear(): bool
    {
        $this->cache = [];
        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $keys = $this->iterableToArray($keys);
        /** @psalm-suppress RedundantCondition */
        $this->validateKeys($keys);
        $results = [];

        foreach ($keys as $key) {
            $value = $this->get($key, $default);
            $results[$key] = $value;
        }

        return $results;
    }

    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        $values = $this->iterableToArray($values);
        $this->validateKeysOfValues($values);
        $expiration = $this->ttlToExpiration(Ttl::from($ttl));

        foreach ($values as $key => $value) {
            $this->store((string) $key, $value, $expiration);
        }

        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        $keys = $this->iterableToArray($keys);
        /** @psalm-suppress RedundantCondition */
        $this->validateKeys($keys);

        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        $this->validateKey($key);
        return !$this->isExpired($key);
    }

    /**
     * Checks whether item is expired or not
     */
    private function isExpired(string $key): bool
    {
        return !isset($this->cache[$key]) || ($this->cache[$key][1] !== 0 && $this->cache[$key][1] <= time());
    }

    /**
     * Stores the value with the given expiration, deleting the key instead when the value is already expired.
     */
    private function store(string $key, mixed $value, int $expiration): bool
    {
        if ($expiration < 0) {
            return $this->delete($key);
        }

        if (is_object($value)) {
            $value = clone $value;
        }

        $this->cache[$key] = [$value, $expiration];
        return true;
    }

    /**
     * Converts TTL to expiration: `0` when there is no expiration, `-1` when the value is already expired,
     * otherwise a UNIX timestamp.
     */
    private function ttlToExpiration(Ttl $ttl): int
    {
        $seconds = $ttl->toSeconds();

        if ($seconds === null) {
            return self::EXPIRATION_INFINITY;
        }

        if ($seconds <= 0) {
            return self::EXPIRATION_EXPIRED;
        }

        return $seconds + time();
    }

    /**
     * Converts iterable to array.
     *
     * @psalm-template T
     * @psalm-param iterable<T> $iterable
     * @psalm-return array<array-key,T>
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
     * @psalm-assert string[] $keys
     */
    private function validateKeys(array $keys): void
    {
        foreach ($keys as $key) {
            $this->validateKey($key);
        }
    }

    private function validateKeysOfValues(array $values): void
    {
        $keys = array_map(strval(...), array_keys($values));
        $this->validateKeys($keys);
    }
}
