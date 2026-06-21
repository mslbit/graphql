<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

/**
 * 中间件注册表
 * 
 * 管理全局中间件的注册
 */
class MiddlewareRegistry
{
    private array $middlewares = [];

    /**
     * 注册中间件
     *
     * @param MiddlewareInterface $middleware 中间件实例
     */
    public function register(MiddlewareInterface $middleware): void
    {
        $this->middlewares[$middleware->getName()] = $middleware;
    }

    /**
     * 获取中间件
     *
     * @param string $name 中间件名称
     * @return MiddlewareInterface|null 中间件实例
     */
    public function get(string $name): ?MiddlewareInterface
    {
        return $this->middlewares[$name] ?? null;
    }

    /**
     * 获取所有中间件
     *
     * @return array 中间件列表
     */
    public function all(): array
    {
        return array_values($this->middlewares);
    }

    /**
     * 检查中间件是否存在
     *
     * @param string $name 中间件名称
     * @return bool 是否存在
     */
    public function has(string $name): bool
    {
        return isset($this->middlewares[$name]);
    }
}