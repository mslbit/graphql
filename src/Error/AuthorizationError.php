<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Error;

/**
 * 授权错误（client-safe，category=authorization）
 *
 * 当用户未登录或无权访问某字段时抛出。
 * 继承 ClientSafeError，错误信息可安全返回给客户端。
 *
 * 架构中的位置：
 * - 位于 Error 目录，是 ClientSafeError 的授权场景子类
 * - 由字段级 FieldSecurityMiddleware 在 GuardInterface::check() 或 checkPermissions() 失败时抛出
 * - 错误 category 固定为 `authorization`，客户端可据此区分错误类型
 *
 * 使用示例：
 * ```php
 * if (!$guard->check('admin')) {
 *     throw new AuthorizationError('未认证');
 * }
 * if (!$guard->checkPermissions(['commerce:view'])) {
 *     throw new AuthorizationError('无权访问此字段');
 * }
 * ```
 *
 * @see ClientSafeError 父类，客户端安全错误基类
 * @see \Maiscraft\GraphQL\Contract\GuardInterface 权限校验接口
 */
class AuthorizationError extends ClientSafeError
{
    /**
     * 构造授权错误
     *
     * @param string $message 错误消息；默认 `Unauthorized`
     * @param array|null $extensions 扩展信息；会自动注入 category
     * @param \Throwable|null $previous 前一个异常（异常链）
     */
    public function __construct(
        string $message = 'Unauthorized',
        ?array $extensions = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            message: $message,
            category: 'authorization',
            extensions: $extensions,
            previous: $previous,
        );
    }
}
