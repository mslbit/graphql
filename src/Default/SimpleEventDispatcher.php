<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\EventDispatcherInterface;
use Maiscraft\GraphQL\Event\EventInterface;

/**
 * 简单事件分发器默认实现
 *
 * 提供基础的事件分发功能，用于无依赖场景（测试、CLI、原型开发）。
 * 监听器存储在进程内存中，同步触发。
 *
 * 架构中的位置：
 * - 位于 Default 目录，是 EventDispatcherInterface 的默认实现
 * - 适用于无框架环境；生产环境应替换为 Hyperf EventDispatcher 等框架实现
 * - 同步分发：所有监听器在 dispatch() 返回前执行完毕
 *
 * 使用示例：
 * ```php
 * $dispatcher = new SimpleEventDispatcher();
 *
 * // 注册监听器
 * $dispatcher->addListener('graphql.before_execute', function (BeforeExecuteEvent $event) {
 *     Log::info('Query started', ['query' => $event->getData()['query']]);
 * });
 *
 * // 触发事件
 * $dispatcher->dispatch(new BeforeExecuteEvent($context));
 * ```
 *
 * @see EventDispatcherInterface 实现的接口
 */
class SimpleEventDispatcher implements EventDispatcherInterface
{
    /** @var array<string, array<int, callable>> 监听器映射，键为事件名，值为监听器函数列表 */
    private array $listeners = [];

    /**
     * 触发事件
     *
     * 按注册顺序依次调用该事件的所有监听器。
     * 若事件无监听器，直接返回（空操作优化）。
     *
     * @param EventInterface $event 事件实例
     */
    public function dispatch(EventInterface $event): void
    {
        $eventName = $event->getName();

        // 无监听器则跳过
        if (!isset($this->listeners[$eventName])) {
            return;
        }

        // 按注册顺序依次调用监听器
        foreach ($this->listeners[$eventName] as $listener) {
            $listener($event);
        }
    }

    /**
     * 添加事件监听器
     *
     * 同一事件名可注册多个监听器，触发时按注册顺序依次调用。
     *
     * @param string $eventName 事件名称
     * @param callable $listener 监听器函数，签名为 `function(EventInterface $event): void`
     */
    public function addListener(string $eventName, callable $listener): void
    {
        // 首次注册该事件名的监听器时初始化数组
        if (!isset($this->listeners[$eventName])) {
            $this->listeners[$eventName] = [];
        }

        $this->listeners[$eventName][] = $listener;
    }
}
