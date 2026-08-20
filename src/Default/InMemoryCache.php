<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\CacheInterface;

/**
 * 内存缓存默认实现
 *
 * 提供简单的进程内内存缓存实现，用于无依赖场景（测试、CLI、原型开发）。
 * 数据存储在进程内存中，不跨进程共享，进程退出即丢失。
 *
 * 架构中的位置：
 * - 位于 Default 目录，是 CacheInterface 的默认实现
 * - 适用于无缓存后端的环境；生产环境应替换为 Redis 等分布式缓存
 * - 实现了 TTL 过期、标签清除、前缀清除等完整功能
 *
 * 使用示例：
 * ```php
 * $cache = new InMemoryCache();
 * $cache->set('user:1', $user, 3600); // 缓存 1 小时
 * $cached = $cache->get('user:1');     // 读取
 * $cache->delete('user:1');            // 删除
 * $cache->clearPrefix('user:');        // 清除所有 user: 前缀缓存
 * ```
 *
 * @see CacheInterface 实现的接口
 */
class InMemoryCache implements CacheInterface
{
    /** @var array<string, array{value: mixed, expires_at: int|null}> 缓存数据，键为缓存键，值为含 value 与 expires_at 的数组 */
    private array $cache = [];

    /** @var array<string, array<int, string>> 缓存标签映射，键为缓存键，值为标签列表 */
    private array $tags = [];

    /**
     * 获取缓存值
     *
     * 读取时检查过期时间，过期的键会被自动清除并返回 null。
     *
     * @param string $key 缓存键
     * @return mixed 缓存值；键不存在或已过期返回 null
     */
    public function get(string $key): mixed
    {
        // 键不存在，直接返回 null
        if (!isset($this->cache[$key])) {
            return null;
        }

        $entry = $this->cache[$key];

        // 检查是否过期：expires_at 为 null 表示永不过期
        if ($entry['expires_at'] !== null && $entry['expires_at'] < time()) {
            // 过期则清除缓存与标签映射
            unset($this->cache[$key]);
            unset($this->tags[$key]);
            return null;
        }

        return $entry['value'];
    }

    /**
     * 设置缓存值
     *
     * @param string $key 缓存键
     * @param mixed $value 缓存值
     * @param int $ttl 生存时间（秒）；0 表示永不过期；默认 3600 秒
     * @return bool 始终返回 true
     */
    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        $this->cache[$key] = [
            'value' => $value,
            // ttl > 0 时计算过期时间戳，否则 null 表示永不过期
            'expires_at' => $ttl > 0 ? time() + $ttl : null,
        ];

        return true;
    }

    /**
     * 删除指定缓存值
     *
     * @param string $key 缓存键
     * @return bool 始终返回 true
     */
    public function delete(string $key): bool
    {
        // 同时清除缓存数据与标签映射
        unset($this->cache[$key]);
        unset($this->tags[$key]);

        return true;
    }

    /**
     * 清除指定标签关联的所有缓存
     *
     * 遍历所有缓存键的标签，命中任一指定标签的键都会被清除。
     *
     * @param array $tags 缓存标签列表
     * @return bool 始终返回 true
     */
    public function clearTags(array $tags): bool
    {
        foreach ($this->tags as $key => $keyTags) {
            // array_intersect 非空表示该键命中至少一个指定标签
            if (array_intersect($keyTags, $tags)) {
                unset($this->cache[$key]);
                unset($this->tags[$key]);
            }
        }

        return true;
    }

    /**
     * 清除指定前缀的所有缓存
     *
     * @param string $prefix 缓存键前缀
     * @return bool 始终返回 true
     */
    public function clearPrefix(string $prefix): bool
    {
        foreach (array_keys($this->cache) as $key) {
            // str_starts_with 判断键是否以指定前缀开头
            if (str_starts_with($key, $prefix)) {
                unset($this->cache[$key]);
                unset($this->tags[$key]);
            }
        }

        return true;
    }

    /**
     * 检查缓存键是否存在且未过期
     *
     * 直接检查键存在性和过期时间，不依赖 get() 返回值，
     * 避免缓存值为 null 时被误判为不存在。
     *
     * @param string $key 缓存键
     * @return bool 存在且未过期返回 true，否则返回 false
     */
    public function has(string $key): bool
    {
        if (!isset($this->cache[$key])) {
            return false;
        }

        $entry = $this->cache[$key];

        // 检查是否过期：expires_at 为 null 表示永不过期
        if ($entry['expires_at'] !== null && $entry['expires_at'] < time()) {
            // 过期则清除缓存与标签映射
            unset($this->cache[$key]);
            unset($this->tags[$key]);
            return false;
        }

        return true;
    }

    /**
     * 设置缓存标签（内部辅助方法）
     *
     * 为指定缓存键关联标签，用于后续 clearTags() 批量清除。
     *
     * @param string $key 缓存键
     * @param array $tags 标签列表
     */
    public function setTags(string $key, array $tags): void
    {
        $this->tags[$key] = $tags;
    }
}
