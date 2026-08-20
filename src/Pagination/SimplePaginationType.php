<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Pagination;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

/**
 * 简单偏移分页类型（轻量版，不计算 total / last_page）
 *
 * 职责
 * ----
 * 给定一个节点类型（NodeType），生成与之配套的「轻量偏移分页」GraphQL ObjectType。
 * 与 {@see PaginationType} 不同，本类型**不查询也不返回总条数 total 与末页页码 last_page**，
 * 仅通过多取 1 条数据的方式判断 `has_more_pages`，从而避免大数据集下 `COUNT(*)` 的性能开销。
 * 适用于无限滚动、加载更多等不需要总页数导航的场景。
 *
 * 生成的 GraphQL 类型结构
 * -----------------------
 * ```graphql
 * type {Node}SimplePagination {
 *   items: [{Node}!]!         # 当前页数据列表（字段名为 items，与现有 schema 保持一致）
 *   per_page: Int!            # 每页条数
 *   current_page: Int!        # 当前页码（1-based）
 *   from: Int                 # 当前页起始序号（1-based，空页为 null）
 *   to: Int                   # 当前页结束序号（1-based，空页为 null）
 *   has_more_pages: Boolean!  # 是否还有更多页（通过多取 1 条判断）
 * }
 * ```
 *
 * 使用示例
 * --------
 * ```php
 * // 1. 注册类型
 * $userSimplePagination = SimplePaginationType::type('User', $userType);
 *
 * // 2. 在 Resolver 中构建数据（hasMore 由调用方根据「多取 1 条」逻辑判断）
 * $result = SimplePaginationType::build($users, 15, 2, true);
 * // 返回:
 * // [
 * //   'items' => [...15 个用户...],
 * //   'per_page' => 15,
 * //   'current_page' => 2,
 * //   'from' => 16,
 * //   'to' => 30,
 * //   'has_more_pages' => true,
 * // ]
 * ```
 *
 * 设计说明
 * --------
 * - 类型按节点名称缓存（`{Node}_simple_pagination`），同一节点重复调用不会重复构建。
 * - 字段名使用 `items`（而非 `data`），与 PaginationType 保持一致。
 *
 * @see PaginationType    含 total/last_page 的完整偏移分页版本
 * @see ConnectionBuilder Relay 风格游标分页
 * @see PaginationHelper::simplePaginate() 从 Query Builder 直接构建简单分页的便捷方法
 */
class SimplePaginationType
{
    /**
     * 类型缓存表
     *
     * 以「节点名 + _simple_pagination」为键缓存已生成的 ObjectType，
     * 避免在同一请求中重复构造相同的简单分页类型实例。
     *
     * @var array<string, ObjectType>
     */
    private static array $cache = [];

    /**
     * 构建（或从缓存读取）指定节点类型的简单偏移分页 ObjectType
     *
     * 流程：
     * 1. 以 `{nodeTypeName}_simple_pagination` 为缓存键查找，命中则直接返回；
     * 2. 未命中则构造包含 items / per_page / current_page / from / to /
     *    has_more_pages 六个字段的 ObjectType；
     * 3. 写入缓存后返回。
     *
     * @param string     $nodeTypeName 节点类型名称（如 'User'），用于生成 `{Node}SimplePagination` 类型名
     * @param ObjectType $nodeType     节点 ObjectType 实例，作为 items 列表元素类型
     * @return ObjectType              生成的 `{Node}SimplePagination` 类型
     */
    public static function type(string $nodeTypeName, ObjectType $nodeType): ObjectType
    {
        // 拼接缓存键：节点名 + _simple_pagination，与完整分页类型键空间隔离
        $cacheKey = $nodeTypeName . '_simple_pagination';

        // 命中缓存则直接返回，避免重复构造 ObjectType
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        // 构造简单分页 ObjectType（无 total / last_page 字段）
        $pagination = new ObjectType([
            'name' => $nodeTypeName . 'SimplePagination',
            'description' => "简单分页（{$nodeTypeName}，无 total）",
            'fields' => [
                'items' => [
                    'type' => Type::nonNull(Type::listOf(Type::nonNull($nodeType))),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['items'] ?? [];
                    },
                ],
                'per_page' => [
                    'type' => Type::nonNull(Type::int()),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['per_page'] ?? 15;
                    },
                ],
                'current_page' => [
                    'type' => Type::nonNull(Type::int()),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['current_page'] ?? 1;
                    },
                ],
                'from' => [
                    'type' => Type::int(),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['from'] ?? null;
                    },
                ],
                'to' => [
                    'type' => Type::int(),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['to'] ?? null;
                    },
                ],
                'has_more_pages' => [
                    'type' => Type::nonNull(Type::boolean()),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return (bool) ($p['has_more_pages'] ?? false);
                    },
                ],
            ],
        ]);

        // 写入缓存，后续相同节点的调用将直接复用
        self::$cache[$cacheKey] = $pagination;
        return $pagination;
    }

    /**
     * 从分页数据构建结果结构（供 Resolver 返回）
     *
     * 根据当前页数据、每页条数、当前页码与「是否还有更多」标志，自动计算起始/结束序号，
     * 组装成与 SimplePaginationType 字段一一对应的数组。
     *
     * 计算规则：
     * - `from` = (current_page - 1) * per_page + 1，空页时为 null；
     * - `to` = from + count(items) - 1，空页时为 null。
     *
     * 注意：`has_more_pages` 由调用方传入，通常通过「多取 1 条」的方式判断
     * （见 {@see PaginationHelper::simplePaginate()}）。
     *
     * @param array $items       当前页数据（已按 offset/limit 取出）
     * @param int   $perPage     每页条数
     * @param int   $currentPage 当前页码（1-based）
     * @param bool  $hasMore     是否还有更多页（由调用方判断后传入）
     * @return array             符合 SimplePaginationType 字段结构的关联数组
     */
    public static function build(array $items, int $perPage, int $currentPage, bool $hasMore): array
    {
        $from = count($items) > 0 ? ($currentPage - 1) * $perPage + 1 : null;
        $to = $from !== null ? $from + count($items) - 1 : null;

        return [
            'items' => $items,
            'per_page' => $perPage,
            'current_page' => $currentPage,
            'from' => $from,
            'to' => $to,
            'has_more_pages' => $hasMore,
        ];
    }

    private static function normalize(mixed $p): array
    {
        if (is_array($p)) {
            return $p;
        }

        if (interface_exists(\Hyperf\Contract\LengthAwarePaginatorInterface::class)
            && $p instanceof \Hyperf\Contract\LengthAwarePaginatorInterface) {
            $hasMore = $p->currentPage() < ($p->lastPage() ?? 1);
            return self::build($p->items(), $p->perPage(), $p->currentPage(), $hasMore);
        }

        return [];
    }
}
