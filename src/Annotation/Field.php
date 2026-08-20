<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * Field 注解 —— 标记类成员为 GraphQL 字段
 *
 * 可标注在方法、属性、构造函数参数上。用于覆盖默认的字段名、类型、描述，或隐藏字段。
 *
 * 用法：
 * ```php
 * #[Type]
 * class UserDto {
 *     public function __construct(
 *         private string $id,
 *         #[Field(name: 'display_name')] private string $name,
 *         #[Field(hidden: true)] private string $email,
 *     ) {}
 * }
 * ```
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
class Field extends Annotation
{
    /**
     * @param string|null $name 覆盖字段名（默认由 class 成员名推导）
     * @param string|null $type 覆盖字段 GraphQL 类型（默认由 PHP 类型推导）
     * @param string|null $description 字段描述
     * @param bool $hidden 是否从 Schema 隐藏该字段
     */
    public function __construct(
        public ?string $name = null,
        public ?string $type = null,
        public ?string $description = null,
        public bool $hidden = false,
    ) {}
}
