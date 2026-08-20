<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 安全守卫契约（认证 + 授权 分离）
 *
 * 定义 GraphQL 引擎所需的认证与授权校验接口。
 * 核心包通过此接口在字段解析前校验当前用户是否有权访问。
 *
 * 两个方法各司其职：
 * - check(string $driver): bool — 认证（检查登录态）
 * - checkPermissions(array $permissions): bool — 授权（检查权限）
 *
 * 架构中的位置：
 * - 位于 Contract 层，是引擎与权限系统之间的解耦点
 * - 引擎在字段级中间件（FieldSecurityMiddleware）中调用此接口
 * - 适配层需实现此接口以桥接具体权限系统
 *
 * @see AuthContextInterface 认证上下文，提供当前用户身份
 * @see \Maiscraft\GraphQL\Error\AuthorizationError 校验失败时抛出的错误
 * @see \Maiscraft\GraphQL\Annotation\Guard 认证驱动注解
 * @see \Maiscraft\GraphQL\Annotation\Permission 权限检查注解
 */
interface GuardInterface
{
    /**
     * 认证检查：验证当前用户是否已登录
     *
     * @param string $driver 认证驱动名称（如 'admin'、'customer'），
     *                       实现可据此选择不同的认证策略
     * @return bool 已认证返回 true，未登录返回 false
     */
    public function check(string $driver): bool;

    /**
     * 授权检查：验证当前用户是否拥有指定权限
     *
     * 前置条件：调用方应先通过 check() 确认已认证。
     * - permissions 为空数组：仅确认已认证（已登录即通过）
     * - permissions 非空：校验用户是否拥有数组中所有权限（AND 语义）
     *
     * @param array $permissions 权限标识列表（如 ['commerce:view', 'commerce:manage']）
     * @return bool 有权限返回 true，无权限返回 false
     */
    public function checkPermissions(array $permissions): bool;
}
