<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;
use Psr\Log\NullLogger;

/**
 * 字段级中间件管道
 *
 * 在每个字段解析时执行中间件链
 */
class FieldMiddlewarePipeline
{
    /** @var FieldMiddlewareInterface[] */
    private array $middlewares = [];

    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * 添加中间件
     */
    public function add(FieldMiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    /**
     * 获取所有中间件
     */
    public function all(): array
    {
        return $this->middlewares;
    }

    /**
     * 执行中间件链
     *
     * @param FieldExecutionContext $context 字段上下文
     * @param callable $resolver 实际的 resolver 函数
     * @return mixed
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

    /**
     * 注册默认中间件
     */
    public function registerDefaults(
        \Maiscraft\GraphQL\Contract\CacheInterface $cache,
        ?object $guard 
    ): void {
        // 顺序很重要：日志 → 安
        $this->add(new \Maiscraft\GraphQL\Middleware\Builtins\FieldLoggingMiddleware($this->logger));
        $this->add(new \Maiscraft\GraphQL\Middleware\Builtins\FieldSecurityMiddleware($guard));
        $this->add(new \Maiscraft\GraphQL\Middleware\Builtins\FieldCacheMiddleware($cache));
    }
}
