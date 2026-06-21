<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 缓存接口
 * 
 * 定义 GraphQL 引擎所需的缓存操作接口
 * 适配层需要实现此接口以注入具体的缓存实现
 */
interface CacheInterface
{
    /**
     * 获取缓存值
     *
     * @param string $key 缓存键
     * @return mixed 缓存值，不存在返回 null
     */
    public function get(string $key): mixed;

    /**
     * 设置缓存值
     *
     * @param string $key 缓存键
     * @param mixed $value 缓存值
     * @param int $ttl 缓存时间（秒），0 表示永不过期
     * @return bool 是否成功
     */
    public function set(string $key, mixed $value, int $ttl = 3600): bool;

    /**
     * 删除缓存值
     *
     * @param string $key 缓存键
     * @return bool 是否成功
     */
    public function delete(string $key): bool;

    /**
     * 清除缓存标签
     *
     * @param array $tags 缓存标签列表
     * @return bool 是否成功
     */
    public function clearTags(array $tags): bool;

    /**
     * 清除缓存前缀
     *
     * @param string $prefix 缓存前缀
     * @return bool 是否成功
     */
    public function clearPrefix(string $prefix): bool;

    /**
     * 检查缓存是否存在
     *
     * @param string $key 缓存键
     * @return bool 是否存在
     */
    public function has(string $key): bool;
}