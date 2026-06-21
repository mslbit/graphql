<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

use Psr\Container\ContainerInterface as PsrContainerInterface;

/**
 * DI 容器接口
 *
 * 继承 PSR-11 容器接口，扩展 set() 方法以支持服务注册。
 * 适配层需实现此接口以桥接具体框架的 DI 容器。
 */
interface ContainerInterface extends PsrContainerInterface
{
    /**
     * 注册服务到容器
     *
     * @param string $id 服务标识
     * @param mixed $service 服务实例或工厂函数
     */
    public function set(string $id, mixed $service): void;
}
