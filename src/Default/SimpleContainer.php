<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Container\ContainerExceptionInterface;

/**
 * 简单容器默认实现
 *
 * 提供基础的 DI 容器功能，用于无框架依赖的独立场景（测试、CLI、原型开发）。
 * 支持服务实例直接注册和工厂函数延迟注册两种模式。
 * 工厂函数首次 get() 时执行并缓存结果（懒加载）。
 *
 * 架构中的位置：
 * - 位于 Default 目录，是 ContainerInterface 的默认实现
 * - 适用于无框架环境；生产环境应替换为 Hyperf/Laravel 等框架容器
 * - 异常遵循 PSR-11 规范
 *
 * 使用示例：
 * ```php
 * $container = new SimpleContainer();
 *
 * // 直接注册实例
 * $container->set('cache', new InMemoryCache());
 *
 * // 注册工厂函数（懒加载）
 * $container->set('db', function ($c) {
 *     return new Database($c->get('config'));
 * });
 *
 * // 获取服务（首次获取时执行工厂函数）
 * $db = $container->get('db');
 * ```
 *
 * 异常规范：
 * - 服务不存在时抛出 NotFoundExceptionInterface
 * - 工厂函数执行失败时抛出 ContainerExceptionInterface
 *
 * @see ContainerInterface 实现的接口
 * @see https://www.php-fig.org/psr/psr-11/ PSR-11 容器接口规范
 */
class SimpleContainer implements ContainerInterface
{
    /** @var array<string, mixed> 已实例化的服务 */
    private array $services = [];

    /** @var array<string, callable> 待执行的工厂函数（懒加载） */
    private array $factories = [];

    /**
     * 获取服务（延迟实例化工厂函数）
     *
     * 若服务以工厂函数注册，首次获取时执行工厂函数并缓存结果。
     * 后续获取直接返回缓存实例（单例语义）。
     *
     * @param string $id 服务标识
     * @return mixed 服务实例
     * @throws NotFoundExceptionInterface 服务不存在时抛出
     * @throws ContainerExceptionInterface 工厂函数执行失败时抛出
     */
    public function get(string $id): mixed
    {
        // 服务不存在则抛出 PSR-11 NotFoundException
        if (!$this->has($id)) {
            throw new class("Service '{$id}' not found") extends \RuntimeException implements NotFoundExceptionInterface {};
        }

        // 工厂函数延迟执行：首次 get 时调用并缓存为服务实例
        if (isset($this->factories[$id])) {
            try {
                // 执行工厂函数，传入容器自身以支持依赖注入
                $this->services[$id] = $this->factories[$id]($this);
            } catch (\Throwable $e) {
                // 工厂函数异常包装为 PSR-11 ContainerException
                throw new class($e->getMessage(), 0, $e) extends \RuntimeException implements ContainerExceptionInterface {};
            }
            // 工厂函数已执行，从待执行列表移除
            unset($this->factories[$id]);
        }

        return $this->services[$id];
    }

    /**
     * 检查服务是否存在
     *
     * 同时检查已注册实例与待执行工厂函数。
     *
     * @param string $id 服务标识
     * @return bool 存在返回 true，否则返回 false
     */
    public function has(string $id): bool
    {
        return isset($this->services[$id]) || isset($this->factories[$id]);
    }

    /**
     * 注册服务
     *
     * 传入闭包/函数名时注册为工厂函数（延迟实例化），
     * 传入对象/标量时直接缓存为服务实例。
     *
     * @param string $id 服务标识
     * @param mixed $service 服务实例、工厂函数或标量值
     */
    public function set(string $id, mixed $service): void
    {
        // is_callable 且非对象（避免把实现 __invoke 的对象误判为工厂）
        if (is_callable($service) && !is_object($service)) {
            $this->factories[$id] = $service;
        } else {
            $this->services[$id] = $service;
        }
    }
}
