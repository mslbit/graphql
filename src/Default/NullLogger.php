<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\LoggerInterface;
use Psr\Log\NullLogger as PsrNullLogger;

/**
 * 空日志默认实现
 *
 * 继承 PSR-3 NullLogger 并实现引擎 LoggerInterface。
 * 所有日志调用都被静默丢弃，适用于禁用日志或测试场景。
 *
 * 架构中的位置：
 * - 位于 Default 目录，是 LoggerInterface 的默认空实现
 * - 当适配层未提供日志实现时，引擎使用此实现作为兜底
 * - 零开销：所有方法均为空操作
 *
 * 使用示例：
 * ```php
 * $logger = new NullLogger();
 * $logger->info('这条日志会被丢弃'); // 无任何输出
 * ```
 *
 * @see LoggerInterface 实现的接口
 * @see \Psr\Log\NullLogger 父类，PSR-3 空日志实现
 */
class NullLogger extends PsrNullLogger implements LoggerInterface
{
}
