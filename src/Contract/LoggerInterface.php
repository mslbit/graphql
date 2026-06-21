<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 日志接口
 * 
 * 定义 GraphQL 引擎所需的日志接口
 * 适配层需要实现此接口以注入具体的日志实现
 */
interface LoggerInterface
{
    /**
     * 记录调试日志
     *
     * @param string $message 日志消息
     * @param array $context 日志上下文
     */
    public function debug(string $message, array $context = []): void;

    /**
     * 记录信息日志
     *
     * @param string $message 日志消息
     * @param array $context 日志上下文
     */
    public function info(string $message, array $context = []): void;

    /**
     * 记录警告日志
     *
     * @param string $message 日志消息
     * @param array $context 日志上下文
     */
    public function warning(string $message, array $context = []): void;

    /**
     * 记录错误日志
     *
     * @param string $message 日志消息
     * @param array $context 日志上下文
     */
    public function error(string $message, array $context = []): void;
}