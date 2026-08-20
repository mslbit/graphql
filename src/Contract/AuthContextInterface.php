<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 认证上下文契约
 *
 * 核心包（graphql）只依赖此接口读取「当前请求的用户身份」，
 * 不关心身份如何被注入（HTTP 解码、CLI、测试桩等）。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是核心引擎与适配层之间的解耦点
 * - 引擎通过此接口获取当前用户 ID，用于权限校验、审计日志、数据隔离等
 * - 适配层（如 msl-cms）负责在请求入口注入用户身份
 *
 * 使用示例：
 * ```php
 * // 适配层实现（基于 Hyperf 请求级 Context）
 * class MslAuthContext implements AuthContextInterface {
 *     public function getUserId(): ?string {
 *         return Context::get('user_id');
 *     }
 *     public function setUserId(?string $userId): void {
 *         Context::set('user_id', $userId);
 *     }
 * }
 *
 * // 引擎内消费
 * $userId = $authContext->getUserId();
 * if ($userId === null) {
 *     throw new AuthorizationError('未登录');
 * }
 * ```
 *
 * @see GuardInterface 权限校验基于此上下文判断登录态与能力
 * @see \Maiscraft\GraphQL\Error\AuthorizationError 未认证时抛出的错误
 */
interface AuthContextInterface
{
    /**
     * 获取当前已认证用户 ID
     *
     * 引擎调用此方法读取当前请求的用户身份。
     * 适配层应从请求上下文（HTTP Session、JWT、CLI 参数等）中读取。
     *
     * @return string|null 已认证用户 ID；未认证或匿名访问时返回 null
     */
    public function getUserId(): ?string;

    /**
     * 设置当前请求的用户 ID
     *
     * 由适配层在请求入口（中间件、解码器）注入。
     * 引擎本身不调用此方法，仅消费 getUserId()。
     *
     * @param string|null $userId 用户 ID；未认证请求传入 null
     */
    public function setUserId(?string $userId): void;
}
