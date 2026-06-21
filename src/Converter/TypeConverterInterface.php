<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 类型转换器策略接口
 * 每种 TypeKind 对应一个实现
 */
interface TypeConverterInterface
{
    /**
     * 是否支持该 TypeKind
     */
    public function supports(TypeKind $kind): bool;

    /**
     * 将 PHP 类名转换为 GraphQL Type
     */
    public function convert(string $className, TypeResolver $typeResolver): Type;
}