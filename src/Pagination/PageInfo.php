<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Pagination;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

/**
 * Relay 风格游标分页 PageInfo 类型
 *
 * 职责
 * ----
 * 定义 Relay 规范中的 PageInfo ObjectType，描述游标分页的元信息：
 * 是否有下一页、是否有上一页、当前页首尾游标。该类型框架无关，
 * 可在任意使用本引擎的项目中复用，由 {@see ConnectionBuilder} 在构造
 * Connection 时作为 `pageInfo` 字段的类型引用。
 *
 * 生成的 GraphQL 类型结构
 * -----------------------
 * ```graphql
 * type PageInfo {
 *   hasNextPage: Boolean!      # 是否有下一页
 *   hasPreviousPage: Boolean!  # 是否有上一页
 *   startCursor: String        # 当前页第一条边的游标（空页为 null）
 *   endCursor: String          # 当前页最后一条边的游标（空页为 null）
 * }
 * ```
 *
 * 使用示例
 * --------
 * ```php
 * // 通常不直接使用，而是由 ConnectionBuilder::type() 内部引用：
 * // 'pageInfo' => ['type' => Type::nonNull(PageInfo::type()), ...]
 *
 * // 如需单独获取类型实例：
 * $pageInfoType = PageInfo::type();
 * ```
 *
 * 设计说明
 * --------
 * - 不做类型缓存：PageInfo 为全局单例类型（name 固定为 'PageInfo'），
 *   由底层 GraphQL 类型系统保证唯一性，故无需在本类内额外缓存。
 *
 * @see ConnectionBuilder 引用本类型作为 Connection.pageInfo 字段类型
 */
class PageInfo
{
    /**
     * 构建 PageInfo ObjectType
     *
     * 构造包含 hasNextPage / hasPreviousPage / startCursor / endCursor
     * 四个字段的 ObjectType，各字段的 resolver 均从传入的关联数组中取值，
     * 缺失时 has* 字段默认 false、cursor 字段默认 null。
     *
     * @return ObjectType 生成的 `PageInfo` 类型
     */
    public static function type(): ObjectType
    {
        return new ObjectType([
            'name' => 'PageInfo',
            'description' => '游标分页元信息',
            'fields' => [
                // 是否有下一页：非空 Boolean，缺失时默认 false
                'hasNextPage' => [
                    'type' => Type::nonNull(Type::boolean()),
                    'resolve' => static fn($info) => (bool) ($info['hasNextPage'] ?? false),
                ],
                // 是否有上一页：非空 Boolean，缺失时默认 false
                'hasPreviousPage' => [
                    'type' => Type::nonNull(Type::boolean()),
                    'resolve' => static fn($info) => (bool) ($info['hasPreviousPage'] ?? false),
                ],
                // 起始游标：可空 String，空页时为 null
                'startCursor' => [
                    'type' => Type::string(),
                    'resolve' => static fn($info) => $info['startCursor'] ?? null,
                ],
                // 结束游标：可空 String，空页时为 null
                'endCursor' => [
                    'type' => Type::string(),
                    'resolve' => static fn($info) => $info['endCursor'] ?? null,
                ],
            ],
        ]);
    }
}
