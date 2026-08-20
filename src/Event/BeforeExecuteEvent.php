<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

use Maiscraft\GraphQL\Executor\ExecutionContext;

/**
 * 执行前事件
 *
 * GraphQL 查询执行开始前触发的事件。
 * 携带执行上下文，用于权限校验、参数预处理、审计日志等。
 *
 * 架构中的位置：
 * - 位于 Event 目录，实现 EventInterface
 * - 在执行器开始执行查询前分发
 * - 监听器可用于记录查询日志、采集指标、修改上下文等
 *
 * 使用示例：
 * ```php
 * $dispatcher->addListener(BeforeExecuteEvent::getEventName(), function (BeforeExecuteEvent $event) {
 *     $data = $event->getData();
 *     Log::info('Query started', ['query' => $data['query']]);
 * });
 * ```
 *
 * @see EventInterface 实现的接口
 * @see \Maiscraft\GraphQL\Executor\ExecutionContext 执行上下文
 */
class BeforeExecuteEvent implements EventInterface
{
    /** @var ExecutionContext 执行上下文 */
    private ExecutionContext $context;

    /**
     * 构造执行前事件
     *
     * @param ExecutionContext $context 执行上下文
     */
    public function __construct(ExecutionContext $context)
    {
        $this->context = $context;
    }

    /**
     * 获取事件名称
     *
     * @return string 事件名称，固定为 `graphql.before_execute`
     */
    public function getName(): string
    {
        return 'graphql.before_execute';
    }

    /**
     * 获取事件名称（静态）
     *
     * 用于在不实例化事件的情况下注册监听器。
     *
     * @return string 事件名称，固定为 `graphql.before_execute`
     */
    public static function getEventName(): string
    {
        return 'graphql.before_execute';
    }

    /**
     * 获取事件数据
     *
     * @return array 事件数据，含 query、variables、operation_name
     */
    public function getData(): array
    {
        return [
            'query' => $this->context->getQuery(),
            'variables' => $this->context->getVariables(),
            'operation_name' => $this->context->getOperationName(),
        ];
    }

    /**
     * 获取执行上下文
     *
     * @return ExecutionContext 执行上下文
     */
    public function getContext(): ExecutionContext
    {
        return $this->context;
    }
}
