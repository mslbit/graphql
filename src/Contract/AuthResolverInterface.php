<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 需认证 Resolver 标记接口
 *
 * 实现此接口的 Resolver，其所有方法默认需要认证。
 * FieldSecurityMiddleware 在运行时检查：
 * - Resolver 实现此接口 → 强制检查登录态
 * - 方法上有 #[Guard('customer')] → 用指定 guard 认证
 * - 方法上有 #[Permission(['commerce:view'])] → 认证通过后检查权限
 *
 * 不实现此接口的 Resolver（如 SiteBootstrapResolver）为公开接口，
 * 其方法默认不需要认证，除非方法上显式标注 #[Guard]。
 *
 * @see ResolverInterface 基础标记接口
 * @see \Maiscraft\GraphQL\Annotation\Guard 认证驱动注解
 * @see \Maiscraft\GraphQL\Annotation\Permission 权限检查注解
 * @see \Maiscraft\GraphQL\Middleware\Builtins\FieldSecurityMiddleware 字段安全中间件
 */
interface AuthResolverInterface extends ResolverInterface
{
}