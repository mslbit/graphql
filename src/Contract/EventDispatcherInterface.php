<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

use Maiscraft\GraphQL\Event\EventInterface;

/**
 * 事件分发接口
 * 
 * 定义 GraphQL 引擎所需的事件分发接口
 * 适配层需要实现此接口以注入具体的事件分发实现
 */
interface EventDispatcherInterface
{
    /**
     * 触发事件
     *
     * @param EventInterface $event 事件实例
     */
    public function dispatch(EventInterface $event): void;

    /**
     * 添加监听器
     *
     * @param string $eventName 事件名称
     * @param callable $listener 监听器函数
     */
    public function addListener(string $eventName, callable $listener): void;
}