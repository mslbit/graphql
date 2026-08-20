<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\TypeKind;

/**
 * 类型转换器工厂 —— 根据 TypeKind 选择对应的 TypeConverter
 *
 * 采用静态缓存（单例模式），每种 TypeKind 只创建一次转换器实例。
 *
 * 支持的 TypeKind → Converter 映射：
 * - ENUM → EnumTypeConverter（PHP enum → GraphQL EnumType）
 * - OBJECT → ObjectTypeConverter（PHP class → GraphQL ObjectType）
 * - INPUT_OBJECT → InputTypeConverter（PHP class → GraphQL InputObjectType）
 * - INTERFACE → InterfaceTypeConverter（PHP interface → GraphQL InterfaceType）
 * - UNION → UnionTypeConverter（PHP class → GraphQL UnionType）
 * - SCALAR → 抛异常（标量类型不需要转换器）
 *
 * 使用示例：
 * ```php
 * $converter = TypeConverterFactory::create(TypeKind::OBJECT, $container);
 * $graphqlType = $converter->convert(MyClass::class, $typeResolver);
 * ```
 *
 * @see TypeConverterInterface 转换器接口
 * @see TypeKind 类型种类枚举
 */
class TypeConverterFactory
{
    /** @var array<string, TypeConverterInterface> 静态缓存，TypeKind value => 转换器实例 */
    private static array $converters = [];

    /**
     * 根据 TypeKind 创建对应的转换器（带缓存）
     *
     * @param TypeKind $kind 类型种类
     * @param ContainerInterface $container DI 容器
     * @return TypeConverterInterface 转换器实例
     * @throws \InvalidArgumentException 当 $kind 为 SCALAR 时
     */
    public static function create(TypeKind $kind, ContainerInterface $container): TypeConverterInterface
    {
        if (!isset(self::$converters[$kind->value])) {
            self::$converters[$kind->value] = match ($kind) {
                TypeKind::ENUM => new EnumTypeConverter(),
                TypeKind::OBJECT => new ObjectTypeConverter(),
                TypeKind::INPUT_OBJECT => new InputTypeConverter(),
                TypeKind::INTERFACE => new InterfaceTypeConverter(),
                TypeKind::UNION => new UnionTypeConverter(),
                TypeKind::SCALAR => throw new \InvalidArgumentException(
                    'Scalar types do not need a converter'
                ),
            };
        }

        return self::$converters[$kind->value];
    }

    /**
     * 注册自定义转换器 —— 替换指定 TypeKind 的默认转换器
     *
     * 遍历所有 TypeKind，若转换器声明支持（`supports()` 返回 true）则注册。
     *
     * @param TypeConverterInterface $converter 自定义转换器
     */
    public static function register(TypeConverterInterface $converter): void
    {
        foreach (TypeKind::cases() as $kind) {
            if ($converter->supports($kind)) {
                self::$converters[$kind->value] = $converter;
            }
        }
    }
}
