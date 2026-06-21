<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL;

use GraphQL\Executor\Executor;

/**
 * 默认字段解析器
 * 支持 get*、is* 方法名映射和 is_ 前缀字段名解析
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

        $getter = 'get' . ucfirst($camelCase);
        if (method_exists($objectValue, $getter)) {
            return $objectValue->$getter();
        }

        if (str_starts_with($fieldName, 'is_')) {
            $isserName = 'is' . ucfirst(substr($camelCase, 2));
            if (method_exists($objectValue, $isserName)) {
                return $objectValue->$isserName();
            }
        }

        $isser = 'is' . ucfirst($camelCase);
        if (method_exists($objectValue, $isser)) {
            return $objectValue->$isser();
        }

        if (property_exists($objectValue, $camelCase)) {
            return $objectValue->$camelCase;
        }

        if (property_exists($objectValue, $fieldName)) {
            return $objectValue->$fieldName;
        }

        return null;
    }
}
