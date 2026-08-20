<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 日志契约
 *
 * 定义 GraphQL 引擎所需的日志接口。
 * 核心包通过此接口记录执行日志、错误日志、调试信息，
 * 不绑定具体日志后端（Monolog、Hyperf Logger 等）。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是引擎与日志系统之间的解耦点
 * - 引擎在执行、错误、调试等节点调用此接口记录日志
 * - 适配层需实现此接口以桥接框架日志系统
 *
 * 使用示例：
 * ```php
 * // 适配层实现（桥接 Hyperf Logger）
 * class HyperfLogger implements LoggerInterface {
 *     public function info(string $message, array $context = []): void {
 *         Log::info($message, $context);
 *     }
 *     // ... 其他级别方法
 * }
 *
 * // 引擎内消费
 * $logger->info('GraphQL query executed', [
 *     'query' => $query,
 *     'duration_ms' => $duration,
 * ]);
 * ```
 *
 * @see \Maiscraft\GraphQL\Default\NullLogger 默认空实现（丢弃所有日志）
 */
interface LoggerInterface
{
    /**
     * 记录调试级别日志
     *
     * 用于开发调试信息，生产环境通常不启用。
     *
     * @param string $message 日志消息
     * @param array $context 日志上下文（键值对，如 `['query' => $query]`）
     */
    public function debug(string $message, array $context = []): void;

    /**
     * 记录信息级别日志
     *
     * 用于记录正常运行信息，如查询执行、缓存命中/未命中。
     *
     * @param string $message 日志消息
     * @param array $context 日志上下文（键值对）
     */
    public function info(string $message, array $context = []): void;

    /**
     * 记录警告级别日志
     *
     * 用于记录非致命异常情况，如限流触发、缓存降级。
     *
     * @param string $message 日志消息
     * @param array $context 日志上下文（键值对）
     */
    public function warning(string $message, array $context = []): void;

    /**
     * 记录错误级别日志
     *
     * 用于记录错误异常，如查询执行失败、权限校验失败。
     *
     * @param string $message 日志消息
     * @param array $context 日志上下文（键值对，如 `['exception' => $e]`）
     */
    public function error(string $message, array $context = []): void;
}
