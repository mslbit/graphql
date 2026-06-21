<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Executor\ExecutionContext;
use Maiscraft\GraphQL\Contract\GuardInterface;
use GraphQL\Error\Error;

/**
 * 全局安全中间件（查询级）
 *
 * 在查询执行前进行全局鉴权检查。
 * 仅当 GuardInterface 已注册时生效，验证默认权限列表。
 *
 * 字段级细粒度权限控制由 FieldSecurityMiddleware 通过 #[Guard] 注解实现。
 */
class SecurityMiddleware implements MiddlewareInterface
{
    private ?GuardInterface $guard;

    /**
     * @param GuardInterface|null $guard 全局鉴权守卫，未注入时跳过检查
     * @param array $defaultAbilities 默认需验证的权限列表
     */
    public function __construct(?GuardInterface $guard = null, private array $defaultAbilities = [])
    {
        $this->guard = $guard;
    }

    public function handle(ExecutionContext $context, callable $next): mixed
    {
        // 无 Guard 实例则跳过
        if ($this->guard === null) {
            return $next($context);
        }

        // 无默认权限要求则跳过
        if (empty($this->defaultAbilities)) {
            return $next($context);
        }

        if (!$this->guard->check($this->defaultAbilities)) {
            throw new Error('Unauthorized');
        }

        return $next($context);
    }

    public function getName(): string
    {
        return 'security';
    }
}
