<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Error;

/**
 * 验证错误（client-safe，category=validation）
 *
 * 当 Input 参数校验失败时抛出。
 * 继承 ClientSafeError，错误信息可安全返回给客户端。
 *
 * 架构中的位置：
 * - 位于 Error 目录，是 ClientSafeError 的验证场景子类
 * - 由 ValidationHelper::validateOrFail() 或引擎内校验逻辑抛出
 * - 错误 category 固定为 `validation`，errors 扩展字段含字段级错误详情
 *
 * 使用示例：
 * ```php
 * $errors = [
 *     'email' => ['邮箱格式错误'],
 *     'age' => ['必须大于 0'],
 * ];
 * throw new ValidationError('Validation failed', $errors);
 *
 * // 客户端响应：
 * // { "errors": [{ "message": "Validation failed",
 * //   "extensions": { "category": "validation", "errors": { "email": ["邮箱格式错误"], ... } } }] }
 * ```
 *
 * @see ClientSafeError 父类，客户端安全错误基类
 * @see \Maiscraft\GraphQL\Support\ValidationHelper 验证辅助工具
 */
class ValidationError extends ClientSafeError
{
    /**
     * 构造验证错误
     *
     * @param string $message 错误消息；默认 `Validation failed`
     * @param array<string, string[]> $errors 字段→错误消息列表，如 `['email' => ['邮箱格式错误']]`
     * @param \Throwable|null $previous 前一个异常（异常链）
     */
    public function __construct(
        string $message = 'Validation failed',
        public array $errors = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            message: $message,
            category: 'validation',
            extensions: ['errors' => $errors],
            previous: $previous,
        );
    }
}
