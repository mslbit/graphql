<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

interface ExecutorInterface
{
    public function execute(string $query, array $variables = [], ?string $operationName = null): ExecutionResult;
}
