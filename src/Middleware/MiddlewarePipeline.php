<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

use Maiscraft\GraphQL\Executor\ExecutionContext;

/**
 * 中间件管道
 * 
 * 管理中间件的执行顺序
 */
class MiddlewarePipeline
{
    private array $middlewares = [];

    /**
     * 添加中间件
     *
     * @param MiddlewareInterface $middleware 中间件实例
     * @return self
     */
    public function add(MiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    /**
     * 执行中间件管道
     *
     * @param ExecutionContext $context 执行上下文
     * @return mixed 执行结果
     */
    public function execute(ExecutionContext $context): mixed
    {
        // 构建中间件链
        $pipeline = array_reduce(
            array_reverse($this->middlewares),
            function (callable $next, MiddlewareInterface $middleware) {
                return function (ExecutionContext $context) use ($middleware, $next) {
                    return $middleware->handle($context, $next);
                };
            },
            function (ExecutionContext $context) {
                // 最终执行解析器
                return $context->getResolver()->resolve($context);
            }
        );

        return $pipeline($context);
    }

    /**
     * 获取所有中间件
     *
     * @return array 中间件列表
     */
    public function all(): array
    {
        return $this->middlewares;
    }
}