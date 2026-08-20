<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL;

use GraphQL\Executor\Executor;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\WrappingType;

/**
 * 默认字段解析器
 *
 * 解析顺序：
 * 1. 数组：直接按键名取值
 * 2. 非对象非数组：返回 null
 * 3. get* 方法：如字段 content_count 尝试 getContentCount()（含 __call 兜底）
 * 4. is* 方法：如字段 is_active 尝试 isActive()
 * 5. 属性兜底：字段名即属性名（snake_case），getter 返回 null 时使用
 * 6. 以上均不命中：返回 null
 *
 * BackedEnum 处理：
 * - 字段 returnType 为 EnumType → 返回 enum 对象，交由 EnumType::serialize 处理
 * - 字段 returnType 为标量 → 返回 enum->value（标量值）
 */
class DefaultFieldResolver
{
    public function __invoke($objectValue, $args, $context, $info)
    {
        $fieldName = $info->fieldName;

        if (is_array($objectValue)) {
            return $objectValue[$fieldName] ?? null;
        }

        if (!is_object($objectValue)) {
            return null;
        }

        $camelCase = lcfirst(str_replace('_', '', ucwords($fieldName, '_')));

        $value = null;

        $getter = 'get' . ucfirst($camelCase);
        if (is_callable([$objectValue, $getter])) {
            $value = $objectValue->$getter();

        }

        if ($value === null) {
            $isser = 'is' . ucfirst($camelCase);
            if (is_callable([$objectValue, $isser])) {
                $value = $objectValue->$isser();
            }
        }

        if ($value === null && property_exists($objectValue, $fieldName)) {
            $value = $objectValue->$fieldName;
        }

        if ($value === null) {
            return null;
        }

        return $this->resolveEnum($value, $info);
    }

    private function resolveEnum(mixed $value, $info): mixed
    {
        if (!$value instanceof \BackedEnum) {
            return $value;
        }

        $returnType = $info->returnType;
        while ($returnType instanceof WrappingType) {
            $returnType = $returnType->getWrappedType();
        }

        if ($returnType instanceof EnumType) {
            return $value;
        }

        return $value->value;
    }
}
