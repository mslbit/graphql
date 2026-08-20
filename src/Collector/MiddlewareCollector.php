<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Collector;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Driver\ClassScanner;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;
use Maiscraft\GraphQL\Middleware\MiddlewareInterface;

/**
 * 中间件收集器 —— 阶段 1：从扫描路径收集中间件类并实例化
 *
 * 职责：
 * 1. 通过 ClassScanner 扫描指定路径下带 `#[QueryMiddleware]` 注解的查询级中间件类
 * 2. 通过 ClassScanner 扫描指定路径下带 `#[FieldMiddleware]` 注解的字段级中间件类
 * 3. 通过 DI 容器解析中间件实例，按优先级排序后返回
 *
 * 在四阶段收集流程中的位置：
 * - 阶段 1（本收集器）：中间件收集 → 管道组装
 * - 阶段 2：TypeCollector → 类型注册
 * - 阶段 3：ResolverCollector → Resolver 类型注册
 * - 阶段 4：RootFieldCollector → 根字段生成
 *
 * 排序规则：
 * - ClassScanner 返回的类名已按优先级升序排列（priority 越小越先执行）
 * - 本收集器保持此顺序，依次从容器解析实例
 *
 * @see \Maiscraft\GraphQL\Driver\ClassScanner::scanQueryMiddlewares() 查询级中间件扫描
 * @see \Maiscraft\GraphQL\Driver\ClassScanner::scanFieldMiddlewares() 字段级中间件扫描
 * @see \Maiscraft\GraphQL\Middleware\MiddlewareInterface 查询级中间件接口
 * @see \Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface 字段级中间件接口
 */
class MiddlewareCollector
{
    /** DI 容器，用于解析中间件实例 */
    private ContainerInterface $container;

    /** 类扫描器，用于发现带注解的中间件类 */
    private ClassScanner $scanner;

    /**
     * @param ContainerInterface $container DI 容器
     * @param ClassScanner $scanner 类扫描器
     */
    public function __construct(ContainerInterface $container, ClassScanner $scanner)
    {
        $this->container = $container;
        $this->scanner = $scanner;
    }

    /**
     * 收集查询级中间件 —— 从扫描路径发现并实例化
     *
     * 工作流程：
     * 1. 调用 ClassScanner::scanQueryMiddlewares() 扫描带 `#[QueryMiddleware]` 注解的类
     * 2. 按优先级升序遍历类名（ClassScanner 已排序）
     * 3. 通过容器解析每个中间件实例
     * 4. 返回排序后的 MiddlewareInterface[] 实例数组
     *
     * @param array<string> $scanPaths 要扫描的目录路径列表
     * @return MiddlewareInterface[] 排序后的查询级中间件实例数组
     */
    public function collectQueryMiddlewares(array $scanPaths): array
    {
        $classNamesWithPriority = $this->scanner->scanQueryMiddlewares($scanPaths);
        $middlewares = [];

        foreach (array_keys($classNamesWithPriority) as $className) {
            $middlewares[] = $this->container->get($className);
        }

        return $middlewares;
    }

    /**
     * 收集字段级中间件 —— 从扫描路径发现并实例化
     *
     * 工作流程：
     * 1. 调用 ClassScanner::scanFieldMiddlewares() 扫描带 `#[FieldMiddleware]` 注解的类
     * 2. 按优先级升序遍历类名（ClassScanner 已排序）
     * 3. 通过容器解析每个中间件实例
     * 4. 返回排序后的 FieldMiddlewareInterface[] 实例数组
     *
     * @param array<string> $scanPaths 要扫描的目录路径列表
     * @return FieldMiddlewareInterface[] 排序后的字段级中间件实例数组
     */
    public function collectFieldMiddlewares(array $scanPaths): array
    {
        $classNamesWithPriority = $this->scanner->scanFieldMiddlewares($scanPaths);
        $middlewares = [];

        foreach (array_keys($classNamesWithPriority) as $className) {
            $middlewares[] = $this->container->get($className);
        }

        return $middlewares;
    }
}