<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Type;

use GraphQL\Type\Definition\ScalarType;
use GraphQL\Utils\Utils;

/**
 * JSON 标量类型
 * 用于表示任意 JSON 数据（对象、数组等）
 */
class JsonType extends ScalarType
{
    public string $name = 'JSON';

    public ?string $description = 'Arbitrary JSON value';

    public function serialize(mixed $value): mixed
    {
        return $value;
    }

    public function parseValue(mixed $value): mixed
    {
        return $value;
    }

    public function parseLiteral(\GraphQL\Language\AST\Node $valueNode, ?array $variables = null): mixed
    {
        return match (true) {
            $valueNode instanceof \GraphQL\Language\AST\StringValueNode => $valueNode->value,
            $valueNode instanceof \GraphQL\Language\AST\IntValueNode => (int) $valueNode->value,
            $valueNode instanceof \GraphQL\Language\AST\FloatValueNode => (float) $valueNode->value,
            $valueNode instanceof \GraphQL\Language\AST\BooleanValueNode => $valueNode->value,
            $valueNode instanceof \GraphQL\Language\AST\NullValueNode => null,
            $valueNode instanceof \GraphQL\Language\AST\ListValueNode => array_map(
                fn($node) => $this->parseLiteral($node, $variables),
                iterator_to_array($valueNode->values)
            ),
            $valueNode instanceof \GraphQL\Language\AST\ObjectValueNode => array_reduce(
                iterator_to_array($valueNode->fields),
                fn(array $carry, \GraphQL\Language\AST\ObjectFieldNode $field) => array_merge(
                    $carry,
                    [$field->name->value => $this->parseLiteral($field->value, $variables)]
                ),
                []
            ),
            default => null,
        };
    }
}