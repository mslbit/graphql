<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

use Maiscraft\GraphQL\Executor\ExecutionContext;

/**
 * 查询级中间件接口
 *
 * 职责：
 *   - 定义 GraphQL 查询级中间件的统一契约。所有查询级中间件（如缓存、日志、
 *     限流、验证、字段数限制等）都必须实现此接口。
 *   - 采用经典的「洋葱模型」：中间件可在调用 `$next($context)` 之前进行前置处理
 *     （如鉴权、限流、参数校验），在调用之后进行后置处理（如日志记录、结果缓存写入）。
 *   - 每个查询请求只执行一次（与 {@see FieldMiddlewareInterface} 的每个字段执行一次不同）。
 *
 * 架构中的位置：
 *   - 位于 `Middleware` 命名空间根，是中间件层的核心抽象。
 *   - 由 {@see MiddlewarePipeline} 负责按注册顺序串联执行，由 {@see MiddlewareRegistry}
 *     负责全局注册与查找。
 *   - 内置实现位于 `Middleware\Builtins` 子命名空间，包括 CacheMiddleware、
 *     LoggingMiddleware、RateLimitMiddleware、ValidationMiddleware、FieldCountMiddleware。
 *
 * 使用示例：
 *   ```php
 *   // 1. 实现一个自定义查询级中间件
 *   class MyAuthMiddleware implements MiddlewareInterface
 *   {
 *       public function handle(ExecutionContext $ctx, callable $next): mixed
 *       {
 *           if (!$this->isAuthenticated()) {
 *               throw new Error('Unauthenticated.');
 *           }
 *           // 前置处理通过后，继续传递给下一个中间件 / 最终 resolver
 *           return $next($ctx);
 *       }
 *
 *       public function getName(): string
 *       {
 *           return 'my_auth';
 *       }
 *   }
 *
 *   // 2. 注册到管道
 *   $pipeline->add(new LoggingMiddleware($logger));
 *   $pipeline->add(new MyAuthMiddleware());
 *   $pipeline->add(new CacheMiddleware($cache, 300));
 *   $result = $pipeline->execute($context);
 *   ```
 *
 * @see \Maiscraft\GraphQL\Middleware\MiddlewarePipeline    中间件管道，负责按序执行
 * @see \Maiscraft\GraphQL\Middleware\MiddlewareRegistry    中间件注册表，负责全局管理
 * @see \Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface 字段级中间件接口
 * @see \Maiscraft\GraphQL\Executor\ExecutionContext          执行上下文
 */
interface MiddlewareInterface
{
    /**
     * 处理当前中间件逻辑。
     *
     * 实现要点：
     *   - 在调用 `$next($context)` 之前的代码属于「前置阶段」（如鉴权、限流、缓存命中检查）。
     *   - 在调用 `$next($context)` 之后的代码属于「后置阶段」（如日志记录、缓存写入、结果变换）。
     *   - 可选择不调用 `$next($context)` 从而短路整条管道（例如缓存命中直接返回）。
     *   - 抛出异常会中断后续中间件与 resolver 的执行，由上层统一捕获。
     *
     * @param ExecutionContext $context 当前查询的执行上下文，包含 query、variables、
     *                                   operationName、clientId、resolver 等信息
     * @param callable(ExecutionContext): mixed $next 管道中的下一个中间件或最终 resolver 包装，
     *                                     调用它将控制权交回管道
     * @return mixed 中间件处理结果，通常为查询执行结果（GraphQL Data 数组或错误结构）
     *
     * @throws \Throwable 当前置条件不满足（如未认证、限流超限、校验失败）时应抛出异常，
     *                    也可透传下游中间件/resolver 抛出的异常
     */
    public function handle(ExecutionContext $context, callable $next): mixed;

    /**
     * 获取中间件的唯一标识名称。
     *
     * 用途：
     *   - 作为 {@see MiddlewareRegistry} 中的注册键，用于按名称查找/去重。
     *   - 出现在日志、调试信息中，便于追踪管道执行链。
     *   - 同一注册表中后注册的同名中间件会覆盖先注册的。
     *
     * @return string 中间件名称，建议使用 snake_case（如 'cache'、'rate_limit'、'logging'）
     */
    public function getName(): string;
}