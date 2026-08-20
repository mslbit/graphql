<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

use Maiscraft\GraphQL\Executor\FieldExecutionContext;

/**
 * 字段级中间件接口
 *
 * 职责：
 *   - 定义 GraphQL 字段级中间件的统一契约。与 {@see MiddlewareInterface} 不同，
 *     此接口在每个字段解析时都会执行一次，而非整个查询只执行一次。
 *   - 适用于需要细粒度控制的横切关注点，例如：字段级缓存（按字段 key 缓存）、
 *     字段级日志（统计每个字段解析耗时）、字段级权限（按字段 RBAC 鉴权）、
 *     字段级参数校验（按字段 #[Validation] 注解校验输入）。
 *   - 同样遵循「洋葱模型」，可在 `$next($context)` 前后插入逻辑。
 *
 * 架构中的位置：
 *   - 位于 `Middleware` 命名空间根，是字段级中间件层的核心抽象。
 *   - 由字段执行器（FieldExecutor）在解析每个字段时按序调用。
 *   - 内置实现位于 `Middleware\Builtins` 子命名空间，包括 FieldCacheMiddleware、
 *     FieldLoggingMiddleware、FieldSecurityMiddleware、FieldValidationMiddleware。
 *
 * 使用示例：
 *   ```php
 *   // 1. 实现一个自定义字段级中间件（记录字段访问审计日志）
 *   class AuditFieldMiddleware implements FieldMiddlewareInterface
 *   {
 *       public function handleField(FieldExecutionContext $ctx, callable $next): mixed
 *       {
 *           $result = $next($ctx);              // 先解析字段
 *           AuditLog::record(                   // 后置记录审计
 *               user: $ctx->context->getClientId(),
 *               field: $ctx->fieldName,
 *               parentType: $ctx->parentType,
 *           );
 *           return $result;
 *       }
 *   }
 *
 *   // 2. 通过 #[Guard] 注解配合 FieldSecurityMiddleware 实现字段级权限
 *   #[Field]
 *   #[Guard(['order:read'])]   // 仅拥有 order:read 权限的用户可访问此字段
 *   public function order(Order $root): array { ... }
 *   ```
 *
 * @see \Maiscraft\GraphQL\Middleware\MiddlewareInterface          查询级中间件接口
 * @see \Maiscraft\GraphQL\Executor\FieldExecutionContext          字段执行上下文
 * @see \Maiscraft\GraphQL\Middleware\Builtins\FieldCacheMiddleware 字段级缓存实现
 * @see \Maiscraft\GraphQL\Middleware\Builtins\FieldSecurityMiddleware 字段级安全实现
 */
interface FieldMiddlewareInterface
{
    /**
     * 处理单个字段的解析逻辑。
     *
     * 实现要点：
     *   - 在调用 `$next($context)` 之前可进行前置处理（如鉴权、参数校验、缓存命中检查）。
     *   - 在调用 `$next($context)` 之后可进行后置处理（如日志记录、缓存写入、结果变换）。
     *   - 可选择不调用 `$next($context)` 从而短路字段解析（例如缓存命中直接返回缓存值）。
     *   - 字段级中间件执行频率远高于查询级，应避免重逻辑（如同步 DB 查询）。
     *
     * @param FieldExecutionContext $context 当前字段的执行上下文，包含 fieldName、
     *                                        parentType、source（父对象）、args（字段参数）、
     *                                        annotation（字段注解集合）等信息
     * @param callable(FieldExecutionContext): mixed $next 字段管道中的下一个处理器，
     *                                            调用它将触发实际 resolver 执行
     * @return mixed 字段解析结果，类型由具体字段 schema 决定（标量、对象、列表等）
     *
     * @throws \Throwable 当字段级前置条件不满足（如无权限、校验失败）时应抛出异常，
     *                    也可透传下游 resolver 抛出的异常
     */
    public function handleField(FieldExecutionContext $context, callable $next): mixed;
}
