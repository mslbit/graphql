<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL;

/**
 * 反射工具 trait
 * 消除 Converter/Mapper 间的重复代码
 */
trait ReflectionHelper
{
    private function camelToSnake(string $input): string
    {
        return strtolower(preg_replace('/[A-Z]/', '_$0', lcfirst($input)));
    }

    private function getConstructorParams(\ReflectionClass $reflection): array
    {
        $constructor = $reflection->getConstructor();
        return $constructor?->getParameters() ?? [];
    }

    private function unwrapToNamedType(\ReflectionType $type): ?\ReflectionNamedType
    {
        if ($type instanceof \ReflectionNamedType) {
            return $type;
        }
        if ($type instanceof \ReflectionUnionType) {
            foreach ($type->getTypes() as $t) {
                if ($t instanceof \ReflectionNamedType && $t->getName() !== 'null') {
                    return $t;
                }
            }
        }
        return null;
    }
}