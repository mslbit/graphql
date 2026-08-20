<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

/**
 * 事件契约
 *
 * 所有 GraphQL 事件必须实现此接口。
 * 定义事件名称与事件数据的统一访问方式。
 *
 * 架构中的位置：
 * - 位于 Event 目录，是所有 GraphQL 事件的根接口
 * - EventDispatcherInterface 通过此接口分发事件
 * - 引擎在执行生命周期关键节点分发实现此接口的事件
 *
 * 使用示例：
 * ```php
 * class CustomEvent implements EventInterface {
 *     public function getName(): string {
 *         return 'graphql.custom';
 *     }
 *     public function getData(): array {
 *         return ['custom_data' => 'value'];
 *     }
 * }
 * ```
 *
 * @see \Maiscraft\GraphQL\Contract\EventDispatcherInterface 事件分发接口
 * @see BeforeExecuteEvent 执行前事件
 * @see AfterExecuteEvent 执行后事件
 * @see ErrorEvent 错误事件
 */
interface EventInterface
{
    /**
     * 获取事件名称
     *
     * 事件名称用于匹配监听器，建议使用 `graphql.*` 命名空间。
     *
     * @return string 事件名称（如 `graphql.before_execute`）
     */
    public function getName(): string;

    /**
     * 获取事件数据
     *
     * 返回事件的负载数据，供监听器消费。
     *
     * @return array 事件数据（键值对）
     */
    public function getData(): array;
}
