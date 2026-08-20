<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Annotation\Field;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 接口类型转换器 —— 将 PHP interface 转换为 GraphQL InterfaceType
 *
 * 扫描 interface 的方法（getXxx/isXxx）和 public 属性生成字段，
 * 自动绑定 resolveType（通过 `#[Type]` 注解或类名匹配）。
 *
 * 使用示例：
 * ```php
 * #[GraphqlInterface]
 * interface Node {
 *     public function getId(): string;
 * }
 *
 * #[Type]
 * class UserDto implements Node {
 *     public function getId(): string { return $this->id; }
 * }
 * // → GraphQL: interface Node { id: String! }
 * //   User implements Node
 * ```
 *
 * @see TypeConverterInterface 策略接口
 * @see \Maiscraft\GraphQL\Annotation\GraphqlInterface 接口注解
 */
class InterfaceTypeConverter implements TypeConverterInterface
{
    use \Maiscraft\GraphQL\ReflectionHelper;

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
     * @return bool 仅支持 INTERFACE
     */
    public function supports(TypeKind $kind): bool
    {
        return $kind === TypeKind::INTERFACE;
    }

    /**
     * 将 PHP interface 转换为 GraphQL InterfaceType
     *
     * @param string $className PHP interface 类名
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type InterfaceType 实例
     */
    public function convert(string $className, TypeResolver $typeResolver): Type
    {
        $reflection = new \ReflectionClass($className);
        $annotation = $this->readInterfaceAnnotation($reflection);

        $typeName = ($annotation?->name) ?: $reflection->getShortName();

        return new InterfaceType([
            'name' => $typeName,
            'description' => $annotation?->description,
            'fields' => fn() => $this->collectInterfaceFields($className, $typeResolver),
            'resolveType' => fn($objectValue) => $this->resolveType($objectValue, $typeResolver),
        ]);
    }

    /**
     * 收集接口字段 —— 从 getter 方法和 public 属性收集
     *
     * @param string $className PHP interface 类名
     * @param TypeResolver $typeResolver 类型解析器
     * @return array<string, array> 字段名 => 字段配置
     */
    private function collectInterfaceFields(string $className, TypeResolver $typeResolver): array
    {
        $fields = [];
        $reflection = new \ReflectionClass($className);
        $typeMapper = $typeResolver->getContainer()->get(PhpTypeMapper::class);

        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $methodName = $method->getName();
            if (str_starts_with($methodName, '__')) {
                continue;
            }

            if ($this->inspector->isHiddenMethod($method)) {
                continue;
            }

            $fieldName = $this->getterToFieldName($methodName);
            if ($fieldName === null) {
                continue;
            }

            $fieldAnnotation = $this->inspector->readFieldAnnotation($method);
            $fieldName = $fieldAnnotation?->name ?: $fieldName;

            $fields[$fieldName] = [
                'type' => $this->mapFieldType($method->getReturnType(), $fieldAnnotation, $typeMapper, $typeResolver),
                'description' => $fieldAnnotation?->description,
            ];
        }

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($this->inspector->isHiddenProperty($property)) {
                continue;
            }

            $fieldName = $property->getName();
            if (isset($fields[$fieldName])) {
                continue;
            }

            $fieldAnnotation = $this->inspector->readFieldAnnotation($property);
            $fieldName = $fieldAnnotation?->name ?: $fieldName;

            $fields[$fieldName] = [
                'type' => $this->mapFieldType($property->getType(), $fieldAnnotation, $typeMapper, $typeResolver),
                'description' => $fieldAnnotation?->description,
            ];
        }

        return $fields;
    }

    /**
     * 映射接口字段类型 —— 将 PHP 反射类型转换为 GraphQL Type
     *
     * @param \ReflectionType|null $refType PHP 反射类型
     * @param Field|null $fieldAnnotation 字段注解
     * @param PhpTypeMapper $typeMapper 类型映射器
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type GraphQL Type
     */
    private function mapFieldType(?\ReflectionType $refType, ?Field $fieldAnnotation, PhpTypeMapper $typeMapper, TypeResolver $typeResolver): Type
    {
        $namedType = $refType !== null ? $this->unwrapToNamedType($refType) : null;

        if ($namedType !== null && $typeResolver->isRegistrable($namedType->getName())) {
            $innerClassName = $namedType->getName();
            $shortName = $typeResolver->getShortName($innerClassName);
            $nonNull = !$refType->allowsNull();

            $typeResolver->register($innerClassName, asInput: false);

            return $typeMapper->resolve($shortName . ($nonNull ? '!' : ''));
        }

        return $typeMapper->mapReturnType($refType, $fieldAnnotation);
    }

    /**
     * 运行时类型解析 —— 根据实际对象值确定具体的 ObjectType
     *
     * GraphQL InterfaceType 需要此回调来确定运行时值属于哪个具体类型。
     *
     * @param mixed $objectValue 实际的对象值
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type|null 对应的 ObjectType 或 null
     */
    private function resolveType(mixed $objectValue, TypeResolver $typeResolver): ?Type
    {
        if (!is_object($objectValue)) {
            return null;
        }

        $className = $objectValue::class;
        $shortName = $typeResolver->getShortName($className);
        $registry = $typeResolver->getTypeRegistry();

        if ($registry->has($shortName)) {
            return $registry->get($shortName);
        }

        $mappedClass = $registry->getClassName($shortName);
        if ($mappedClass !== null) {
            $typeResolver->register($mappedClass);
            return $registry->get($shortName);
        }

        return null;
    }

    /**
     * 读取 `#[GraphqlInterface]` 注解
     */
    private function readInterfaceAnnotation(\ReflectionClass $reflection): ?object
    {
        return $this->inspector->readInterfaceAnnotation($reflection);
    }

    /**
     * 将 getter 方法名转换为 GraphQL 字段名
     *
     * - `getXxx()` → `xxx`（camelCase → snake_case）
     * - `isXxx()` → `is_xxx`
     * - 其他 → null
     */
    private function getterToFieldName(string $methodName): ?string
    {
        if (str_starts_with($methodName, 'get')) {
            $name = substr($methodName, 3);
            if ($name === '') {
                return null;
            }
            return $this->camelToSnake(lcfirst($name));
        }

        if (str_starts_with($methodName, 'is')) {
            $name = substr($methodName, 2);
            if ($name === '') {
                return null;
            }
            return 'is_' . $this->camelToSnake(lcfirst($name));
        }

        return null;
    }
}