<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\CacheInterface;

/**
 * 内存缓存实现
 * 
 * 提供简单的内存缓存实现，用于无依赖场景
 */
class InMemoryCache implements CacheInterface
{
    private array $cache = [];
    private array $tags = [];

    /**
     * 获取缓存值
     */
    public function get(string $key): mixed
    {
        if (!isset($this->cache[$key])) {
            return null;
        }

        $entry = $this->cache[$key];

        // 检查是否过期
        if ($entry['expires_at'] !== null && $entry['expires_at'] < time()) {
            unset($this->cache[$key]);
            unset($this->tags[$key]);
            return null;
        }

        return $entry['value'];
    }

    /**
     * 设置缓存值
     */
    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        $this->cache[$key] = [
            'value' => $value,
            'expires_at' => $ttl > 0 ? time() + $ttl : null,
        ];

        return true;
    }

    /**
     * 删除缓存值
     */
    public function delete(string $key): bool
    {
        unset($this->cache[$key]);
        unset($this->tags[$key]);

        return true;
    }

    /**
     * 清除缓存标签
     */
    public function clearTags(array $tags): bool
    {
        foreach ($this->tags as $key => $keyTags) {
            if (array_intersect($keyTags, $tags)) {
                unset($this->cache[$key]);
                unset($this->tags[$key]);
            }
        }

        return true;
    }

    /**
     * 清除缓存前缀
     */
    public function clearPrefix(string $prefix): bool
    {
        foreach (array_keys($this->cache) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->cache[$key]);
                unset($this->tags[$key]);
            }
        }

        return true;
    }

    /**
     * 检查缓存是否存在
     */
    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * 设置缓存标签（内部方法）
     */
    public function setTags(string $key, array $tags): void
    {
        $this->tags[$key] = $tags;
    }
}