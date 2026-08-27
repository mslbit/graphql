<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Collector;

use Maiscraft\GraphQL\Annotation\Arg;
use Maiscraft\GraphQL\Annotation\Mutation;
use Maiscraft\GraphQL\Annotation\Query;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Driver\ClassScanner;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\ReflectionHelper;
use Maiscraft\GraphQL\Service\TypeRegistrationService;

use Maiscraft\GraphQL\TypeResolver;
use ReflectionMethod;

/**
 * Resolver 收集器 —— 阶段 3：收集 Resolver 类并注册方法签名中引用的类型
 *
 * 职责：
 * 1. 通过 ClassScanner 扫描路径发现 Resolver 类
 * 2. 遍历所有 Resolver 类的所有 public 方法
 * 3. 对每个带 `#[Query]` / `#[Mutation]` 注解的方法，注册其签名中引用的类型：
 *    - `#[Query(type:)]` / `#[Mutation(type:)]` 显式声明的返回类型
 *    - 方法返回值类型（ReflectionMethod::getReturnType()）
 *    - 每个参数的类型（作为 Input 注册）
 *    - `#[Arg(type:)]` 显式声明的参数类型
 *
 * 在四阶段收集流程中的位置：
 * - 阶段 1：MiddlewareCollector → 中间件收集
 * - 阶段 2：TypeCollector → 基础类型注册
 * - 阶段 3（本收集器）：Resolver 类型注册 ← 依赖阶段 2 完成基础类型注册
 * - 阶段 4：RootFieldCollector → 根字段生成
 *
 * 类型注册策略：
 * - 返回值类型 → `TypeResolver::register()` 作为输出类型
 * - 参数类型 → `TypeResolver::register(asInput: true)` 作为输入类型
 * - 显式声明的类型字符串 → `ensureRegisteredByTypeName()` 解析基础类型名后注册
 *
 * @see \Maiscraft\GraphQL\TypeResolver::register() 类型注册入口
 * @see \Maiscraft\GraphQL\Driver\ClassScanner::scanResolvers() Resolver 扫描
 * @see \Maiscraft\GraphQL\Annotation\Query 查询注解
 * @see \Maiscraft\GraphQL\Annotation\Mutation 变更注解
 * @see \Maiscraft\GraphQL\Annotation\Arg 参数注解
 */
class ResolverCollector
{
    use ReflectionHelper;

    /** DI 容器，用于获取 TypeResolver 单例 */
    private ContainerInterface $container;

    /** 类扫描器，用于从路径发现 Resolver 类 */
    private ClassScanner $scanner;

    /** 元数据检查器，用于判断隐藏类型 */
    private MetadataInspector $inspector;

    /** 类型注册服务，用于 ensureRegisteredByTypeName 和分页类型自动注册 */
    private TypeRegistrationService $typeRegistrationService;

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
        $this->typeRegistrationService = new TypeRegistrationService($container, $this->inspector);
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
     * 收集 Resolver 类并注册方法签名中引用的类型，同时返回发现的 Resolver 类名列表
     *
     * 工作流程：
     * 1. 通过 ClassScanner 扫描路径发现 Resolver 类
     * 2. 遍历所有 Resolver 类的所有 public 方法
     * 3. 对每个带 `#[Query]` / `#[Mutation]` 注解的方法调用 registerMethodTypes()
     *
     * @param array<string> $scanPaths 要扫描的目录路径列表
     * @return array<string> 发现的 Resolver 类名数组
     */
    public function collect(array $scanPaths): array
    {
        $discoveredResolvers = !empty($scanPaths) ? $this->scanner->scanResolvers($scanPaths) : [];

        $allResolvers = array_values(array_unique($discoveredResolvers));

        foreach ($allResolvers as $resolverClass) {
            if (!class_exists($resolverClass)) {
                continue;
            }

            $reflection = new \ReflectionClass($resolverClass);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $hasQuery = !empty($method->getAttributes(Query::class));
                $hasMutation = !empty($method->getAttributes(Mutation::class));

                if (!$hasQuery && !$hasMutation) {
                    continue;
                }

                $this->registerMethodTypes($method);
            }
        }

        return $allResolvers;
    }

    /**
     * 注册方法签名中引用的所有类型
     *
     * 扫描方法的返回值类型和所有参数类型，将引用的自定义类型注册到 TypeResolver。
     * 同时处理 `#[Query]` / `#[Mutation]` 注解中显式声明的 type，以及 `#[Arg]` 注解中的 type。
     *
     * 注册规则：
     * 1. `#[Query(type:)]` / `#[Mutation(type:)]` 显式声明的类型 → ensureRegisteredByTypeName()
     * 2. 方法返回值类型 → TypeResolver::register() 作为输出类型
     * 3. 每个参数类型 → TypeResolver::register(asInput: true) 作为输入类型
     * 4. `#[Arg(type:)]` 显式声明的类型 → ensureRegisteredByTypeName(asInput: true)
     *
     * @param ReflectionMethod $method 要扫描的方法
     */
    private function registerMethodTypes(ReflectionMethod $method): void
    {
        $queryAnnotation = null;
        $mutationAnnotation = null;

        foreach ($method->getAttributes(Query::class) as $attr) {
            $queryAnnotation = $attr->newInstance();
            break;
        }

        foreach ($method->getAttributes(Mutation::class) as $attr) {
            $mutationAnnotation = $attr->newInstance();
            break;
        }

        $annotationType = $queryAnnotation?->type ?? $mutationAnnotation?->type ?? null;
        if ($annotationType !== null && $annotationType !== '') {
            $this->typeRegistrationService->ensureRegisteredByTypeName($annotationType);
        }

        $returnType = $method->getReturnType();
        if ($returnType !== null) {
            $namedType = $this->unwrapToNamedType($returnType);
            if ($namedType !== null) {
                $this->typeResolver()->register($namedType->getName());
            }
        }

        foreach ($method->getParameters() as $param) {
            $paramType = $param->getType();
            if ($paramType !== null) {
                $namedType = $this->unwrapToNamedType($paramType);
                if ($namedType !== null
                    && !$namedType->isBuiltin()
                    && !interface_exists($namedType->getName())
                    && $this->typeResolver()->isRegistrable($namedType->getName())) {
                    $this->typeResolver()->register($namedType->getName(), asInput: true);
                }
            }

            $argAnnotation = null;
            foreach ($param->getAttributes(Arg::class) as $attr) {
                $argAnnotation = $attr->newInstance();
                break;
            }

            if ($argAnnotation?->type !== null && $argAnnotation->type !== '') {
                $this->typeRegistrationService->ensureRegisteredByTypeName($argAnnotation->type, asInput: true);
            }
        }
    }

}
