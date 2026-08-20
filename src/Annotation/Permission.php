<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 权限检查注解（支持标注在类与方法上）
 *
 * 标注在 Resolver 类上时：作为该类所有字段的「默认权限集」。
 * 标注在 Resolver 方法上时：与类级权限合并。
 * 字段鉴权时，最终权限 = 类级 permissions ∪ 方法级 permissions（并集）。
 *
 * 与 #[Guard] 的区别：
 * - #[Guard('admin')] → 认证驱动选择（用哪个 guard 认证）
 * - #[Permission(['commerce:view'])] → 授权检查（认证通过后检查权限）
 *
 * 由 FieldSecurityMiddleware 在认证通过后读取，
 * 通过 GuardInterface::checkPermissions($permissions) 进行权限判定。
 *
 * @example 类级默认 + 方法级追加
 * #[Permission(['content:view'])]
 * class PageResolver implements AuthResolverInterface {
 *     #[Permission(['content:manage'])]
 *     #[Mutation]
 *     public function createPage(): Page { ... }
 * }
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class Permission extends Annotation
{
    /**
     * 权限标识列表，格式为 "object:action"
     * 例如 ['commerce:view', 'finance:settle']
     *
     * @var string[]
     */
    public array $permissions;

    /**
     * @param string|string[] $permissions 单个权限字符串或权限数组
     */
    public function __construct(array|string $permissions = [])
    {
        $this->permissions = is_array($permissions) ? $permissions : [$permissions];
    }
}