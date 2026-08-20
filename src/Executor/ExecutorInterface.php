<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

/**
 * 执行器策略接口
 *
 * @see \Maiscraft\GraphQL\Executor\Executor 默认实现
 */
interface ExecutorInterface
{
    /**
     * 执行 GraphQL 查询
     *
     * @param string $query GraphQL 查询字符串
     * @param array $variables 查询变量
     * @param string|null $operationName 操作名称
     * @return ExecutionResult 执行结果
     */
    public function execute(string $query, array $variables = [], ?string $operationName = null): ExecutionResult;
}
