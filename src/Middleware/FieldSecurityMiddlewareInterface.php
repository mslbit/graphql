<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

/**
 * 安全中间件契约
 *
 * graphql 包定义，rbac 包实现。
 * GraphQLEngine 从容器拉取此接口的实现，不硬编码具体类。
 */
interface FieldSecurityMiddlewareInterface extends FieldMiddlewareInterface
{
}