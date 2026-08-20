<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Type;

use GraphQL\Type\Definition\Type;

/**
 * 默认自定义标量聚合
 *
 * 提供引擎内置的全部自定义标量实例，方便业务方一次性注册到 Schema。
 *
 * 架构中的位置：
 * - 位于 Type 目录，聚合引擎所有内置自定义标量
 * - 在 Schema 构建时调用 all() 一次性注册所有标量
 * - 框架无关，跨项目复用
 *
 * 包含的标量：
 * - DateTimeScalar：日期时间
 * - DecimalScalar：高精度十进制
 * - JsonScalar：任意 JSON 值
 * - UploadScalar：文件上传
 *
 * 使用示例：
 * ```php
 * // 一次性注册所有内置标量
 * foreach (DefaultScalars::all() as $scalar) {
 *     $typeRegistry->register($scalar->name, $scalar);
 * }
 * ```
 *
 * @see DateTimeScalar 日期时间标量
 * @see DecimalScalar 高精度十进制标量
 * @see JsonScalar JSON 标量
 * @see UploadScalar 文件上传标量
 */
final class DefaultScalars
{
    /**
     * 获取所有内置自定义标量实例
     *
     * @return array<int, Type> 自定义标量实例列表
     */
    public static function all(): array
    {
        return [
            new DateTimeScalar(),
            new DecimalScalar(),
            new JsonScalar(),
            new UploadScalar(),
        ];
    }
}
