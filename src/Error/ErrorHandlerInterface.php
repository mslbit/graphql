<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Error;

use GraphQL\Error\Error;

/**
 * 错误处理器契约
 *
 * 定义 GraphQL 引擎所需的错误处理接口。
 * 核心包通过此接口在执行错误时统一处理，不绑定具体处理逻辑。
 *
 * 架构中的位置：
 * - 位于 Error 目录，是引擎与错误处理实现之间的解耦点
 * - 引擎在执行器捕获异常时调用此接口
 * - 适配层可提供自定义实现以扩展错误处理逻辑（如上报 Sentry、转换错误格式）
 *
 * 使用示例：
 * ```php
 * // 自定义实现
 * class SentryErrorHandler implements ErrorHandlerInterface {
 *     public function handle(\Throwable $error): Error {
 *         Sentry::captureException($error);
 *         return new Error($error->getMessage());
 *     }
 * }
 * ```
 *
 * @see ErrorHandler 默认实现
 * @see Error GraphQL 错误类
 */
interface ErrorHandlerInterface
{
    /**
     * 处理错误并转换为 GraphQL Error
     *
     * 实现应：
     * 1. 记录错误日志（含完整上下文）
     * 2. 将任意 Throwable 转换为 GraphQL Error
     * 3. 保留原始异常链以便调试
     *
     * @param \Throwable $error 待处理的异常
     * @return Error GraphQL Error 实例，可序列化到响应
     */
    public function handle(\Throwable $error): Error;
}
