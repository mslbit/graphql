<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 缓存契约
 *
 * 定义 GraphQL 引擎所需的缓存操作接口。
 * 核心包仅依赖此接口，不绑定具体缓存后端（Redis、Memcached、内存等）。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是引擎与缓存后端之间的解耦点
 * - 引擎使用缓存加速 Schema 解析、Type 注册、查询结果等
 * - 适配层需实现此接口以桥接具体缓存后端
 *
 * 使用示例：
 * ```php
 * // 适配层实现（基于 Hyperf Redis）
 * class RedisCache implements CacheInterface {
 *     public function get(string $key): mixed {
 *         $value = Redis::get($key);
 *         return $value === null ? null : unserialize($value);
 *     }
 *     // ... 其他方法
 * }
 *
 * // 引擎内消费
 * $cached = $cache->get('schema:' . $version);
 * if ($cached !== null) {
 *     return $cached;
 * }
 * ```
 *
 * @see \Maiscraft\GraphQL\Default\InMemoryCache 默认内存实现
 */
interface CacheInterface
{
    /**
     * 获取缓存值
     *
     * @param string $key 缓存键（建议使用命名空间前缀避免冲突，如 `graphql:schema:v1`）
     * @return mixed 缓存值；键不存在或已过期时返回 null
     */
    public function get(string $key): mixed;

    /**
     * 设置缓存值
     *
     * @param string $key 缓存键
     * @param mixed $value 缓存值（需可序列化）
     * @param int $ttl 缓存生存时间（秒）；0 表示永不过期；默认 3600 秒
     * @return bool 是否设置成功
     */
    public function set(string $key, mixed $value, int $ttl = 3600): bool;

    /**
     * 删除指定缓存值
     *
     * @param string $key 缓存键
     * @return bool 是否删除成功（键不存在也返回 true）
     */
    public function delete(string $key): bool;

    /**
     * 清除指定标签关联的所有缓存
     *
     * 标签用于批量失效场景，如「所有用户相关缓存」「所有 Schema 缓存」。
     *
     * @param array $tags 缓存标签列表
     * @return bool 是否清除成功
     */
    public function clearTags(array $tags): bool;

    /**
     * 清除指定前缀的所有缓存
     *
     * 适用于按命名空间批量失效，如清除 `graphql:type:*` 下所有缓存。
     *
     * @param string $prefix 缓存键前缀
     * @return bool 是否清除成功
     */
    public function clearPrefix(string $prefix): bool;

    /**
     * 检查缓存键是否存在
     *
     * 注意：此方法应同时考虑过期时间，过期的键视为不存在。
     *
     * @param string $key 缓存键
     * @return bool 存在且未过期返回 true，否则返回 false
     */
    public function has(string $key): bool;
}
