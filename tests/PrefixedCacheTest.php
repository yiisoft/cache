<?php

declare(strict_types=1);

namespace Yiisoft\Cache\Tests;

use Yiisoft\Cache\ArrayCache;
use Yiisoft\Cache\Cache;
use Yiisoft\Cache\PrefixedCache;
use Yiisoft\Cache\Ttl;

use function array_keys;
use function time;

final class PrefixedCacheTest extends TestCase
{
    private PrefixedCache $cache;
    private string $prefix = 'myapp_';

    protected function setUp(): void
    {
        $this->cache = new PrefixedCache(new ArrayCache(), $this->prefix);
    }

    public function testSetAndGetAndDelete(): void
    {
        $this->cache->set('key', 'value', 3600);
        $this->assertSame($this->prefix . 'key', $this->getCacheKeys()[0]);
        $this->assertSame('value', $this->cache->get('key'));

        $this->cache->delete('key');
        $this->assertSame([], $this->getCacheKeys());
    }

    public function testClearAndHas(): void
    {
        $this->cache->set('key', 'value', 3600);
        $this->assertTrue($this->cache->has('key'));
        $this->assertTrue($this->cache->clear());
        $this->assertFalse($this->cache->has('key'));
    }

    public function testSetMultipleAndGetMultipleAndDeleteMultiple(): void
    {
        $this->cache->setMultiple(['key-1' => 'value-1', 'key-2' => 'value-2'], 3600);

        $this->assertSame(
            [$this->prefix . 'key-1' => 'value-1', $this->prefix . 'key-2' => 'value-2'],
            $this->cache->getMultiple(['key-1', 'key-2']),
        );

        $this->cache->deleteMultiple(['key-1', 'key-2']);
        $this->assertSame(
            [$this->prefix . 'key-1' => null, $this->prefix . 'key-2' => null],
            $this->cache->getMultiple(['key-1', 'key-2']),
        );
    }

    public function testCreateCacheAndGetOrSet(): void
    {
        $this->assertSame('value', (new Cache($this->cache))->getOrSet('key', static fn() => 'value'));

        $this->assertSame($this->prefix . 'key', $this->getCacheKeys()[0]);
    }

    public function testSetWithTtl(): void
    {
        $this->cache->set('key', 'value', Ttl::seconds(60));

        $this->assertSame('value', $this->cache->get('key'));
        $this->assertSame(time() + 60, $this->getCacheExpirations()['myapp_key']);
    }

    public function testSetWithForeverTtl(): void
    {
        $this->cache->set('key', 'value', Ttl::forever());

        $this->assertSame('value', $this->cache->get('key'));
        $this->assertSame(0, $this->getCacheExpirations()['myapp_key']);
    }

    public function testSetMultipleWithTtl(): void
    {
        $this->cache->setMultiple(['key-1' => 'value-1', 'key-2' => 'value-2'], Ttl::seconds(60));

        $this->assertSame(
            [$this->prefix . 'key-1' => 'value-1', $this->prefix . 'key-2' => 'value-2'],
            $this->cache->getMultiple(['key-1', 'key-2']),
        );
        $this->assertSame(
            [$this->prefix . 'key-1' => time() + 60, $this->prefix . 'key-2' => time() + 60],
            $this->getCacheExpirations(),
        );
    }

    /**
     * @return string[]
     */
    private function getCacheKeys(): array
    {
        return array_keys($this->getCacheValues());
    }

    /**
     * @return array<string, int> Cache key => expiration timestamp.
     */
    private function getCacheExpirations(): array
    {
        $expirations = [];

        foreach ($this->getCacheValues() as $key => $value) {
            $expirations[$key] = $value[1];
        }

        return $expirations;
    }

    /**
     * @return array<string, array{0: mixed, 1: int}>
     */
    private function getCacheValues(): array
    {
        $cache = $this->getInaccessibleProperty($this->cache, 'cache');

        /** @var array<string, array{0: mixed, 1: int}> */
        return $this->getInaccessibleProperty($cache, 'cache');
    }
}
