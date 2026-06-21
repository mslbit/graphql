<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

/**
 * 事件接口
 * 
 * 所有 GraphQL 事件必须实现此接口
 */
interface EventInterface
{
    /**
     * 获取事件名称
     *
     * @return string 事件名称
     */
    public function getName(): string;

    /**
     * 获取事件数据
     *
     * @return array 事件数据
     */
    public function getData(): array;
}