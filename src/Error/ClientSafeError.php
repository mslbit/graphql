<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Error;

/**
 * Client-safe 错误 — 可安全返回给客户端
 *
 * 与配置错误（RuntimeException 等）区分：配置错误不应暴露给客户端，
 * 而 ClientSafeError 的消息与扩展信息可安全序列化到 GraphQL 响应的 errors 字段。
 *
 * 架构中的位置：
 * - 位于 Error 目录，是所有客户端安全错误的基类
 * - 继承 webonyx/graphql-php 的 Error 类，扩展 category 概念
 * - 子类：AuthorizationError（授权）、ValidationError（验证）
 *
 * 使用示例：
 * ```php
 * throw new ClientSafeError('资源不存在', 'not_found', ['id' => $id]);
 * // 客户端响应：
 * // { "errors": [{ "message": "资源不存在", "extensions": { "category": "not_found", "id": "..." } }] }
 * ```
 *
 * @see \GraphQL\Error\Error 父类，webonyx/graphql-php 错误基类
 * @see AuthorizationError 授权错误子类
 * @see ValidationError 验证错误子类
 */
class ClientSafeError extends \GraphQL\Error\Error
{
    /**
     * 构造客户端安全错误
     *
     * @param string $message 错误消息（可安全返回客户端）
     * @param string $category 错误类别（如 `generic`、`authorization`、`validation`）；默认 `generic`
     * @param array|null $extensions 扩展信息（键值对）；会自动注入 category
     * @param \Throwable|null $previous 前一个异常（异常链）
     */
    public function __construct(
        string $message,
        string $category = 'generic',
        ?array $extensions = null,
        ?\Throwable $previous = null,
    ) {
        // 确保 extensions 是数组
        $extensions ??= [];
        // 将 category 注入 extensions，客户端可据此区分错误类型
        $extensions['category'] = $category;

        parent::__construct(
            message: $message,
            extensions: $extensions,
            previous: $previous,
        );
    }
}
