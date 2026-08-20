<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Default\NullLogger;

/**
 * GraphQL 事件监听器
 *
 * 提供引擎内置的事件监听器，将执行生命周期事件记录到日志。
 * 包含执行前、执行后、错误三个监听方法。
 *
 * 架构中的位置：
 * - 位于 Event 目录，是引擎内置的事件监听器
 * - 业务方可直接注册此监听器到 EventDispatcherInterface
 * - 依赖 LoggerInterface 记录日志，未提供时使用 NullLogger
 *
 * 使用示例：
 * ```php
 * $listener = new GraphQLEventListener($logger);
 *
 * $dispatcher->addListener(BeforeExecuteEvent::getEventName(), [$listener, 'onBeforeExecute']);
 * $dispatcher->addListener(AfterExecuteEvent::getEventName(), [$listener, 'onAfterExecute']);
 * $dispatcher->addListener(ErrorEvent::getEventName(), [$listener, 'onError']);
 * ```
 *
 * @see BeforeExecuteEvent 执行前事件
 * @see AfterExecuteEvent 执行后事件
 * @see ErrorEvent 错误事件
 * @see \Maiscraft\GraphQL\Contract\LoggerInterface 日志接口
 */
class GraphQLEventListener
{
    /** @var LoggerInterface 日志记录器 */
    private LoggerInterface $logger;

    /**
     * 构造事件监听器
     *
     * @param LoggerInterface|null $logger 日志记录器；null 时使用 NullLogger（丢弃所有日志）
     */
    public function __construct(?LoggerInterface $logger = null)
    {
        // 未提供 logger 时使用 NullLogger 兜底
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * 执行前事件监听器
     *
     * 记录查询开始日志，含 query、operation_name、variables。
     *
     * @param BeforeExecuteEvent $event 执行前事件
     */
    public function onBeforeExecute(BeforeExecuteEvent $event): void
    {
        $data = $event->getData();
        $this->logger->info('GraphQL query started', [
            'query' => $data['query'],
            'operation_name' => $data['operation_name'],
            'variables' => $data['variables'],
        ]);
    }

    /**
     * 执行后事件监听器
     *
     * 记录查询完成日志，含 query、operation_name、result。
     *
     * @param AfterExecuteEvent $event 执行后事件
     */
    public function onAfterExecute(AfterExecuteEvent $event): void
    {
        $data = $event->getData();
        $this->logger->info('GraphQL query completed', [
            'query' => $data['query'],
            'operation_name' => $data['operation_name'],
            'result' => $data['result'],
        ]);
    }

    /**
     * 错误事件监听器
     *
     * 记录查询错误日志，含 query、operation_name、error 详情。
     *
     * @param ErrorEvent $event 错误事件
     */
    public function onError(ErrorEvent $event): void
    {
        $data = $event->getData();
        $this->logger->error('GraphQL query error', [
            'query' => $data['query'],
            'operation_name' => $data['operation_name'],
            'error' => $data['error'],
        ]);
    }
}
