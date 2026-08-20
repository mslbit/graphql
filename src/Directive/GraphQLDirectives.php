<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Directive;

use GraphQL\Language\DirectiveLocation;
use GraphQL\Type\Definition\Directive;
use GraphQL\Type\Definition\Type;

/**
 * MSL GraphQL 自定义指令定义
 *
 * 定义引擎内置的 GraphQL 指令，用于在 Schema 中声明字段的认证与权限需求。
 *
 * 架构中的位置：
 * - 位于 Directive 目录，集中管理引擎自定义指令
 * - 指令定义在 Driver 构建 Schema 时注册，使其在 introspection 中可见
 * - 指令取值由 MiddlewareDecorator 从 #[Guard] 注解同源派生，避免重复声明
 *
 * 内置指令：
 * - @auth：标记字段需要已认证用户（由 #[Guard] 注解驱动）
 * - @permission(ability: [String!]!)：标记字段所需的 RBAC 权限，
 *   由字段级 FieldSecurityMiddleware 在认证通过后消费并调用 GuardInterface::checkPermissions
 *
 * 使用示例（SDL 中使用）：
 * ```graphql
 * type Query {
 *     me: User @auth
 *     users: [User!] @permission(ability: ["user.list", "admin.list"])
 * }
 * ```
 *
 * 使用示例（PHP 注解驱动，自动派生指令）：
 * ```php
 * #[Guard('admin')]
 * #[Permission(['user.list'])]
 * public function users(): array { ... }
 * // 引擎自动为该字段添加 @auth + @permission(ability: ["user.list"]) 指令
 * ```
 *
 * @see \Maiscraft\GraphQL\Annotation\Guard Guard 注解，驱动指令派生
 * @see \Maiscraft\GraphQL\Contract\GuardInterface 权限校验接口
 */
final class GraphQLDirectives
{
    /** @var string 认证指令名称 */
    public const AUTH = 'auth';

    /** @var string 权限指令名称 */
    public const PERMISSION = 'permission';

    /**
     * 获取所有内置指令
     *
     * 在 Schema 构建时调用，将所有指令注册到 Schema。
     *
     * @return array<string, Directive> 指令映射，键为指令名，值为 Directive 实例
     */
    public static function all(): array
    {
        return [
            self::AUTH => self::auth(),
            self::PERMISSION => self::permission(),
        ];
    }

    /**
     * 构造 @auth 指令
     *
     * 标记字段需要已认证的用户身份。
     * 可应用于 FIELD 和 OBJECT 位置。
     *
     * @return Directive 指令实例
     */
    public static function auth(): Directive
    {
        return new Directive([
            'name' => self::AUTH,
            'description' => '标记该字段需要已认证的用户身份。',
            'locations' => [
                DirectiveLocation::FIELD,
                DirectiveLocation::OBJECT,
            ],
        ]);
    }

    /**
     * 构造 @permission 指令
     *
     * 标记字段所需的 RBAC 能力列表，解析前会进行权限校验。
     * 可应用于 FIELD 和 OBJECT 位置。
     *
     * 参数：
     * - ability: [String!]! — 所需的能力列表，命中任一即通过校验
     *
     * @return Directive 指令实例
     */
    public static function permission(): Directive
    {
        return new Directive([
            'name' => self::PERMISSION,
            'description' => '标记该字段所需的 RBAC 能力列表，解析前会进行权限校验。',
            'locations' => [
                DirectiveLocation::FIELD,
                DirectiveLocation::OBJECT,
            ],
            'args' => [
                'ability' => [
                    'type' => Type::listOf(Type::nonNull(Type::string())),
                    'description' => '所需的能力（abilities），命中任一即可通过校验。可由 #[Guard] 注解同源派生。',
                ],
            ],
        ]);
    }
}
