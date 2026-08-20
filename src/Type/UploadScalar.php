<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Type;

use GraphQL\Error\Error;

/**
 * Upload 标量
 *
 * 用于 multipart 文件上传（graphql-multipart-request-spec）。
 * 解析值由传输层（multipart）注入为 Psr\Http\Message\UploadedFileInterface，
 * 本标量仅声明名称并透传。
 *
 * 架构中的位置：
 * - 位于 Type 目录，是引擎内置的自定义标量
 * - 继承 webonyx/graphql-php CustomScalarType，声明 Upload 标量
 * - 框架无关：传输层如何注入 UploadedFile 由具体 HTTP 适配决定
 *
 * 使用场景：
 * - 文件上传（单文件、多文件）
 * - 遵循 graphql-multipart-request-spec 规范
 *
 * 使用示例：
 * ```php
 * // 在 Schema 中使用
 * type Mutation {
 *     uploadAvatar(file: Upload!): Boolean!
 * }
 *
 * // 客户端通过 multipart 请求上传
 * // file 变量由传输层注入为 UploadedFileInterface 实例
 * ```
 *
 * @see \GraphQL\Type\Definition\CustomScalarType 父类
 * @see DefaultScalars 默认标量聚合
 * @see https://github.com/jaydenseric/graphql-multipart-request-spec multipart 规范
 */
class UploadScalar extends \GraphQL\Type\Definition\CustomScalarType
{
    /**
     * 构造 Upload 标量
     *
     * 定义三个回调：
     * - serialize：禁止序列化输出（Upload 仅用于输入）
     * - parseValue：透传（由 multipart 传输层注入 UploadedFileInterface）
     * - parseLiteral：禁止字面量输入（必须作为变量通过 multipart 提供）
     */
    public function __construct()
    {
        parent::__construct([
            'name' => 'Upload',
            'description' => '文件上传（multipart request）',
            // 序列化：禁止输出，Upload 仅用于输入
            'serialize' => static fn ($value) => throw new Error('Upload 不可序列化输出'),
            // 变量输入：透传（multipart 传输层注入 UploadedFileInterface）
            'parseValue' => static fn ($value) => $value,
            // 字面量输入：禁止，必须通过 multipart 变量提供
            'parseLiteral' => static fn (\GraphQL\Language\AST\Node $valueNode, ?array $variables = null) => throw new Error('Upload 必须作为变量（multipart）提供'),
        ]);
    }
}
