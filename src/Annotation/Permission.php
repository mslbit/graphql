<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 权限检查注解（支持标注在类与方法上）
 *
 * 标注在 Resolver 类上时：作为该类所有字段的「默认权限集」。
 * 标注在 Resolver 方法上时：与类级权限合并。
 *
 * 授权流程：
 * - policy 为 null → 用容器中 AuthorizeResourceInterface 默认实现
 * - policy 不为 null → 从容器获取指定策略类，调 authorize(userId, args)
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class Permission extends Annotation
{
    public array $args;

    public ?string $policy;

    public function __construct(array|string $args = [], ?string $policy = null)
    {
        $this->args = is_array($args) ? $args : [$args];
        $this->policy = $policy;
    }
}