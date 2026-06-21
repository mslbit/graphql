<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

use Maiscraft\GraphQL\Executor\ExecutionContext;

/**
 * 中间件接口
 * 
 * 所有 GraphQL 中间件必须实现此接口
 */
interface MiddlewareInterface
{
    /**
     * 处理中间件
     *
     * @param ExecutionContext $context 执行上下文
     * @param callable $next 下一个中间件或解析器
     * @return mixed 处理结果
     */
    public function handle(ExecutionContext $context, callable $next): mixed;

    /**
     * 获取中间件名称
     *
     * @return string 中间件名称
     */
    public function getName(): string;
}