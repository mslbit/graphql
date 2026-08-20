<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Type;

use GraphQL\Language\AST\BooleanValueNode;
use GraphQL\Language\AST\EnumValueNode;
use GraphQL\Language\AST\FloatValueNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\ListValueNode;
use GraphQL\Language\AST\NullValueNode;
use GraphQL\Language\AST\ObjectValueNode;
use GraphQL\Language\AST\ScalarValueNode;
use GraphQL\Language\AST\StringValueNode;

/**
 * JSON 标量
 *
 * 透传任意 JSON 可序列化值（数组/对象/标量）。
 */
class JsonScalar extends \GraphQL\Type\Definition\CustomScalarType
{
    public function __construct()
    {
        parent::__construct([
            'name' => 'JSON',
            'description' => '任意 JSON 值',
            'serialize' => static fn ($value) => $value,
            'parseValue' => static fn ($value) => $value,
            'parseLiteral' => static fn (\GraphQL\Language\AST\Node $valueNode, ?array $variables = null) => self::astToPhp($valueNode),
        ]);
    }

    /**
     * 将 GraphQL AST 字面量节点递归转为 PHP 值。
     */
    public static function astToPhp(\GraphQL\Language\AST\Node $node): mixed
    {
        if ($node instanceof ObjectValueNode) {
            $result = [];
            foreach ($node->fields as $field) {
                $result[$field->name->value] = self::astToPhp($field->value);
            }
            return $result;
        }
        if ($node instanceof ListValueNode) {
            return array_map(self::astToPhp(...), iterator_to_array($node->values));
        }
        if ($node instanceof StringValueNode) {
            return $node->value;
        }
        if ($node instanceof IntValueNode) {
            return (int) $node->value;
        }
        if ($node instanceof FloatValueNode) {
            return (float) $node->value;
        }
        if ($node instanceof BooleanValueNode) {
            return $node->value;
        }
        if ($node instanceof NullValueNode) {
            return null;
        }
        if ($node instanceof EnumValueNode) {
            return $node->value;
        }
        return $node instanceof ScalarValueNode ? $node->value : null;
    }
}
