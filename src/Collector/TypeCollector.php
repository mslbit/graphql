<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Collector;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Driver\ClassScanner;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 类型收集器 —— 阶段 2：收集 GraphQL 类型类并注册到 TypeResolver
 *
 * 职责：
 * 1. 通过 ClassScanner 扫描路径发现类型类
 * 2. 过滤隐藏类型（`#[Type(hidden: true)]`）
 * 3. 逐个注册到 TypeResolver，由 TypeResolver 自动分类（OBJECT/ENUM/INTERFACE/UNION）
 *    并调度对应的转换器生成 GraphQL Type 实例
 *
 * 在四阶段收集流程中的位置：
 * - 阶段 1：MiddlewareCollector → 中间件收集
 * - 阶段 2（本收集器）：类型注册 ← 依赖阶段 1 完成管道组装
 * - 阶段 3：ResolverCollector → Resolver 类型注册 ← 依赖阶段 2 完成基础类型注册
 * - 阶段 4：RootFieldCollector → 根字段生成
 *
 * 合并策略：
 * - 所有类型均由 ClassScanner 扫描发现，无显式声明入口
 * - 隐藏类型（hidden=true）在注册前被过滤
 *
 * @see \Maiscraft\GraphQL\TypeResolver::register() 类型注册入口
 * @see \Maiscraft\GraphQL\Driver\ClassScanner::scanTypes() 类型扫描
 * @see \Maiscraft\GraphQL\Metadata\MetadataInspector::isHiddenClass() 隐藏类型判断
 */
class TypeCollector
{
    /** DI 容器，用于获取 TypeResolver 单例 */
    private ContainerInterface $container;

    /** 类扫描器，用于从路径发现类型类 */
    private ClassScanner $scanner;

    /** 元数据检查器，用于判断隐藏类型 */
    private MetadataInspector $inspector;

    /**
     * @param ContainerInterface $container DI 容器
     * @param ClassScanner $scanner 类扫描器
     */
    public function __construct(ContainerInterface $container, ClassScanner $scanner)
    {
        $this->container = $container;
        $this->scanner = $scanner;
        $this->inspector = $container->has(MetadataInspector::class)
            ? $container->get(MetadataInspector::class)
            : new MetadataInspector();
    }

    /**
     * 通过容器获取 TypeResolver（单例）
     *
     * @return TypeResolver 类型解析器
     */
    private function typeResolver(): TypeResolver
    {
        return $this->container->get(TypeResolver::class);
    }

    /**
     * 收集并注册类型 —— 通过 ClassScanner 扫描路径发现类型类
     *
     * 工作流程：
     * 1. 通过 ClassScanner 扫描路径发现类型类（`#[Type]`/`#[Interface]`/`#[Union]`/Enum）
     * 2. 过滤隐藏类型（`#[Type(hidden: true)]`）
     * 3. 逐个调用 TypeResolver::register() 注册到类型系统
     *
     * @param array<string> $scanPaths 要扫描的目录路径列表
     */
    public function collect(array $scanPaths): void
    {
        $discoveredTypes = !empty($scanPaths) ? $this->scanner->scanTypes($scanPaths) : [];

        $typeResolver = $this->typeResolver();

        foreach ($discoveredTypes as $className) {
            if ($this->inspector->isHiddenClass($className)) {
                continue;
            }

            $typeResolver->register($className);
        }
    }
}