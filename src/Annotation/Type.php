<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * Type 注解 —— 标记 PHP class 为 GraphQL ObjectType / InputObjectType / EnumType
 *
 * 用法：
 * ```php
 * #[Type(name: 'User', description: '用户类型')]
 * class UserDto { ... }
 *
 * #[Type(hidden: true)]  // 不暴露到 Schema，仅用于内部
 * class InternalDto { ... }
 * ```
 *
 * `as` 属性用于声明类型的用途（如 'input'、'output'），目前主要靠 TypeResolver 自动判断。
 */
#[Attribute(Attribute::TARGET_CLASS)]
class Type extends Annotation
{
    /**
     * @param string $name GraphQL 类型名（空时用类短名）
     * @param string $description 类型描述
     * @param string $as 类型用途标记（如 'input'、'output'）
     * @param bool $hidden 是否从 Schema 隐藏
     */
    public function __construct(
        public string $name = '',
        public string $description = '',
        public string $as = '',
        public bool $hidden = false,
    ) {}
}
