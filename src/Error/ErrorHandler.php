<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Error;

use GraphQL\Error\Error;
use Maiscraft\GraphQL\Contract\LoggerInterface;

/**
 * 错误处理器
 *
 * 处理 GraphQL 执行过程中的错误：记录日志并转换为 GraphQL Error。
 *
 * 架构中的位置：
 * - 位于 Error 目录，实现 ErrorHandlerInterface
 * - 在执行器捕获异常时调用，统一错误处理流程
 * - 依赖 LoggerInterface 记录错误日志
 *
 * 使用示例：
 * ```php
 * $handler = new ErrorHandler($logger);
 *
 * try {
 *     $result = $executor->execute($query);
 * } catch (\Throwable $e) {
 *     $error = $handler->handle($e);
 *     // 将 $error 加入响应的 errors 字段
 * }
 * ```
 *
 * @see ErrorHandlerInterface 实现的接口
 * @see \Maiscraft\GraphQL\Contract\LoggerInterface 日志接口
 */
class ErrorHandler implements ErrorHandlerInterface
{
    /** @var LoggerInterface 日志记录器 */
    private LoggerInterface $logger;

    /**
     * 构造错误处理器
     *
     * @param LoggerInterface $logger 日志记录器，用于记录错误日志
     */
    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * 处理错误
     *
     * 处理流程：
     * 1. 记录错误日志（含消息、代码、文件、行号）
     * 2. 若已是 GraphQL Error，直接返回
     * 3. 否则包装为 GraphQL Error（保留原始异常链）
     *
     * @param \Throwable $error 待处理的异常
     * @return Error GraphQL Error 实例，可序列化到响应
     */
    public function handle(\Throwable $error): Error
    {
        // 记录错误日志，含完整上下文便于排查
        $this->logger->error('GraphQL error occurred', [
            'message' => $error->getMessage(),
            'code' => $error->getCode(),
            'file' => $error->getFile(),
            'line' => $error->getLine(),
        ]);

        // 如果已经是 GraphQL Error，直接返回（避免双重包装）
        if ($error instanceof Error) {
            return $error;
        }

        // 转换为 GraphQL Error，保留原始异常作为 previous
        return new Error(
            $error->getMessage(),
            null,
            null,
            [],
            null,
            $error
        );
    }
}
