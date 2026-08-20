<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Executor\FieldExecutionContext;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;
use Maiscraft\GraphQL\Annotation\Guard;
use Maiscraft\GraphQL\Annotation\Permission;
use Maiscraft\GraphQL\Contract\AuthResolverInterface;
use Maiscraft\GraphQL\Contract\GuardInterface;
use GraphQL\Error\Error;

/**
 * 字段级安全中间件（认证 + 授权 三步检查链）
 *
 * 职责：
 *   - 在每个字段解析时，按三步检查链决定是否放行。
 *   - 通过 {@see GuardInterface} 抽象对接具体鉴权实现。
 *   - 鉴权失败时抛出 GraphQL Error，阻止字段 resolver 执行。
 *
 * 三步检查链（按顺序执行，任一步失败即拒绝）：
 *
 *   1. **认证检查**：Resolver 实现 AuthResolverInterface 或方法/类有 #[Guard] 注解？
 *      - 是 → 调用 GuardInterface::check($driver) 检查登录态
 *      - 否 → 跳过认证（公开接口）
 *
 *   2. **认证驱动选择**：
 *      - 方法级 #[Guard('customer')] → 用 'customer' 驱动
 *      - 类级 #[Guard('admin')] → 用 'admin' 驱动
 *      - 无 #[Guard] 但实现了 AuthResolverInterface → 用默认驱动 'admin'
 *
 *   3. **授权检查**：方法/类有 #[Permission] 注解？
 *      - 是 → 调用 GuardInterface::checkPermissions($permissions)
 *      - 否 → 跳过授权（仅需登录即可访问）
 *
 * @see \Maiscraft\GraphQL\Annotation\Guard        认证驱动注解
 * @see \Maiscraft\GraphQL\Annotation\Permission   权限检查注解
 * @see \Maiscraft\GraphQL\Contract\AuthResolverInterface 需认证 Resolver 标记接口
 * @see \Maiscraft\GraphQL\Contract\GuardInterface 鉴权抽象接口
 */
class FieldSecurityMiddleware implements FieldMiddlewareInterface
{
    public function __construct(
        private ?GuardInterface $guard = null
    ) {}

    public function handleField(FieldExecutionContext $context, callable $next): mixed
    {
        $guardAnnotation = $context->getAnnotation(Guard::class);
        $permissionAnnotation = $context->getAnnotation(Permission::class);
        $resolverClass = $context->resolverClass;

        $needsAuth = $guardAnnotation instanceof Guard
            || ($resolverClass !== null && is_subclass_of($resolverClass, AuthResolverInterface::class));

        if (!$needsAuth) {
            return $next($context);
        }

        if (!$this->guard) {
            throw new Error('Guard not configured');
        }

        $driver = $guardAnnotation instanceof Guard
            ? ($guardAnnotation->driver ?: 'admin')
            : 'admin';

        if (!$this->guard->check($driver)) {
            throw new Error('Unauthenticated');
        }

        if ($permissionAnnotation instanceof Permission && !empty($permissionAnnotation->permissions)) {
            if (!$this->guard->checkPermissions($permissionAnnotation->permissions)) {
                throw new Error('Unauthorized');
            }
        }

        return $next($context);
    }
}
