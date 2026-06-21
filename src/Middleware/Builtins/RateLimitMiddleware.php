<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Executor\ExecutionContext;
use Maiscraft\GraphQL\Contract\RateLimiterInterface;
use GraphQL\Error\Error;

/**
 * 限流中间件
 * 
 * 处理 GraphQL 查询的限流逻辑
 */
class RateLimitMiddleware implements MiddlewareInterface
{
    private RateLimiterInterface $rateLimiter;
    private int $maxAttempts;
    private int $decaySeconds;

    public function __construct(
        RateLimiterInterface $rateLimiter,
        int $maxAttempts = 100,
        int $decaySeconds = 60
    ) {
        $this->rateLimiter = $rateLimiter;
        $this->maxAttempts = $maxAttempts;
        $this->decaySeconds = $decaySeconds;
    }

    /**
     * 处理中间件
     */
    public function handle(ExecutionContext $context, callable $next): mixed
    {
        $key = $this->buildKey($context);

        if (!$this->rateLimiter->attempt($key, $this->maxAttempts, $this->decaySeconds)) {
            throw new Error('Too many requests');
        }

        return $next($context);
    }

    /**
     * 获取中间件名称
     */
    public function getName(): string
    {
        return 'rate_limit';
    }

    /**
     * 构建限流键
     */
    private function buildKey(ExecutionContext $context): string
    {
        return sprintf('graphql:%s', $context->getClientId() ?? 'anonymous');
    }
}