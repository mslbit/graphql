<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 枚举类型转换器
 * PHP 8.1+ enum → GraphQL EnumType
 */
class EnumTypeConverter implements TypeConverterInterface
{
    private MetadataInspector $inspector;

    public function __construct()
    {
        $this->inspector = new MetadataInspector();
    }

    public function supports(TypeKind $kind): bool
    {
        return $kind === TypeKind::ENUM;
    }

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