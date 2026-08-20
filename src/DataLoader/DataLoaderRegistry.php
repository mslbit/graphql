<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\DataLoader;

/**
 * DataLoader 注册中心（按请求生命周期）
 *
 * 持有各 DataLoader 实例，避免跨请求串数据。
 *
 * 架构中的位置：
 * - 位于 DataLoader 目录，管理 DataLoader 实例的生命周期
 * - 业务方通过工厂注入实例来源（如 Hyperf DI 容器）
 * - 框架无关，本类不直接依赖任何框架
 *
 * 生命周期管理：
 * - 每个请求应创建独立的 Registry 实例（或请求结束时调用 reset()）
 * - get() 懒创建并缓存 DataLoader 实例
 * - reset() 清空所有 loader 缓存，防止常驻内存环境数据泄漏
 *
 * 使用示例：
 * ```php
 * // 工厂函数（基于 Hyperf DI）
 * $factory = function (string $class): DataLoader {
 *     return $container->get($class);
 * };
 *
 * $registry = new DataLoaderRegistry($factory);
 *
 * // 在 Resolver 中获取 loader
 * $userLoader = $registry->get(UserLoader::class);
 * return $userLoader->load($userId);
 *
 * // 请求结束
 * $registry->reset();
 * ```
 *
 * @see DataLoader DataLoader 基类
 */
class DataLoaderRegistry
{
    /** @var array<string, DataLoader> 已创建的 DataLoader 实例映射，键为类名 */
    private array $loaders = [];

    /**
     * 构造注册中心
     *
     * @param callable(string $class): DataLoader $factory 实例工厂，按类名创建 DataLoader 实例
     */
    public function __construct(private $factory)
    {
    }

    /**
     * 获取（或懒创建）指定类型的 DataLoader 单例
     *
     * 首次获取时通过工厂创建实例并缓存，后续获取直接返回缓存实例。
     *
     * @template T of DataLoader
     * @param class-string<T> $class DataLoader 类名
     * @return T DataLoader 实例
     */
    public function get(string $class): DataLoader
    {
        // 懒创建：首次获取时通过工厂实例化
        if (!isset($this->loaders[$class])) {
            /** @var DataLoader $instance */
            $instance = ($this->factory)($class);
            $this->loaders[$class] = $instance;
        }
        return $this->loaders[$class];
    }

    /**
     * 请求结束时清空，防止跨请求状态污染
     *
     * 遍历所有 loader 调用 clear() 清空缓存，然后重置 loaders 数组。
     * 在常驻内存环境（Hyperf、Swoole）中必须在请求结束钩子中调用。
     */
    public function reset(): void
    {
        // 先清空每个 loader 的内部缓存
        foreach ($this->loaders as $loader) {
            $loader->clear();
        }
        // 再清空 loader 实例映射
        $this->loaders = [];
    }
}
