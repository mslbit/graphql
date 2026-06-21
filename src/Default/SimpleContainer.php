<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Container\ContainerExceptionInterface;

/**
 * 简单容器实现
 *
 * 提供基础的 DI 容器功能，用于无框架依赖的独立场景。
 * 支持服务实例直接注册和工厂函数延迟注册两种模式。
 * 工厂函数首次 get() 时执行并缓存结果。
 *
 * 异常遵循 PSR-11 规范：
 * - 服务不存在时抛出 NotFoundExceptionInterface
 * - 工厂函数执行失败时抛出 ContainerExceptionInterface
 */
class SimpleContainer implements ContainerInterface
{
    /** @var array<string, mixed> 已实例化的服务 */
    private array $services = [];

    /** @var array<string, callable> 待执行的工厂函数 */
    private array $factories = [];

    /**
     * 获取服务（延迟实例化工厂函数）
     *
     * @throws NotFoundExceptionInterface 服务不存在
     * @throws ContainerExceptionInterface 工厂函数执行失败
     */
    public function get(string $id): mixed
    {
        if (!$this->has($id)) {
            throw new class("Service '{$id}' not found") extends \RuntimeException implements NotFoundExceptionInterface {};
        }

        // 工厂函数延迟执行：首次 get 时调用并缓存
        if (isset($this->factories[$id])) {
            try {
                $this->services[$id] = $this->factories[$id]($this);
            } catch (\Throwable $e) {
                throw new class($e->getMessage(), 0, $e) extends \RuntimeException implements ContainerExceptionInterface {};
            }
            unset($this->factories[$id]);
        }

        return $this->services[$id];
    }

    /**
     * 检查服务是否存在（含已注册和工厂函数）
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
     */
    public function set(string $id, mixed $service): void
    {
        if (is_callable($service) && !is_object($service)) {
            $this->factories[$id] = $service;
        } else {
            $this->services[$id] = $service;
        }
    }
}
