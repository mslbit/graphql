<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

use Maiscraft\GraphQL\Executor\FieldExecutionContext;
use Maiscraft\GraphQL\Contract\AuthResolverInterface;
use Maiscraft\GraphQL\Annotation\Guard;
use Maiscraft\GraphQL\Annotation\Permission;
use Maiscraft\GraphQL\Annotation\AuthManager;
use Maiscraft\Core\Contract\AuthManagerInterface;
use Maiscraft\Core\Contract\AuthContextInterface;
use Maiscraft\Core\Contract\AuthorizeResourceInterface;
use GraphQL\Error\Error;
use Psr\Container\ContainerInterface;

/**
 * 字段级安全中间件（认证 + 授权）
 *
 * 只依赖 ContainerInterface，其余对象按需从容器获取。
 * 优先用方法上 #[AuthManager] 注解指定的 AuthManager 实现类，没有就用默认。
 */
class FieldSecurityMiddleware implements FieldSecurityMiddlewareInterface
{
    public function __construct(
        private ContainerInterface $container
    ) {}

    public function handleField(FieldExecutionContext $context, callable $next): mixed
    {
        $guardAnnotation = $context->getAnnotation(Guard::class);
        $permissionAnnotation = $context->getAnnotation(Permission::class);
        $authManagerAnnotation = $context->getAnnotation(AuthManager::class);
        $resolverClass = $context->resolverClass;

        $needsAuth = $guardAnnotation instanceof Guard
            || ($resolverClass !== null && is_subclass_of($resolverClass, AuthResolverInterface::class));

        if (!$needsAuth) {
            return $next($context);
        }

        $authManagerClass = $authManagerAnnotation instanceof AuthManager
            ? $authManagerAnnotation->class
            : AuthManagerInterface::class;
        $authManager = $this->container->get($authManagerClass);
        $authContext = $this->container->get(AuthContextInterface::class);

        $driver = ($guardAnnotation instanceof Guard && $guardAnnotation->driver !== '')
            ? $guardAnnotation->driver
            : $authManager->getDefaultGuard();

        $userId = $authContext->getUserIdByGuard($driver);
        if ($userId === null) {
            $request = $authContext->getRequest();
            if ($request === null) {
                throw new Error('Unauthenticated');
            }
            $guard = $authManager->guard($driver);
            $guard->authenticate($request);
            if (!$guard->check()) {
                throw new Error('Unauthenticated');
            }
            $id = $guard->id();
            if ($id === null) {
                throw new Error('Unauthenticated');
            }
            $userId = (string) $id;
        }

        if ($permissionAnnotation instanceof Permission) {
            $policyClass = $permissionAnnotation->policy ?? AuthorizeResourceInterface::class;
            $policy = $this->container->get($policyClass);
            if (!$policy->authorize($userId, $permissionAnnotation->args)) {
                throw new Error('Unauthorized');
            }
        }

        return $next($context);
    }
}