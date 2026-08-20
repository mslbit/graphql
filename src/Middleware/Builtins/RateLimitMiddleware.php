<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Executor\ExecutionContext;
use Maiscraft\GraphQL\Contract\RateLimiterInterface;
use GraphQL\Error\Error;

/**
 * 速率限制中间件（查询级）
 *
 * 职责：
 *   - 处理 GraphQL 查询的限流逻辑，防止单一客户端在短时间内发起过多请求。
 *   - 基于 {@see RateLimiterInterface} 抽象实现，可对接 Redis 计数器、Hyperf 限流器等。
 *   - 超过阈值时抛出 GraphQL Error（'Too many requests'），阻止查询执行。
 *
 * 架构中的位置：
 *   - 位于 `Middleware\Builtins` 子命名空间，实现 {@see MiddlewareInterface}（查询级）。
 *   - 属于前置校验型中间件，应位于 resolver 之前、日志之后（便于记录被限流的请求）。
 *   - 依赖 {@see RateLimiterInterface} 抽象，与具体限流后端解耦。
 *
 * 限流策略：
 *   - 限流键：`graphql:{clientId}`，按客户端隔离。未携带 clientId 时回退到 'anonymous'。
 *   - 窗口：`decaySeconds` 秒内最多 `maxAttempts` 次请求。
 *   - 超限则抛出 'Too many requests'，由上层统一捕获返回 429 等响应。
 *
 * 使用示例：
 *   ```php
 *   // 默认：每客户端 60 秒内最多 100 次请求
 *   $middleware = new RateLimitMiddleware($rateLimiter);
 *
 *   // 严格：每客户端 60 秒内最多 30 次请求
 *   $strict = new RateLimitMiddleware($rateLimiter, maxAttempts: 30, decaySeconds: 60);
 *
 *   // 宽松：每客户端 10 秒内最多 1000 次请求
 *   $loose = new RateLimitMiddleware($rateLimiter, 1000, 10);
 *   $pipeline->add($loose);
 *   ```
 *
 * @see \Maiscraft\GraphQL\Middleware\MiddlewareInterface  中间件接口
 * @see \Maiscraft\GraphQL\Contract\RateLimiterInterface    限流器抽象接口
 * @see \GraphQL\Error\Error                                webonyx GraphQL Error
 * @see \Maiscraft\GraphQL\Executor\ExecutionContext        执行上下文
 */
class RateLimitMiddleware implements MiddlewareInterface
{
    /**
     * 限流器实现实例。
     */
    private RateLimiterInterface $rateLimiter;
    /**
     * 窗口内最大尝试次数。
     */
    private int $maxAttempts;
    /**
     * 时间窗口（秒）。
     */
    private int $decaySeconds;

    /**
     * 构造函数。
     *
     * @param RateLimiterInterface $rateLimiter  限流器实现（Redis 计数器等）
     * @param int                  $maxAttempts  时间窗口内允许的最大请求次数，默认 100
     * @param int                  $decaySeconds 时间窗口长度（秒），默认 60
     */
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
     * 处理查询级限流校验。
     *
     * 执行流程：
     *   1. 基于 clientId 构建限流键。
     *   2. 调用 `RateLimiterInterface::attempt()` 尝试计数：
     *      - 返回 true：未超限，调用 `$next($context)` 继续管道。
     *      - 返回 false：已超限，抛出 'Too many requests'。
     *
     * @param ExecutionContext $context 当前查询执行上下文
     * @param callable(ExecutionContext): mixed $next 管道中的下一个中间件或 resolver
     * @return mixed 限流通过则返回下游执行结果
     *
     * @throws \GraphQL\Error\Error 当请求频率超过阈值时抛出 'Too many requests'
     * @throws \Throwable           透传下游中间件/resolver 抛出的异常
     */
    public function handle(ExecutionContext $context, callable $next): mixed
    {
        // 构建限流键（按客户端隔离）
        $key = $this->buildKey($context);

        // 尝试计数：返回 false 表示已超限
        if (!$this->rateLimiter->attempt($key, $this->maxAttempts, $this->decaySeconds)) {
            throw new Error('Too many requests');
        }

        // 限流通过，继续管道
        return $next($context);
    }

    /**
     * 获取中间件名称。
     *
     * @return string 固定返回 'rate_limit'，作为 Registry 中的注册键
     */
    public function getName(): string
    {
        return 'rate_limit';
    }

    /**
     * 构建限流键。
     *
     * 策略：
     *   - 格式：`graphql:{clientId}`，按客户端隔离限流。
     *   - clientId 为 null（未认证/未携带）时回退到 'anonymous'，
     *     即所有匿名请求共享同一限流桶。
     *
     * @param ExecutionContext $context 当前查询执行上下文
     * @return string 限流键，格式 `graphql:{clientId|anonymous}`
     */
    private function buildKey(ExecutionContext $context): string
    {
        // clientId 为空时回退到 'anonymous'，匿名请求共享限流桶
        return sprintf('graphql:%s', $context->getClientId() ?? 'anonymous');
    }
}