<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Executor\FieldExecutionContext;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;
use Maiscraft\GraphQL\Annotation\Guard;
use GraphQL\Error\Error;

/**
 * 字段级安全中间件
 *
 * 在每个字段解析时检查权限
 */
class FieldSecurityMiddleware implements FieldMiddlewareInterface
{
    public function __construct(
        private ?object $guard = null
    ) {}

    public function handleField(FieldExecutionContext $context, callable $next): mixed
    {
        $guardAnnotation = $context->getAnnotation(Guard::class);

        if (!$guardAnnotation instanceof Guard) {
            return $next($context);
        }

        if (!$this->guard) {
            throw new Error('Guard not configured');
        }

        if (!$this->guard->check($guardAnnotation->abilities)) {
            throw new Error('Unauthorized');
        }

        return $next($context);
    }
}
