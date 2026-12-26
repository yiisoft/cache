<?php

declare(strict_types=1);

namespace Yiisoft\Cache\Tests;

use Yiisoft\Cache\ArrayCache;
use Yiisoft\Cache\Cache;
use Yiisoft\Cache\Dependency\TagDependency;
use Yiisoft\Cache\PrefixedCache;

use function array_keys;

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
            ['key-1' => 'value-1', 'key-2' => 'value-2'],
            $this->cache->getMultiple(['key-1', 'key-2']),
        );

        $this->cache->deleteMultiple(['key-1', 'key-2']);
        $this->assertSame(
            ['key-1' => null, 'key-2' => null],
            $this->cache->getMultiple(['key-1', 'key-2']),
        );
    }

    public function testGetMultipleWithNumericPrefixAndKeys(): void
    {
        $cache = new PrefixedCache(new ArrayCache(), '1');
        $cache->setMultiple(['2' => 'value-2', '3' => 'value-3']);

        $this->assertSame([2 => 'value-2', 3 => 'value-3'], $cache->getMultiple(['2', '3']));
    }

    public function testCreateCacheAndGetOrSet(): void
    {
        $this->assertSame('value', (new Cache($this->cache))->getOrSet('key', static fn() => 'value'));

        $this->assertSame($this->prefix . 'key', $this->getCacheKeys()[0]);
    }

    public function testGetMultipleFromCacheCreatedWithPrefixedCache(): void
    {
        $cache = new Cache($this->cache);
        $cache->getOrSet('key-1', static fn() => 'value-1');
        $cache->getOrSet('key-2', static fn() => 'value-2');

        $this->assertSame(
            ['key-1' => 'value-1', 'key-2' => 'value-2', 'key-3' => 'default'],
            $cache->psr()->getMultiple(['key-1', 'key-2', 'key-3'], 'default'),
        );
    }

    public function testGetOrSetWithTagDependency(): void
    {
        $cache = new Cache($this->cache);
        $calls = 0;
        $callable = static function () use (&$calls): int {
            return ++$calls;
        };

        $this->assertSame(1, $cache->getOrSet('key', $callable, null, new TagDependency('tag')));
        $this->assertSame(1, $cache->getOrSet('key', $callable, null, new TagDependency('tag')));

        TagDependency::invalidate($cache, 'tag');

        $this->assertSame(2, $cache->getOrSet('key', $callable, null, new TagDependency('tag')));
    }

    private function getCacheKeys(): array
    {
        $cache = $this->getInaccessibleProperty($this->cache, 'cache');
        $values = $this->getInaccessibleProperty($cache, 'cache');
        return array_keys($values);
    }
}
