<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Type;

use GraphQL\Language\AST\FloatValueNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\StringValueNode;

/**
 * Decimal 标量
 *
 * 以字符串形式序列化高精度十进制，避免浮点精度丢失（金额等场景）。
 *
 * 架构中的位置：
 * - 位于 Type 目录，是引擎内置的自定义标量
 * - 继承 webonyx/graphql-php CustomScalarType，实现 Decimal 的字符串透传
 * - 框架无关，可在任意使用本引擎的项目中复用
 *
 * 使用场景：
 * - 金额计算（避免 float 精度丢失）
 * - 高精度科学计算
 * - 与 bcmath、BCMath、GMP 等扩展配合使用
 *
 * 使用示例：
 * ```php
 * // 在 Schema 中使用
 * type Order { totalAmount: Decimal! }
 *
 * // 序列化输出
 * $string = $scalar->serialize('123.45678901234567890');
 * // 返回字符串 "123.45678901234567890"，精度完整保留
 * ```
 *
 * @see \GraphQL\Type\Definition\CustomScalarType 父类
 * @see DefaultScalars 默认标量聚合
 */
class DecimalScalar extends \GraphQL\Type\Definition\CustomScalarType
{
    /**
     * 构造 Decimal 标量
     *
     * 定义三个回调：
     * - serialize：PHP → 客户端（任意值 → 字符串）
     * - parseValue：客户端变量 → PHP（任意值 → 字符串）
     * - parseLiteral：客户端字面量 → PHP（AST 节点 → 字符串）
     */
    public function __construct()
    {
        parent::__construct([
            'name' => 'Decimal',
            'description' => '高精度十进制，序列化/传输为字符串',
            // 序列化：强制转字符串，避免 float 精度丢失
            'serialize' => static fn ($value): string => (string) $value,
            // 变量输入：强制转字符串
            'parseValue' => static fn ($value): string => (string) $value,
            // 字面量输入：接受字符串、整数、浮点字面量节点
            'parseLiteral' => static function (\GraphQL\Language\AST\Node $valueNode, ?array $variables = null): string {
                if ($valueNode instanceof StringValueNode
                    || $valueNode instanceof IntValueNode
                    || $valueNode instanceof FloatValueNode) {
                    return (string) $valueNode->value;
                }

                throw new \UnexpectedValueException('Decimal 必须为数值或数值字符串');
            },
        ]);
    }
}
