<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\TypeKind;

/**
 * 类型转换器工厂
 * 根据 TypeKind 选择对应的 TypeConverter
 */
class TypeConverterFactory
{
    /** @var array<string, TypeConverterInterface> */
    private static array $converters = [];

    /**
     * 根据 TypeKind 创建对应的转换器
     */
    public static function create(TypeKind $kind, ContainerInterface $container): TypeConverterInterface
    {
        if (!isset(self::$converters[$kind->value])) {
            self::$converters[$kind->value] = match ($kind) {
                TypeKind::ENUM => new EnumTypeConverter(),
                TypeKind::OBJECT => new ObjectTypeConverter(),
                TypeKind::INPUT_OBJECT => new InputTypeConverter(),
                TypeKind::SCALAR => throw new \InvalidArgumentException(
                    'Scalar types do not need a converter'
                ),
            };
        }

        return self::$converters[$kind->value];
    }

    /**
     * 注册自定义转换器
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
