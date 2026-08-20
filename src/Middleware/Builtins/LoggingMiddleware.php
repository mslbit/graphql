<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Executor\ExecutionContext;
use Maiscraft\GraphQL\Contract\LoggerInterface;

/**
 * 查询级日志中间件
 *
 * 职责：
 *   - 记录 GraphQL 查询的执行日志，包括查询开始、完成、失败三种关键事件。
 *   - 开始时以 info 级别记录 query、operationName、clientId，便于请求追踪。
 *   - 成功完成时以 info 级别记录耗时与字段名。
 *   - 失败时以 error 级别记录耗时与错误消息，并重新抛出异常（不吞掉）。
 *
 * 架构中的位置：
 *   - 位于 `Middleware\Builtins` 子命名空间，实现 {@see MiddlewareInterface}（查询级）。
 *   - 与 {@see FieldLoggingMiddleware} 互补：本类按「整查询」记录粗粒度日志，
 *     FieldLoggingMiddleware 按「单字段」记录细粒度日志。两者可共存。
 *   - 依赖 {@see LoggerInterface} 抽象，可对接 Monolog、Hyperf Logger 等。
 *   - 建议作为管道最外层中间件，以包裹整条链的执行耗时。
 *
 * 使用示例：
 *   ```php
 *   $pipeline->add(new LoggingMiddleware($logger));   // 最外层，记录整体耗时
 *   $pipeline->add(new RateLimitMiddleware($limiter));
 *   $pipeline->add(new CacheMiddleware($cache, 300));
 *   $result = $pipeline->execute($context);
 *   // 输出示例（info）：
 *   //   GraphQL query started {query: "...", operation_name: "GetUser", client_id: "abc"}
 *   //   GraphQL query completed {duration_ms: 45.67, field_name: "user"}
 *   ```
 *
 * @see \Maiscraft\GraphQL\Middleware\Builtins\FieldLoggingMiddleware 字段级日志中间件
 * @see \Maiscraft\GraphQL\Contract\LoggerInterface                        日志抽象接口
 * @see \Maiscraft\GraphQL\Executor\ExecutionContext                        执行上下文
 */
class LoggingMiddleware implements MiddlewareInterface
{
    /**
     * 日志实现实例。
     */
    private LoggerInterface $logger;

    /**
     * 构造函数。
     *
     * @param LoggerInterface $logger 日志实现（Monolog/Hyperf Logger 等）
     */
    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * 处理查询级日志记录。
     *
     * 执行流程：
     *   1. 记录起始时间。
     *   2. 以 info 级别记录查询开始事件（query、operationName、clientId）。
     *   3. 调用 `$next($context)` 执行下游中间件 + resolver。
     *   4. 成功：计算耗时，以 info 级别记录完成事件，返回结果。
     *   5. 失败：计算耗时，以 error 级别记录失败事件，重新抛出异常。
     *
     * @param ExecutionContext $context 当前查询执行上下文
     * @param callable(ExecutionContext): mixed $next 管道中的下一个中间件或 resolver
     * @return mixed 查询执行结果
     *
     * @throws \Throwable 透传下游中间件/resolver 抛出的异常（记录日志后重新抛出，不吞掉）
     */
    public function handle(ExecutionContext $context, callable $next): mixed
    {
        // 记时起点
        $startTime = microtime(true);

        // 记录查询开始事件，包含 query 文本、operation 名称、客户端 ID，便于请求追踪
        $this->logger->info('GraphQL query started', [
            'query' => $context->getQuery(),
            'operation_name' => $context->getOperationName(),
            'client_id' => $context->getClientId(),
        ]);

        try {
            // 执行下游中间件 + resolver
            $result = $next($context);

            // 计算耗时（秒）
            $duration = microtime(true) - $startTime;

            // 成功：info 级别记录完成事件，包含耗时与字段名
            $this->logger->info('GraphQL query completed', [
                'duration_ms' => round($duration * 1000, 2),
                'field_name' => $context->getFieldName(),
            ]);

            return $result;
        } catch (\Throwable $e) {
            // 失败时同样计算耗时
            $duration = microtime(true) - $startTime;

            // error 级别记录失败事件，包含耗时与错误消息
            $this->logger->error('GraphQL query failed', [
                'duration_ms' => round($duration * 1000, 2),
                'error' => $e->getMessage(),
            ]);

            // 重新抛出，不吞掉异常，保持错误传播链完整
            throw $e;
        }
    }

    /**
     * 获取中间件名称。
     *
     * @return string 固定返回 'logging'，作为 Registry 中的注册键
     */
    public function getName(): string
    {
        return 'logging';
    }
}