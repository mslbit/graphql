<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;
use Psr\Log\NullLogger;

/**
 * 字段级中间件管道 —— 在每个字段解析时执行中间件链
 *
 * 管道顺序（由 GraphQLEngine::buildFieldPipeline() 构建）：
 * ```
 * FieldSecurityMiddleware → FieldValidationMiddleware → FieldCacheMiddleware → [应用层]
 * ```
 *
 * 使用 `array_reduce` 反向折叠构建链式调用，与查询级中间件管道逻辑一致。
 *
 * 各中间件从 FieldExecutionContext 读取自己的注解，无注解则跳过（no-op）。
 *
 * @see \Maiscraft\GraphQL\Executor\FieldExecutionContext 字段执行上下文
 * @see \Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface 字段中间件接口
 */
class FieldMiddlewarePipeline
{
    /** @var FieldMiddlewareInterface[] 中间件数组 */
    private array $middlewares = [];

    /** 日志接口 */
    private LoggerInterface $logger;

    /**
     * @param LoggerInterface $logger 日志接口
     */
    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * 添加中间件到管道末尾
     *
     * @param FieldMiddlewareInterface $middleware 字段中间件
     * @return self 链式调用
     */
    public function add(FieldMiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    /**
     * 获取所有中间件
     *
     * @return FieldMiddlewareInterface[]
     */
    public function all(): array
    {
        return $this->middlewares;
    }

    /**
     * 执行中间件链 —— 核心方法
     *
     * 若无中间件，直接执行 resolver。
     * 否则通过 `array_reduce` 反向折叠构建链式调用：
     * ```
     * middleware1 → middleware2 → ... → middlewareN → resolver
     * ```
     *
     * @param FieldExecutionContext $context 字段上下文
     * @param callable $resolver 实际的 resolver 函数
     * @return mixed 字段解析结果
     */
    public function execute(FieldExecutionContext $context, callable $resolver): mixed
    {
        if (empty($this->middlewares)) {
            return $resolver();
        }

        // 构建中间件链
        $pipeline = array_reduce(
            array_reverse($this->middlewares),
            function (callable $next, FieldMiddlewareInterface $middleware) {
                return function (FieldExecutionContext $ctx) use ($next, $middleware) {
                    return $middleware->handleField($ctx, $next);
                };
            },
            $resolver
        );

        return $pipeline($context);
    }


}
