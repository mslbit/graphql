<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Metadata;

use Maiscraft\GraphQL\Annotation\Arg;
use Maiscraft\GraphQL\Annotation\Field;
use Maiscraft\GraphQL\Annotation\GraphqlInterface as InterfaceAnnotation;
use Maiscraft\GraphQL\Annotation\Input;
use Maiscraft\GraphQL\Annotation\Privacy;
use Maiscraft\GraphQL\Annotation\Rules;
use Maiscraft\GraphQL\Annotation\Type;
use Maiscraft\GraphQL\Annotation\Union as UnionAnnotation;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use ReflectionParameter;

/**
 * GraphQL 元数据检查器
 *
 * 统一维护 hidden 等元数据判断逻辑，从反射对象读取注解信息。
 * 集中所有注解读取逻辑，避免在 Converter/Mapper 等多处重复实现。
 *
 * 架构中的位置：
 * - 位于 Metadata 目录，是引擎内注解读取的统一入口
 * - 由 Converter、Mapper、Scanner 等组件调用，读取类/方法/属性/参数上的注解
 * - 框架无关，纯反射 + PHP 8 Attribute，无外部依赖
 *
 * 提供的能力：
 * - hidden 判断：类/方法/属性/参数是否标记为 hidden
 * - 类型识别：类是否为 GraphQL Type/Interface/Union
 * - 注解读取：读取 #[Type]、#[Field]、#[Privacy]、#[Rules] 等注解实例
 *
 * 使用示例：
 * ```php
 * $inspector = new MetadataInspector();
 *
 * if ($inspector->isGraphqlType(UserOutput::class)) {
 *     $typeAnnotation = $inspector->readTypeAnnotation(new ReflectionClass(UserOutput::class));
 *     // ... 处理类型注解
 * }
 * ```
 *
 * @see \Maiscraft\GraphQL\Annotation\Type 类型注解
 * @see \Maiscraft\GraphQL\Annotation\Field 字段注解
 * @see \Maiscraft\GraphQL\Annotation\Privacy 隐私注解
 * @see \Maiscraft\GraphQL\Annotation\Rules 规则注解
 */
class MetadataInspector
{
    /**
     * 检查类是否为 hidden 类型（不生成 GraphQL Schema）
     *
     * 读取类上的 #[Type] 注解，若 hidden=true 则返回 true。
     *
     * @param string $className 类名
     * @return bool hidden 返回 true；类不存在或非 hidden 返回 false
     */
    public function isHiddenClass(string $className): bool
    {
        if (!class_exists($className)) {
            return false;
        }

        $reflection = new ReflectionClass($className);
        // 遍历 #[Type] 注解，检查 hidden 属性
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
     *
     * 读取方法上的 #[Field] 注解，若 hidden=true 则返回 true。
     *
     * @param ReflectionMethod $method 反射方法
     * @return bool hidden 返回 true，否则返回 false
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
     *
     * 读取属性上的 #[Field] 注解，若 hidden=true 则返回 true。
     *
     * @param ReflectionProperty $property 反射属性
     * @return bool hidden 返回 true，否则返回 false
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
     *
     * 读取参数上的 #[Field] 注解，若 hidden=true 则返回 true。
     *
     * @param ReflectionParameter $parameter 反射参数
     * @return bool hidden 返回 true，否则返回 false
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
     * 检查类是否为 GraphQL 类型
     *
     * 判断规则：
     * 1. 类自身有 #[Type] 且非 hidden → 是
     * 2. 类自身有 #[Type(hidden: true)] → 否
     * 3. 父链中有 #[Type] 且非 hidden → 是
     * 4. 其它 → 否
     *
     * @param string $className 类名
     * @return bool 是 GraphQL 类型返回 true，否则返回 false
     */
    public function isGraphqlType(string $className): bool
    {
        if (!class_exists($className)) {
            return false;
        }

        $reflection = new ReflectionClass($className);

        // 1 & 2：检查类自身的 #[Type] 注解
        foreach ($reflection->getAttributes(Type::class) as $attr) {
            $instance = $attr->newInstance();
            if ($instance->hidden) {
                return false; // 自身标记为 hidden，直接返回 false
            }
            return true; // 自身有 #[Type] 且非 hidden
        }

        // 3：沿父链查找 #[Type] 注解
        $parent = $reflection->getParentClass();
        while ($parent !== false) {
            foreach ($parent->getAttributes(Type::class) as $attr) {
                $instance = $attr->newInstance();
                if (!$instance->hidden) {
                    return true; // 父类有非 hidden 的 #[Type]
                }
            }
            $parent = $parent->getParentClass();
        }

        // 4：无匹配
        return false;
    }

    /**
     * 读取 #[Type] 注解实例
     *
     * @param ReflectionClass $reflection 反射类
     * @return Type|null 注解实例；无注解返回 null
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
     *
     * @param ReflectionMethod|ReflectionProperty $reflector 反射方法或属性
     * @return Field|null 注解实例；无注解返回 null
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
     *
     * @param ReflectionParameter $param 反射参数
     * @return Field|null 注解实例；无注解返回 null
     */
    public function readParamFieldAnnotation(ReflectionParameter $param): ?Field
    {
        foreach ($param->getAttributes(Field::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }

    /**
     * 检查类是否为 GraphQL Interface（有 #[Interface] 注解）
     *
     * @param string $className 类名
     * @return bool 是 GraphQL Interface 返回 true，否则返回 false
     */
    public function isGraphqlInterface(string $className): bool
    {
        if (!interface_exists($className)) {
            return false;
        }
        $reflection = new ReflectionClass($className);
        return !empty($reflection->getAttributes(InterfaceAnnotation::class));
    }

    /**
     * 检查类是否为 GraphQL Union（有 #[Union] 注解）
     *
     * @param string $className 类名
     * @return bool 是 GraphQL Union 返回 true，否则返回 false
     */
    public function isGraphqlUnion(string $className): bool
    {
        if (!class_exists($className)) {
            return false;
        }
        $reflection = new ReflectionClass($className);
        return !empty($reflection->getAttributes(UnionAnnotation::class));
    }

    /**
     * 读取 #[Interface] 注解实例
     *
     * @param ReflectionClass $reflection 反射类
     * @return InterfaceAnnotation|null 注解实例；无注解返回 null
     */
    public function readInterfaceAnnotation(ReflectionClass $reflection): ?InterfaceAnnotation
    {
        foreach ($reflection->getAttributes(InterfaceAnnotation::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }

    /**
     * 读取 #[Union] 注解实例
     *
     * @param ReflectionClass $reflection 反射类
     * @return UnionAnnotation|null 注解实例；无注解返回 null
     */
    public function readUnionAnnotation(ReflectionClass $reflection): ?UnionAnnotation
    {
        foreach ($reflection->getAttributes(UnionAnnotation::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }

    /**
     * 读取方法/属性/参数上的 #[Privacy] 注解实例
     *
     * Privacy 注解用于字段级权限控制，定义哪些用户可见该字段。
     *
     * @param ReflectionMethod|ReflectionProperty|ReflectionParameter $reflector 反射方法/属性/参数
     * @return Privacy|null 注解实例；无注解返回 null
     */
    public function readPrivacyAnnotation(ReflectionMethod|ReflectionProperty|ReflectionParameter $reflector): ?Privacy
    {
        foreach ($reflector->getAttributes(Privacy::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }

    /**
     * 读取属性/参数上的 #[Rules] 注解实例
     *
     * Rules 注解用于字段级验证规则，定义属性的校验规则。
     *
     * @param ReflectionProperty|ReflectionParameter $reflector 反射属性或参数
     * @return Rules|null 注解实例；无注解返回 null
     */
    public function readRulesAnnotation(ReflectionProperty|ReflectionParameter $reflector): ?Rules
    {
        foreach ($reflector->getAttributes(Rules::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }

    /**
     * 读取方法上的指定注解实例
     *
     * 通用注解读取方法，替代各组件中重复的 readAnnotation 逻辑。
     *
     * @param ReflectionMethod $method 反射方法
     * @param string $annotationClass 注解类名
     * @return object|null 注解实例或 null
     */
    public function readMethodAnnotation(ReflectionMethod $method, string $annotationClass): ?object
    {
        foreach ($method->getAttributes($annotationClass) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }

    public function readParameterArgAnnotation(ReflectionParameter $param): ?Arg
    {
        foreach ($param->getAttributes(Arg::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }

    /**
     * 读取方法/属性/参数上的 #[Input] 注解实例
     *
     * Input 注解用于控制字段在 Input 类型中的行为（排除、可选性等）。
     *
     * @param ReflectionMethod|ReflectionProperty|ReflectionParameter $reflector 反射方法/属性/参数
     * @return Input|null 注解实例；无注解返回 null
     */
    public function readInputAnnotation(ReflectionMethod|ReflectionProperty|ReflectionParameter $reflector): ?Input
    {
        foreach ($reflector->getAttributes(Input::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }
}
