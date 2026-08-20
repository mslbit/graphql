<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Resolver;

use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\ReflectionHelper;
use Maiscraft\GraphQL\TypeResolver;
use ReflectionMethod;

/**
 * 返回类型解析器 —— 解析字段的返回 GraphQL 类型
 *
 * 职责：
 * 根据方法注解和反射类型，确定 GraphQL 字段的返回类型。
 * 解析优先级：`#[Query(type:)]` / `#[Mutation(type:)]` 显式声明 > 方法 returnType > 抛错。
 *
 * 架构中的位置：
 * - 位于 Resolver 目录，由 RootFieldCollector 在构建字段配置时调用
 * - 解耦了原 RootFieldConverter 中的类型解析逻辑，使 ReturnTypeResolver 成为唯一决策点
 *
 * 解析规则：
 * 1. 注解 type 非空 → 用 PhpTypeMapper::resolve($annotation->type) 解析
 * 2. 注解 type 为空且方法有 returnType → 用 PhpTypeMapper::mapReturnType($returnType, $annotation) 解析
 * 3. 注解 type 与 returnType 推导结果不一致 → 抛 RuntimeException（启动期报错）
 * 4. 两者都无 → 抛 RuntimeException
 *
 * 使用示例：
 * ```php
 * $resolver = new ReturnTypeResolver($container);
 * $type = $resolver->resolve($method, $queryAnnotation);
 * $typeName = $resolver->getReturnTypeName($method, $queryAnnotation);
 * ```
 *
 * @see \Maiscraft\GraphQL\Mapper\PhpTypeMapper PHP→GraphQL 类型映射器
 * @see \Maiscraft\GraphQL\Collector\RootFieldCollector 调用此解析器的收集器
 */
class ReturnTypeResolver
{
    use ReflectionHelper;

    /** DI 容器，用于获取 PhpTypeMapper / TypeResolver 单例 */
    private ContainerInterface $container;

    private MetadataInspector $inspector;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
        $this->inspector = $container->has(MetadataInspector::class)
            ? $container->get(MetadataInspector::class)
            : new MetadataInspector();
    }

    /**
     * 通过容器获取 PhpTypeMapper（单例）
     *
     * @return PhpTypeMapper PHP→GraphQL 类型映射器
     */
    private function typeMapper(): PhpTypeMapper
    {
        return $this->container->get(PhpTypeMapper::class);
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
     * 解析方法的返回 GraphQL 类型 —— 唯一决策点
     *
     * 解析优先级：
     * 1. 注解 type 非空 → 用 PhpTypeMapper::resolve() 解析
     * 2. 注解 type 为空且方法有 returnType → 用 PhpTypeMapper::mapReturnType() 解析
     * 3. 两者都有且注解 type 与 returnType 推导结果不一致 → 抛 RuntimeException
     * 4. 两者都无 → 抛 RuntimeException
     *
     * @param ReflectionMethod $method 方法反射
     * @param object $annotation 字段注解实例（#[Query] 或 #[Mutation]），含 type 属性
     * @return Type GraphQL 类型实例
     * @throws \RuntimeException 当无法确定返回类型或注解与反射类型冲突时
     */
    public function resolve(ReflectionMethod $method, object $annotation): Type
    {
        $annotationType = $annotation->type ?? null;
        $returnType = $method->getReturnType();

        $hasAnnotationType = $annotationType !== null && $annotationType !== '';
        $hasReturnType = $returnType !== null;

        if ($hasAnnotationType) {
            $resolvedType = $annotationType;
            if (preg_match('/^Pagination<(\w+)>$/', $annotationType, $m)) {
                $resolvedType = $m[1] . 'Pagination';
            } elseif (preg_match('/^SimplePagination<(\w+)>$/', $annotationType, $m)) {
                $resolvedType = $m[1] . 'SimplePagination';
            } elseif (preg_match('/^CursorPagination<(\w+)>$/', $annotationType, $m)) {
                $resolvedType = $m[1] . 'Connection';
            }
            $fromAnnotation = $this->typeMapper()->resolve($resolvedType);

            if ($hasReturnType) {
                $namedType = $this->unwrapToNamedType($returnType);
                if ($namedType !== null) {
                    $phpType = $namedType->getName();
                    if ($this->typeResolver()->isRegistrable($phpType)
                        && ($this->inspector->isGraphqlType($phpType) || $this->typeResolver()->isEnum($phpType))) {
                        if ($this->inspector->isGraphqlType($phpType)) {
                            $reflClass = new \ReflectionClass($phpType);
                            $typeAnnotation = $this->inspector->readTypeAnnotation($reflClass);
                            $graphqlTypeName = ($typeAnnotation !== null && !empty($typeAnnotation->name))
                                ? $typeAnnotation->name
                                : $this->typeResolver()->getShortName($phpType);
                        } else {
                            $graphqlTypeName = $this->typeResolver()->getShortName($phpType);
                        }
                        $annotationBaseName = $this->extractBaseTypeName($annotationType);
                        if (strcasecmp($annotationBaseName, $graphqlTypeName) !== 0) {
                            throw new \RuntimeException(
                                sprintf(
                                    '返回类型冲突：方法 %s::%s 的注解 type="%s" 与 returnType="%s" 推导结果不一致',
                                    $method->getDeclaringClass()->getName(),
                                    $method->getName(),
                                    $annotationType,
                                    $graphqlTypeName
                                )
                            );
                        }
                    }
                }
            }

            return $fromAnnotation;
        }

        if ($hasReturnType) {
            return $this->typeMapper()->mapReturnType($returnType, $annotation);
        }

        throw new \RuntimeException(
            sprintf(
                '无法确定返回类型：方法 %s::%s 既未通过注解声明 type，也无 returnType',
                $method->getDeclaringClass()->getName(),
                $method->getName()
            )
        );
    }

    /**
     * 获取返回类型名字符串 —— 供分页转换逻辑判断是否需要自动包装
     *
     * 返回类型名（如 "ProductPagination"），用于判断返回类型是否以 "Pagination" 结尾。
     * 优先使用注解 type 的基础类型名，其次使用反射类型的短名。
     *
     * @param ReflectionMethod $method 方法反射
     * @param object $annotation 字段注解实例
     * @return string 返回类型名字符串
     */
    public function getReturnTypeName(ReflectionMethod $method, object $annotation): string
    {
        $annotationType = $annotation->type ?? null;

        if ($annotationType !== null && $annotationType !== '') {
            if (preg_match('/^Pagination<(\w+)>$/', $annotationType, $m)) {
                return $annotationType;
            }
            if (preg_match('/^SimplePagination<(\w+)>$/', $annotationType, $m)) {
                return $annotationType;
            }
            if (preg_match('/^CursorPagination<(\w+)>$/', $annotationType, $m)) {
                return $annotationType;
            }
            return $this->extractBaseTypeName($annotationType);
        }

        $returnType = $method->getReturnType();
        if ($returnType !== null) {
            $namedType = $this->unwrapToNamedType($returnType);
            if ($namedType !== null) {
                $phpType = $namedType->getName();
                if ($this->typeResolver()->isRegistrable($phpType)) {
                    return $this->typeResolver()->getShortName($phpType);
                }
                return $phpType;
            }
        }

        return 'Unknown';
    }

    /**

     * 从反射类型提取基础类型名
     *
     * 解包联合类型后，取命名类型的短名或原始名。
     *
     * @param \ReflectionType $returnType 反射返回类型
     * @return string 基础类型名
     */
    private function extractReflectionBaseName(\ReflectionType $returnType): string
    {
        $namedType = $this->unwrapToNamedType($returnType);
        if ($namedType === null) {
            return 'mixed';
        }

        $phpType = $namedType->getName();
        if ($this->typeResolver()->isRegistrable($phpType)) {
            return $this->typeResolver()->getShortName($phpType);
        }

        return $phpType;
    }
}