<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

use Maiscraft\GraphQL\Executor\ExecutionContext;

/**
 * 执行后事件
 *
 * GraphQL 查询执行完成后触发的事件。
 * 携带执行上下文与执行结果，用于审计日志、性能统计、结果转换等。
 *
 * 架构中的位置：
 * - 位于 Event 目录，实现 EventInterface
 * - 在执行器成功完成查询后分发
 * - 监听器可用于记录执行日志、采集指标、后处理结果等
 *
 * 使用示例：
 * ```php
 * $dispatcher->addListener(AfterExecuteEvent::getEventName(), function (AfterExecuteEvent $event) {
 *     $data = $event->getData();
 *     Log::info('Query completed', [
 *         'query' => $data['query'],
 *         'result' => $data['result'],
 *     ]);
 * });
 * ```
 *
 * @see EventInterface 实现的接口
 * @see \Maiscraft\GraphQL\Executor\ExecutionContext 执行上下文
 */
class AfterExecuteEvent implements EventInterface
{
    /** @var ExecutionContext 执行上下文 */
    private ExecutionContext $context;

    /** @var mixed 执行结果 */
    private mixed $result;

    /**
     * 构造执行后事件
     *
     * @param ExecutionContext $context 执行上下文
     * @param mixed $result 执行结果
     */
    public function __construct(ExecutionContext $context, mixed $result)
    {
        $this->context = $context;
        $this->result = $result;
    }

    /**
     * 获取事件名称
     *
     * @return string 事件名称，固定为 `graphql.after_execute`
     */
    public function getName(): string
    {
        return 'graphql.after_execute';
    }

    /**
     * 获取事件名称（静态）
     *
     * 用于在不实例化事件的情况下注册监听器。
     *
     * @return string 事件名称，固定为 `graphql.after_execute`
     */
    public static function getEventName(): string
    {
        return 'graphql.after_execute';
    }

    /**
     * 获取事件数据
     *
     * @return array 事件数据，含 query、variables、operation_name、result
     */
    public function getData(): array
    {
        return [
            'query' => $this->context->getQuery(),
            'variables' => $this->context->getVariables(),
            'operation_name' => $this->context->getOperationName(),
            'result' => $this->result,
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

    /**
     * 获取执行结果
     *
     * @return mixed 执行结果
     */
    public function getResult(): mixed
    {
        return $this->result;
    }
}
