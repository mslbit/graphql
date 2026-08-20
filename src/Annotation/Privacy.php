<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 字段级访问控制 — 拒绝时返回 null 而非抛错
 *
 * 用法：
 * #[Field(type: 'String')]
 * #[Privacy(fn($root, $args, $ctx) => $ctx?->is_admin)]
 * public string $hiddenField;
 *
 * 或引用 Privacy 子类：
 * #[Privacy(AdminPrivacy::class)]
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
class Privacy extends Annotation
{
    /**
     * @param callable|string $policy 闭包或 Privacy 子类类名
     */
    public function __construct(
        public $policy = null,
    ) {
    }
}