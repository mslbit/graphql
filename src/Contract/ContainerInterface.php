<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

use Psr\Container\ContainerInterface as PsrContainerInterface;

/**
 * DI 容器契约
 *
 * 继承 PSR-11 容器接口，扩展 set() 方法以支持服务注册。
 * 核心包通过此接口获取依赖（TypeRegistry、TypeResolver、Guard 等），
 * 不绑定具体框架的 DI 实现。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是引擎与框架 DI 容器之间的桥接点
 * - 引擎通过 get() 获取单例服务，通过 set() 注册引擎内部服务
 * - 适配层需实现此接口以桥接 Hyperf、Laravel 等框架的容器
 *
 * 使用示例：
 * ```php
 * // 适配层实现（桥接 Hyperf 容器）
 * class HyperfContainer implements ContainerInterface {
 *     public function get(string $id): mixed {
 *         return Hyperf\ApplicationContext::getContainer()->get($id);
 *     }
 *     public function has(string $id): bool {
 *         return Hyperf\ApplicationContext::getContainer()->has($id);
 *     }
 *     public function set(string $id, mixed $service): void {
 *         Hyperf\ApplicationContext::getContainer()->set($id, $service);
 *     }
 * }
 * ```
 *
 * @see \Maiscraft\GraphQL\Default\SimpleContainer 默认简单实现
 * @see https://www.php-fig.org/psr/psr-11/ PSR-11 容器接口规范
 */
interface ContainerInterface extends PsrContainerInterface
{
    /**
     * 注册服务到容器
     *
     * 引擎启动时调用此方法注册内部服务（TypeRegistry、TypeResolver 等）。
     * 适配层也可调用此方法覆盖引擎默认实现。
     *
     * @param string $id 服务标识（通常是接口 FQCN 或类名）
     * @param mixed $service 服务实例、工厂函数或类名
     */
    public function set(string $id, mixed $service): void;
}
