<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Executor\FieldExecutionContext;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;

/**
 * 字段级日志中间件
 *
 * 职责：
 *   - 记录每个字段的解析耗时与结果状态（成功/失败），用于性能分析与故障排查。
 *   - 成功时以 debug 级别记录字段唯一键、耗时、source 类型。
 *   - 失败时以 error 级别记录字段唯一键、耗时、错误消息，并重新抛出异常（不吞掉）。
 *
 * 架构中的位置：
 *   - 位于 `Middleware\Builtins` 子命名空间，实现 {@see FieldMiddlewareInterface}（字段级）。
 *   - 与 {@see LoggingMiddleware} 互补：本类按「单字段」记录细粒度日志，
 *     LoggingMiddleware 按「整查询」记录粗粒度日志。两者可共存。
 *   - 依赖 {@see LoggerInterface} 抽象，可对接 Monolog、Hyperf Logger 等。
 *
 * 注意事项：
 *   - 字段级中间件执行频率高（每个字段一次），建议 debug 级别在生产环境关闭以减少 IO。
 *   - 异常会被重新抛出，不影响后续中间件与上层的错误处理流程。
 *
 * 使用示例：
 *   ```php
 *   $middleware = new FieldLoggingMiddleware($logger);
 *   // 输出示例（debug）：
 *   //   Field resolved {field: "Query.product", duration_ms: 12.34, source_type: "null"}
 *   // 输出示例（error）：
 *   //   Field resolution failed {field: "Query.product", duration_ms: 5.67, error: "DB timeout"}
 *   ```
 *
 * @see \Maiscraft\GraphQL\Middleware\Builtins\LoggingMiddleware 查询级日志中间件
 * @see \Maiscraft\GraphQL\Contract\LoggerInterface                   日志抽象接口
 * @see \Maiscraft\GraphQL\Executor\FieldExecutionContext             字段执行上下文
 */
class FieldLoggingMiddleware implements FieldMiddlewareInterface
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
     * 处理单个字段的日志记录。
     *
     * 执行流程：
     *   1. 记录起始时间与字段唯一键（用于日志关联）。
     *   2. 调用 `$next($context)` 执行字段 resolver。
     *   3. 成功：计算耗时，以 debug 级别记录字段、耗时、source 类型，返回结果。
     *   4. 失败：计算耗时，以 error 级别记录字段、耗时、错误消息，重新抛出异常。
     *
     * @param FieldExecutionContext $context 当前字段执行上下文
     * @param callable(FieldExecutionContext): mixed $next 字段管道中的下一个处理器
     * @return mixed 字段 resolver 执行结果
     *
     * @throws \Throwable 透传下游 resolver 抛出的异常（记录日志后重新抛出，不吞掉）
     */
    public function handleField(FieldExecutionContext $context, callable $next): mixed
    {
        // 记时起点
        $startTime = microtime(true);
        // 字段唯一键，用于日志关联（通常为 ParentType.fieldName 形式）
        $fieldKey = $context->getUniqueKey();

        try {
            // 执行字段 resolver
            $result = $next($context);

            // 计算耗时（毫秒）
            $duration = (microtime(true) - $startTime) * 1000;

            // 成功：debug 级别记录，包含 source 类型便于排查数据来源
            $this->logger->debug('Field resolved', [
                'field' => $fieldKey,
                'duration_ms' => round($duration, 2),
                'source_type' => is_object($context->source) ? get_class($context->source) : gettype($context->source),
            ]);

            return $result;
        } catch (\Throwable $e) {
            // 失败时同样计算耗时
            $duration = (microtime(true) - $startTime) * 1000;

            // error 级别记录错误信息
            $this->logger->error('Field resolution failed', [
                'field' => $fieldKey,
                'duration_ms' => round($duration, 2),
                'error' => $e->getMessage(),
            ]);

            // 重新抛出，不吞掉异常，保持错误传播链完整
            throw $e;
        }
    }
}
