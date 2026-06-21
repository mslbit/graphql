<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Executor\FieldExecutionContext;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;

/**
 * 字段级日志中间件
 *
 * 记录每个字段的解析时间和结果
 */
class FieldLoggingMiddleware implements FieldMiddlewareInterface
{
    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    public function handleField(FieldExecutionContext $context, callable $next): mixed
    {
        $startTime = microtime(true);
        $fieldKey = $context->getUniqueKey();

        try {
            $result = $next($context);

            $duration = (microtime(true) - $startTime) * 1000;

            $this->logger->debug('Field resolved', [
                'field' => $fieldKey,
                'duration_ms' => round($duration, 2),
                'source_type' => is_object($context->source) ? get_class($context->source) : gettype($context->source),
            ]);

            return $result;
        } catch (\Throwable $e) {
            $duration = (microtime(true) - $startTime) * 1000;

            $this->logger->error('Field resolution failed', [
                'field' => $fieldKey,
                'duration_ms' => round($duration, 2),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
