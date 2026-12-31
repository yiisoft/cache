<?php

declare(strict_types=1);

namespace Yiisoft\Cache\Tests\Dependency;

use PHPUnit\Framework\Attributes\TestWith;
use Psr\SimpleCache\CacheInterface as PsrCacheInterface;
use Yiisoft\Cache\ArrayCache;
use Yiisoft\Cache\CacheInterface;
use Yiisoft\Cache\Cache;
use Yiisoft\Cache\Dependency\TagDependency;
use Yiisoft\Cache\Exception\InvalidArgumentException;
use Yiisoft\Cache\Ttl;

use function json_encode;
use function md5;
use function time;

final class TagDependencyTest extends DependencyTestCase
{
    public function testCreateDependency(): void
    {
        $cache = $this->getCache();

        $cache->getOrSet('key', static fn() => 'value', null, new TagDependency('tag', 3600));
        $arrayHandler = $this->getInaccessibleProperty($cache->psr(), 'handler');
        $data = $this->getInaccessibleProperty($arrayHandler, 'cache');

        $this->assertTrue(isset($data[md5(json_encode([TagDependency::class, 'tag']))]));
        $this->assertSame('value', $cache->getOrSet('key', static fn() => null));
    }

    public function testCreateDependencyWithTtl(): void
    {
        $cache = $this->getCache();

        $cache->getOrSet('key', static fn() => 'value', null, new TagDependency('tag', Ttl::hours(1)));
        $arrayHandler = $this->getInaccessibleProperty($cache->psr(), 'handler');
        $data = $this->getInaccessibleProperty($arrayHandler, 'cache');

        $tagKey = md5(json_encode([TagDependency::class, 'tag']));
        $this->assertSame(time() + 3600, $data[$tagKey][1]); // [value, expiration] in ArrayCache
        $this->assertSame('value', $cache->getOrSet('key', static fn() => null));
    }

    public function testInvalidateByTag(): void
    {
        $cache = $this->getCache();

        $cache->getOrSet('item_42_price', static fn() => 13, null, new TagDependency('item_42'));
        $cache->getOrSet('item_42_total', static fn() => 26, null, new TagDependency('item_42'));

        $this->assertSame(13, $cache->getOrSet('item_42_price', static fn() => 26, null, new TagDependency('item_42')));
        $this->assertSame(26, $cache->getOrSet('item_42_total', static fn() => 13, null, new TagDependency('item_42')));

        TagDependency::invalidate($cache, 'item_42');

        $this->assertNull($cache->getOrSet('item_42_price', static fn() => null, null, new TagDependency('item_42')));
        $this->assertNull($cache->getOrSet('item_42_total', static fn() => null, null, new TagDependency('item_42')));
    }

    public function testInvalidateDuringEvaluation(): void
    {
        $storage = new ArrayCache();
        $cache = new Cache($storage);
        $cache->getOrSet('key', static fn() => 'old', null, new TagDependency('tag'));

        // Another process invalidates the tag right after it has been read for a different value.
        $handler = $this->createStub(PsrCacheInterface::class);
        $handler->method('set')->willReturnCallback($storage->set(...));
        $handler->method('setMultiple')->willReturnCallback($storage->setMultiple(...));
        $handler->method('getMultiple')->willReturnCallback(
            static function (iterable $keys, mixed $default) use ($storage, $cache): iterable {
                $values = $storage->getMultiple($keys, $default);
                TagDependency::invalidate($cache, 'tag');
                return $values;
            },
        );
        (new Cache($handler))->getOrSet('other-key', static fn() => 'value', null, new TagDependency('tag'));

        $this->assertSame('new', $cache->getOrSet('key', static fn() => 'new', null, new TagDependency('tag')));
    }

    public function testExistingTagIsNotWrittenAgain(): void
    {
        $storage = new ArrayCache();
        $cache = new Cache($storage);
        $existingKey = md5(json_encode([TagDependency::class, 'existing']));
        $newKey = md5(json_encode([TagDependency::class, 'new']));

        (new TagDependency('existing', 3600))->evaluateDependency($cache);
        $existingData = $this->getInaccessibleProperty($storage, 'cache')[$existingKey];

        $dependency = new TagDependency(['existing', 'new']);
        $dependency->evaluateDependency($cache);
        $data = $this->getInaccessibleProperty($storage, 'cache');

        $this->assertSame($existingData, $data[$existingKey]);
        $this->assertSame(0, $data[$newKey][1]); // [value, expiration] in ArrayCache, 0 means infinity
        $this->assertSame(
            [$existingKey => $existingData[0], $newKey => $data[$newKey][0]],
            $this->getInaccessibleProperty($dependency, 'data'),
        );
        $this->assertFalse($dependency->isChanged($cache));
    }

    public function testEmptyTags(): void
    {
        $cache = $this->getCache();
        $dependency = new TagDependency([]);
        $cache->getOrSet('item_42_price', static fn() => 13, null, $dependency);
        $this->assertSame(13, $cache->getOrSet('item_42_price', static fn() => 14));
        $this->assertSame([], $this->getInaccessibleProperty($dependency, 'data'));
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    public function testInvalidTtl(int $ttl): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TagDependency('test', $ttl);
    }

    public function testInvalidTtlObject(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TagDependency('test', Ttl::seconds(0));
    }

    public function testInvalidTag(): void
    {
        $dependency = new TagDependency("\xB1\x31");
        $this->expectException(InvalidArgumentException::class);
        $dependency->evaluateDependency($this->getCache());
    }

    protected function createCache(): CacheInterface
    {
        // isChanged of TagDependency needs cache access.
        // Using real cache.
        return new Cache(new ArrayCache());
    }
}
