<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

use Maiscraft\GraphQL\Executor\FieldExecutionContext;

/**
 * 字段级中间件接口
 *
 * 在每个字段解析时执行，而非整个查询执行一次
 */
interface FieldMiddlewareInterface
{
    /**
     * 处理字段解析
     *
     * @param FieldExecutionContext $context 字段执行上下文
     * @param callable $next 下一个处理器
     * @return mixed
     */
    public function handleField(FieldExecutionContext $context, callable $next): mixed;
}
