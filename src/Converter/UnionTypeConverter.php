<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\Type;
use GraphQL\Type\Definition\UnionType;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 联合类型转换器 —— 将 PHP class 转换为 GraphQL UnionType
 *
 * 目标 class 需定义 `types()` 方法返回成员类型类名数组，
 * 可选定义 `resolveType($value)` 方法做运行时类型判定。
 *
 * 使用示例：
 * ```php
 * #[Union]
 * class SearchResult {
 *     public static function types(): array {
 *         return [UserDto::class, ProductDto::class, OrderDto::class];
 *     }
 *
 *     public static function resolveType($value): ?Type {
 *         return match(true) {
 *             $value instanceof UserDto => 'User',
 *             $value instanceof ProductDto => 'Product',
 *             $value instanceof OrderDto => 'Order',
 *             default => null,
 *         };
 *     }
 * }
 * // → GraphQL: union SearchResult = User | Product | Order
 * ```
 *
 * @see TypeConverterInterface 策略接口
 * @see \Maiscraft\GraphQL\Annotation\Union 联合类型注解
 */
class UnionTypeConverter implements TypeConverterInterface
{
    /** 元数据检查器 */
    private MetadataInspector $inspector;

    public function __construct()
    {
        $this->inspector = new MetadataInspector();
    }

    /**
     * 是否支持该 TypeKind
     *
     * @param TypeKind $kind 类型种类
     * @return bool 仅支持 UNION
     */
    public function supports(TypeKind $kind): bool
    {
        return $kind === TypeKind::UNION;
    }

    /**
     * 将 PHP class 转换为 GraphQL UnionType
     *
     * @param string $className PHP 类名（需定义 `types()` 方法）
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type UnionType 实例
     */
    public function convert(string $className, TypeResolver $typeResolver): Type
    {
        $reflection = new \ReflectionClass($className);
        $annotation = $this->readUnionAnnotation($reflection);

        $typeName = ($annotation?->name) ?: $reflection->getShortName();

        // 成员类型延迟解析（lazy callable）
        $memberTypes = fn() => $this->resolveMemberTypes($className, $typeResolver);

        // 可选的 resolveType 回调
        $resolveType = null;
        if ($reflection->hasMethod('resolveType')) {
            $instance = $reflection->newInstanceWithoutConstructor();
            $resolveType = fn($value) => $this->callResolveType($instance, $value, $typeResolver);
        }

        $config = [
            'name' => $typeName,
            'description' => $annotation?->description,
            'types' => $memberTypes,
        ];

        if ($resolveType !== null) {
            $config['resolveType'] = $resolveType;
        }

        return new UnionType($config);
    }

    /**
     * 解析联合类型的成员类型 —— 调用 `types()` 方法获取类名数组
     *
     * @param string $className 联合类型类名
     * @param TypeResolver $typeResolver 类型解析器
     * @return array<Type> GraphQL Type 实例数组
     * @throws \RuntimeException 当类未定义 `types()` 方法时
     */
    private function resolveMemberTypes(string $className, TypeResolver $typeResolver): array
    {
        $reflection = new \ReflectionClass($className);

        if (!$reflection->hasMethod('types')) {
            throw new \RuntimeException(
                sprintf('Union type class %s must define a types() method returning an array of type class names', $className)
            );
        }

        $instance = $reflection->newInstanceWithoutConstructor();
        $typeClassNames = $instance->types();

        $types = [];
        foreach ($typeClassNames as $typeClassName) {
            if (!class_exists($typeClassName)) {
                continue;
            }
            $typeResolver->register($typeClassName);
            $shortName = $typeResolver->getShortName($typeClassName);
            $type = $typeResolver->getTypeRegistry()->get($shortName);
            if ($type !== null) {
                $types[] = $type;
            }
        }

        return $types;
    }

    /**
     * 调用联合类型的 resolveType 方法 —— 运行时类型判定
     *
     * @param object $instance 联合类型实例
     * @param mixed $value 实际的对象值
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type|null 对应的 GraphQL Type 或 null
     */
    private function callResolveType(object $instance, mixed $value, TypeResolver $typeResolver): ?Type
    {
        $result = $instance->resolveType($value);

        if ($result instanceof Type) {
            return $result;
        }

        if (is_string($result)) {
            return $typeResolver->getTypeRegistry()->get($result);
        }

        if (is_object($value)) {
            $shortName = $typeResolver->getShortName($value::class);
            return $typeResolver->getTypeRegistry()->get($shortName);
        }

        return null;
    }

    /** 读取 `#[Union]` 注解 */
    private function readUnionAnnotation(\ReflectionClass $reflection): ?object
    {
        return $this->inspector->readUnionAnnotation($reflection);
    }
}