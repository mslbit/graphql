<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Metadata;

use Maiscraft\GraphQL\Annotation\Field;
use Maiscraft\GraphQL\Annotation\Type;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use ReflectionParameter;

/**
 * GraphQL 元数据检查器
 * 统一维护 hidden 等元数据判断逻辑
 */
class MetadataInspector
{
    /**
     * 检查类是否为 hidden 类型（不生成 GraphQL Schema）
     */
    public function isHiddenClass(string $className): bool
    {
        if (!class_exists($className)) {
            return false;
        }

        $reflection = new ReflectionClass($className);
        foreach ($reflection->getAttributes(Type::class) as $attr) {
            $instance = $attr->newInstance();
            if ($instance->hidden) {
                return true;
            }
        }

        return false;
    }

    /**
     * 检查方法是否为 hidden 字段
     */
    public function isHiddenMethod(ReflectionMethod $method): bool
    {
        foreach ($method->getAttributes(Field::class) as $attr) {
            $instance = $attr->newInstance();
            if ($instance->hidden) {
                return true;
            }
        }

        return false;
    }

    /**
     * 检查属性是否为 hidden 字段
     */
    public function isHiddenProperty(ReflectionProperty $property): bool
    {
        foreach ($property->getAttributes(Field::class) as $attr) {
            $instance = $attr->newInstance();
            if ($instance->hidden) {
                return true;
            }
        }

        return false;
    }

    /**
     * 检查参数是否为 hidden 字段
     */
    public function isHiddenParameter(ReflectionParameter $parameter): bool
    {
        foreach ($parameter->getAttributes(Field::class) as $attr) {
            $instance = $attr->newInstance();
            if ($instance->hidden) {
                return true;
            }
        }

        return false;
    }

    /**
     * 检查类是否有 #[Type] 注解（非 hidden 的才算）
     */
    public function isGraphqlType(string $className): bool
    {
        if (!class_exists($className)) {
            return false;
        }

        $reflection = new ReflectionClass($className);
        $hasType = false;

        foreach ($reflection->getAttributes(Type::class) as $attr) {
            $instance = $attr->newInstance();
            if ($instance->hidden) {
                return false;
            }
            $hasType = true;
        }

        return $hasType;
    }

    /**
     * 读取 #[Type] 注解实例
     */
    public function readTypeAnnotation(ReflectionClass $reflection): ?Type
    {
        foreach ($reflection->getAttributes(Type::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }

    /**
     * 读取方法/属性上的 #[Field] 注解实例
     */
    public function readFieldAnnotation(ReflectionMethod|ReflectionProperty $reflector): ?Field
    {
        foreach ($reflector->getAttributes(Field::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }

    /**
     * 读取参数上的 #[Field] 注解实例
     */
    public function readParamFieldAnnotation(ReflectionParameter $param): ?Field
    {
        foreach ($param->getAttributes(Field::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }
}