<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Error;

use GraphQL\Error\Error;

/**
 * GraphQL 错误基类
 *
 * 扩展 webonyx/graphql-php 的 Error，增加 code 概念与便捷工厂方法。
 * 用于引擎内抛出带错误码的错误，便于客户端按 code 区分处理。
 *
 * 架构中的位置：
 * - 位于 Error 目录，是引擎内抛出错误的统一基类
 * - 继承 webonyx/graphql-php Error，扩展 code 与工厂方法
 * - 与 ClientSafeError 并行：GraphQLError 用于引擎内部，ClientSafeError 用于客户端可见
 *
 * 内置错误码：
 * - INTERNAL_ERROR：内部错误（默认）
 * - VALIDATION_ERROR：验证错误
 * - UNAUTHORIZED：未认证
 * - RATE_LIMITED：限流
 *
 * 使用示例：
 * ```php
 * // 直接抛出
 * throw new GraphQLError('用户不存在', 'USER_NOT_FOUND');
 *
 * // 使用工厂方法
 * throw GraphQLError::validation('邮箱格式错误', 'email');
 * throw GraphQLError::unauthorized();
 * throw GraphQLError::rateLimited();
 * ```
 *
 * @see \GraphQL\Error\Error 父类
 */
class GraphQLError extends Error
{
    /**
     * 构造 GraphQL 错误
     *
     * @param string $message 错误消息
     * @param string $code 错误码（如 `VALIDATION_ERROR`）；默认 `INTERNAL_ERROR`
     * @param array $extensions 扩展信息（键值对）
     * @param array|null $locations 错误位置（AST 节点位置）
     * @param array|null $path 错误路径（字段路径）
     */
    public function __construct(
        string $message,
        string $code = 'INTERNAL_ERROR',
        array $extensions = [],
        ?array $locations = null,
        ?array $path = null
    ) {
        // 将 code 注入 extensions，客户端可据此区分错误类型
        $extensions['code'] = $code;
        parent::__construct($message, null, null, $locations, $path, null, $extensions);
    }

    /**
     * 获取错误码
     *
     * @return string 错误码；未设置时返回 `INTERNAL_ERROR`
     */
    public function getErrorCode(): string
    {
        return $this->getExtensions()['code'] ?? 'INTERNAL_ERROR';
    }

    /**
     * 获取扩展信息
     *
     * 重写父类方法，确保始终返回数组（父类可能返回 null）。
     *
     * @return array 扩展信息
     */
    public function getExtensions(): array
    {
        return parent::getExtensions() ?? [];
    }

    /**
     * 转换为数组（用于序列化）
     *
     * @return array 错误的数组表示，含 message、locations、path、extensions
     */
    public function toArray(): array
    {
        return $this->jsonSerialize();
    }

    /**
     * 工厂方法：创建验证错误
     *
     * @param string $message 错误消息
     * @param string|null $field 出错的字段名（注入到 extensions）
     * @return self 验证错误实例
     */
    public static function validation(string $message, ?string $field = null): self
    {
        return new self(
            $message,
            'VALIDATION_ERROR',
            ['field' => $field]
        );
    }

    /**
     * 工厂方法：创建未认证错误
     *
     * @param string $message 错误消息；默认 `Unauthorized`
     * @return self 未认证错误实例
     */
    public static function unauthorized(string $message = 'Unauthorized'): self
    {
        return new self(
            $message,
            'UNAUTHORIZED'
        );
    }

    /**
     * 工厂方法：创建限流错误
     *
     * @param string $message 错误消息；默认 `Too many requests`
     * @return self 限流错误实例
     */
    public static function rateLimited(string $message = 'Too many requests'): self
    {
        return new self(
            $message,
            'RATE_LIMITED'
        );
    }
}
