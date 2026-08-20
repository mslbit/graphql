<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * Query 注解 —— 标记方法为 GraphQL Query 字段
 *
 * 用法：
 * ```php
 * #[Query(name: 'users', description: '获取用户列表')]
 * public function users(): array { ... }
 * ```
 *
 * 认证通过 `#[Guard]` 注解控制：有 `#[Guard]` = 需认证，无 `#[Guard]` = 公开
 */
#[Attribute(Attribute::TARGET_METHOD)]
class Query extends Annotation
{
    /**
     * @param string $name GraphQL 字段名（空时用方法名）
     * @param string $description 字段描述
     * @param string|null $type 显式声明返回 GraphQL 类型（空时从 PHP 返回类型推导）
     */
    public function __construct(
        public string $name = '',
        public string $description = '',
        public ?string $type = null,
    ) {}
}
