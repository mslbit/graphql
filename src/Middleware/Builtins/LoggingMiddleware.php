<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Executor\ExecutionContext;
use Maiscraft\GraphQL\Contract\LoggerInterface;

/**
 * 日志中间件
 * 
 * 记录 GraphQL 查询的执行日志
 */
class LoggingMiddleware implements MiddlewareInterface
{
    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * 处理中间件
     */
    public function handle(ExecutionContext $context, callable $next): mixed
    {
        $startTime = microtime(true);

        $this->logger->info('GraphQL query started', [
            'query' => $context->getQuery(),
            'operation_name' => $context->getOperationName(),
            'client_id' => $context->getClientId(),
        ]);

        try {
            $result = $next($context);

            $duration = microtime(true) - $startTime;

            $this->logger->info('GraphQL query completed', [
                'duration_ms' => round($duration * 1000, 2),
                'field_name' => $context->getFieldName(),
            ]);

            return $result;
        } catch (\Throwable $e) {
            $duration = microtime(true) - $startTime;

            $this->logger->error('GraphQL query failed', [
                'duration_ms' => round($duration * 1000, 2),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * 获取中间件名称
     */
    public function getName(): string
    {
        return 'logging';
    }
}