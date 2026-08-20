<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

/**
 * 中间件注册表
 *
 * 职责：
 *   - 作为全局中间件的「容器/仓库」，按名称键存储 {@see MiddlewareInterface} 实例。
 *   - 提供注册（register）、查找（get）、列举（all）、存在性检查（has）等基础操作。
 *   - 与 {@see MiddlewarePipeline} 互补：Registry 负责「注册/查找/去重」，
 *     Pipeline 负责「按序执行」。典型流程是先在 Registry 中注册中间件，
 *     再在每次请求时将 Registry 的全部中间件注入到新 Pipeline 中执行。
 *
 * 架构中的位置：
 *   - 位于 `Middleware` 命名空间根，是中间件层的注册中心。
 *   - 通常作为单例在应用启动阶段注入配置，运行阶段由 GraphQL Server 读取。
 *   - 使用中间件 `getName()` 作为键，因此同名中间件后注册会覆盖先注册的（去重语义）。
 *
 * 使用示例：
 *   ```php
 *   $registry = new MiddlewareRegistry();
 *
 *   // 应用启动阶段注册全局中间件
 *   $registry->register(new LoggingMiddleware($logger));
 *   $registry->register(new RateLimitMiddleware($limiter));
 *   $registry->register(new CacheMiddleware($cache, 300));
 *
 *   // 请求阶段：从 Registry 取出全部中间件，组装到 Pipeline 执行
 *   if ($registry->has('cache')) {
 *       $pipeline->add($registry->get('cache'));
 *   }
 *   foreach ($registry->all() as $middleware) {
 *       $pipeline->add($middleware);
 *   }
 *   ```
 *
 * @see \Maiscraft\GraphQL\Middleware\MiddlewareInterface  中间件接口
 * @see \Maiscraft\GraphQL\Middleware\MiddlewarePipeline    中间件管道
 */
class MiddlewareRegistry
{
    /**
     * 已注册中间件的关联数组，键为中间件 getName() 返回值。
     *
     * @var array<string, MiddlewareInterface>
     */
    private array $middlewares = [];

    /**
     * 注册一个中间件到注册表。
     *
     * 语义：
     *   - 以 `$middleware->getName()` 作为键，因此同名中间件后注册会覆盖先注册的。
     *   - 注册顺序会被保留（PHP 关联数组保持插入顺序），`all()` 返回时即此顺序。
     *
     * @param MiddlewareInterface $middleware 要注册的中间件实例
     * @return void
     */
    public function register(MiddlewareInterface $middleware): void
    {
        // 以名称为键存储，同名覆盖
        $this->middlewares[$middleware->getName()] = $middleware;
    }

    /**
     * 按名称获取中间件。
     *
     * @param string $name 中间件名称（即 getName() 返回值）
     * @return MiddlewareInterface|null 命中则返回实例，未命中返回 null
     */
    public function get(string $name): ?MiddlewareInterface
    {
        // 使用 ?? 提供 null 兜底，避免未注册名称触发未定义索引告警
        return $this->middlewares[$name] ?? null;
    }

    /**
     * 获取所有已注册中间件（按注册顺序）。
     *
     * 注意：返回 `array_values` 重置键为数字索引，便于 foreach 与注入 Pipeline。
     *
     * @return MiddlewareInterface[] 中间件列表（数字索引，注册顺序）
     */
    public function all(): array
    {
        // array_values 丢弃名称键，返回数字索引数组
        return array_values($this->middlewares);
    }

    /**
     * 检查指定名称的中间件是否已注册。
     *
     * @param string $name 中间件名称
     * @return bool 已注册返回 true，否则 false
     */
    public function has(string $name): bool
    {
        return isset($this->middlewares[$name]);
    }
}