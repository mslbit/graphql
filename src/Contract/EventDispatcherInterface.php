<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

use Maiscraft\GraphQL\Event\EventInterface;

/**
 * 事件分发契约
 *
 * 定义 GraphQL 引擎所需的事件分发接口。
 * 核心包通过此接口在执行生命周期中分发事件（执行前、执行后、错误等），
 * 不绑定具体事件分发实现。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是引擎与事件系统之间的解耦点
 * - 引擎在关键节点（查询前、查询后、错误发生）分发事件
 * - 适配层需实现此接口以桥接框架事件系统（Hyperf EventDispatcher 等）
 *
 * 使用示例：
 * ```php
 * // 适配层实现（桥接 Hyperf 事件分发器）
 * class HyperfEventDispatcher implements EventDispatcherInterface {
 *     public function dispatch(EventInterface $event): void {
 *         $dispatcher = ApplicationContext::getContainer()
 *             ->get(Hyperf\Contract\EventDispatcherInterface::class);
 *         $dispatcher->dispatch($event);
 *     }
 *     public function addListener(string $eventName, callable $listener): void {
 *         // 注册监听器到框架事件系统
 *     }
 * }
 *
 * // 引擎内分发
 * $dispatcher->dispatch(new BeforeExecuteEvent($context));
 * ```
 *
 * @see \Maiscraft\GraphQL\Default\SimpleEventDispatcher 默认简单实现
 * @see \Maiscraft\GraphQL\Event\BeforeExecuteEvent 执行前事件
 * @see \Maiscraft\GraphQL\Event\AfterExecuteEvent 执行后事件
 * @see \Maiscraft\GraphQL\Event\ErrorEvent 错误事件
 */
interface EventDispatcherInterface
{
    /**
     * 触发事件
     *
     * 引擎在执行生命周期关键节点调用此方法。
     * 实现应同步或异步通知所有注册到该事件名称的监听器。
     *
     * @param EventInterface $event 事件实例，包含事件名与数据
     */
    public function dispatch(EventInterface $event): void;

    /**
     * 添加事件监听器
     *
     * 业务方通过此方法注册对特定事件的监听。
     * 同一事件名可注册多个监听器，触发时按注册顺序依次调用。
     *
     * @param string $eventName 事件名称（如 `graphql.before_execute`）
     * @param callable $listener 监听器函数，签名为 `function(EventInterface $event): void`
     */
    public function addListener(string $eventName, callable $listener): void;
}
