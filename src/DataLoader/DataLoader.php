<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\DataLoader;

use GraphQL\Deferred;

/**
 * DataLoader 基类（防 N+1 批量加载）
 *
 * 收集同批次内的 key，统一批量加载；结果按 key 缓存，避免重复查询。
 *
 * 架构中的位置：
 * - 位于 DataLoader 目录，是批量加载器的抽象基类
 * - 解决 GraphQL N+1 查询问题：多个字段引用同一数据源时合并为一次查询
 * - 框架无关，可在任意使用本引擎的项目中复用
 *
 * 工作原理：
 * 1. 调用 load($key) 注册加载请求，返回 Deferred
 * 2. 同批次内多个 load() 调用收集所有 key
 * 3. 批处理结算时（Deferred 触发）执行一次 batchLoad()
 * 4. 结果按 key 缓存，后续 load() 同 key 直接返回缓存
 *
 * 使用示例：
 * ```php
 * class UserLoader extends DataLoader {
 *     protected function batchLoad(array $keys): array {
 *         $users = User::whereIn('id', $keys)->get()->keyBy('id');
 *         return $keys; // 返回 key => value 映射
 *     }
 * }
 *
 * // 在 Resolver 中使用
 * $userLoader = $registry->get(UserLoader::class);
 * return $userLoader->load($userId); // 返回 Deferred
 * ```
 *
 * 子类需实现 batchLoad() 返回 key => value 映射。
 *
 * @see DataLoaderRegistry DataLoader 注册中心
 * @see \GraphQL\Deferred webonyx/graphql-php 延迟值
 */
abstract class DataLoader
{
    /** @var array<int, mixed> 待加载的 key 列表（按调用顺序） */
    protected array $pending = [];

    /** @var array<mixed, mixed>|null 已缓存结果（key => value）；null 表示尚未批量加载 */
    protected ?array $cache = null;

    /**
     * 注册一个 key 的加载请求，返回 Deferred
     *
     * 不立即加载，而是收集 key 到 pending 列表。
     * 返回的 Deferred 在批处理结算时触发 dispatch() 并返回缓存结果。
     *
     * @param mixed $key 加载键（通常是 ID）
     * @return Deferred 延迟值，结算时返回对应 key 的加载结果
     */
    public function load($key): Deferred
    {
        // 收集 key 到待加载列表
        $this->pending[] = $key;

        // 返回 Deferred，结算时触发批量加载并返回该 key 的结果
        return new Deferred(function () use ($key) {
            $this->dispatch();
            return $this->cache[$key] ?? null;
        });
    }

    /**
     * 批次触发：仅执行一次批量 fetch
     *
     * 幂等操作：首次调用执行 batchLoad()，后续调用直接返回。
     * 去重 pending 列表后传给 batchLoad()。
     */
    protected function dispatch(): void
    {
        // 已加载过则跳过（幂等）
        if ($this->cache !== null) {
            return;
        }
        // 去重 key 列表，避免重复加载
        $keys = array_values(array_unique($this->pending, SORT_REGULAR));
        $this->pending = [];
        // 调用子类实现的批量加载方法
        $this->cache = $this->batchLoad($keys);
    }

    /**
     * 子类实现批量加载，返回 key => value 映射
     *
     * 子类应在此方法中执行单次批量查询（如 `WHERE id IN (...)`），
     * 并返回 key => value 的映射数组。
     *
     * @param array<int, mixed> $keys 去重后的 key 列表
     * @return array<mixed, mixed> key => value 映射
     */
    abstract protected function batchLoad(array $keys): array;

    /**
     * 清空批次与缓存（请求结束时调用）
     *
     * 防止常驻内存环境（如 Hyperf、Swoole）跨请求数据泄漏。
     * 请求结束后应调用此方法重置状态。
     */
    public function clear(): void
    {
        $this->cache = null;
        $this->pending = [];
    }
}
