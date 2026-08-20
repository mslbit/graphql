<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Type;

use GraphQL\Language\AST\StringValueNode;

/**
 * DateTime 标量
 *
 * 序列化：\DateTimeInterface -> ISO8601 字符串
 * 解析：字符串 -> \DateTimeImmutable
 *
 * 架构中的位置：
 * - 位于 Type 目录，是引擎内置的自定义标量
 * - 继承 webonyx/graphql-php CustomScalarType，实现 DateTime 的序列化/解析
 * - 框架无关，可在任意使用本引擎的项目中复用
 *
 * 使用示例：
 * ```php
 * // 在 Schema 中使用
 * type User { createdAt: DateTime! }
 *
 * // 解析输入
 * $dateTime = $scalar->parseValue('2024-01-01T00:00:00Z');
 * // 返回 \DateTimeImmutable 实例
 *
 * // 序列化输出
 * $string = $scalar->serialize($dateTime);
 * // 返回 ISO8601 字符串，如 "2024-01-01T00:00:00+00:00"
 * ```
 *
 * @see \GraphQL\Type\Definition\CustomScalarType 父类
 * @see DefaultScalars 默认标量聚合
 */
class DateTimeScalar extends \GraphQL\Type\Definition\CustomScalarType
{
    /**
     * 构造 DateTime 标量
     *
     * 定义三个回调：
     * - serialize：PHP → 客户端（\DateTimeInterface → ISO8601 字符串）
     * - parseValue：客户端变量 → PHP（字符串 → \DateTimeImmutable）
     * - parseLiteral：客户端字面量 → PHP（AST 节点 → \DateTimeImmutable）
     */
    public function __construct()
    {
        parent::__construct([
            'name' => 'DateTime',
            'description' => 'ISO8601 日期时间字符串',
            'serialize' => static function ($value): string {
                // 已是 DateTimeInterface 直接格式化
                if ($value instanceof \DateTimeInterface) {
                    return $value->format(\DateTimeInterface::ATOM);
                }

                // 否则尝试从字符串构造后格式化
                return (new \DateTimeImmutable((string) $value))->format(\DateTimeInterface::ATOM);
            },
            // 变量输入：字符串直接构造 DateTimeImmutable
            'parseValue' => static fn ($value): \DateTimeImmutable => new \DateTimeImmutable((string) $value),
            // 字面量输入：仅接受字符串字面量节点
            'parseLiteral' => static function (\GraphQL\Language\AST\Node $valueNode, ?array $variables = null): \DateTimeImmutable {
                if (!$valueNode instanceof StringValueNode) {
                    throw new \UnexpectedValueException('DateTime 必须为字符串');
                }

                return new \DateTimeImmutable($valueNode->value);
            },
        ]);
    }
}
