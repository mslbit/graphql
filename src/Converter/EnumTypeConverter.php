<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 枚举类型转换器 —— 将 PHP 8.1+ enum 转换为 GraphQL EnumType
 *
 * 读取 enum 的所有 case，生成 GraphQL EnumType。
 * - BackedEnum → 用 backing value 作为 GraphQL 值
 * - UnitEnum → 用 case name 作为 GraphQL 值
 *
 * 使用示例：
 * ```php
 * #[Type]
 * enum OrderStatus: string {
 *     case PENDING = 'pending';
 *     case COMPLETED = 'completed';
 * }
 * // → GraphQL: enum OrderStatus { PENDING COMPLETED }
 * ```
 *
 * @see TypeConverterInterface 策略接口
 */
class EnumTypeConverter implements TypeConverterInterface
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
     * @return bool 仅支持 ENUM
     */
    public function supports(TypeKind $kind): bool
    {
        return $kind === TypeKind::ENUM;
    }

    /**
     * 将 PHP enum 转换为 GraphQL EnumType
     *
     * @param string $className PHP enum 类名
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type EnumType 实例
     */
    public function convert(string $className, TypeResolver $typeResolver): Type
    {
        $reflection = new \ReflectionClass($className);
        $annotation = $this->inspector->readTypeAnnotation($reflection);
        $typeName = ($annotation?->name) ?: $reflection->getShortName();

        $values = [];
        $enumReflection = new \ReflectionEnum($className);
        foreach ($enumReflection->getCases() as $case) {
            $values[$case->getName()] = [
                'value' => $enumReflection->isBacked()
                    ? $case->getBackingValue()
                    : $case->getName(),
            ];
        }

        return new EnumType([
            'name' => $typeName,
            'description' => $annotation?->description,
            'values' => $values,
        ]);
    }
}