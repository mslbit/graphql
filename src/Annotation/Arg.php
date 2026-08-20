<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * Arg 注解 —— 标记方法参数为 GraphQL 字段参数
 *
 * 用法：
 * ```php
 * #[Query]
 * public function user(#[Arg(type: 'ID!')] string $id): UserDto { ... }
 * ```
 *
 * 可覆盖参数名、类型和描述。不标注时自动从 PHP 参数类型推导。
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
class Arg extends Annotation
{
    /**
     * @param string $name GraphQL 参数名（空时用 PHP 参数名）
     * @param string|null $type 显式声明 GraphQL 类型（空时从 PHP 类型推导）
     * @param string|null $description 参数描述
     */
    public function __construct(
        public string $name = '',
        public ?string $type = null,
        public ?string $description = null,
    ) {}
}
