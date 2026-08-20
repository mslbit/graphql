<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 类型转换器策略接口 —— 每种 TypeKind 对应一个实现
 *
 * 职责：将 PHP 类名转换为 webonyx/graphql-php 的 Type 实例。
 * 转换器只做"转换"，类型注册由 TypeResolver 负责。
 *
 * 实现类：
 * - EnumTypeConverter（PHP enum → GraphQL EnumType）
 * - ObjectTypeConverter（PHP class → GraphQL ObjectType）
 * - InputTypeConverter（PHP class → GraphQL InputObjectType）
 * - InterfaceTypeConverter（PHP interface → GraphQL InterfaceType）
 * - UnionTypeConverter（PHP class → GraphQL UnionType）
 *
 * @see TypeConverterFactory 创建转换器的工厂
 * @see TypeKind 类型种类枚举
 */
interface TypeConverterInterface
{
    /**
     * 是否支持该 TypeKind
     *
     * @param TypeKind $kind 类型种类
     * @return bool true 表示此转换器可以处理该类型
     */
    public function supports(TypeKind $kind): bool;

    /**
     * 将 PHP 类名转换为 GraphQL Type
     *
     * @param string $className PHP 类名
     * @param TypeResolver $typeResolver 类型解析器（用于注册引用的类型）
     * @return Type webonyx/graphql-php Type 实例
     */
    public function convert(string $className, TypeResolver $typeResolver): Type;
}