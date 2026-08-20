<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Pagination;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

/**
 * Relay 风格游标（Cursor）分页 Connection 构建器
 *
 * 职责
 * ----
 * 给定一个节点类型（NodeType），生成与之配套的 Relay 风格 Connection ObjectType，
 * 包含 edges（带 cursor 的边列表）、nodes（便捷的节点列表）、pageInfo（分页元信息）
 * 与 totalCount（总条数）。同时提供从结果集构建 connection 数据结构的便捷方法。
 *
 * 与偏移分页（{@see PaginationType}）相比，游标分页通过 base64 编码的 cursor 标识位置，
 * 更适合无限滚动与大数据集场景，且不受数据变动导致的偏移漂移影响。
 *
 * 生成的 GraphQL 类型结构
 * -----------------------
 * ```graphql
 * type {Node}Connection {
 *   edges: [{Node}Edge!]!      # 边列表
 *   nodes: [{Node}!]!          # 便捷节点列表（等价于 edges.map(e => e.node)）
 *   pageInfo: PageInfo!        # 分页元信息
 *   totalCount: Int!           # 总条数
 * }
 *
 * type {Node}Edge {
 *   node: {Node}!              # 节点本体
 *   cursor: String!            # base64 编码的游标（cursor:N 格式）
 * }
 *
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
 * // 1. 注册类型（nodeType 为 ObjectType 实例，最近重构后不再接受字符串）
 * $userConnection = ConnectionBuilder::type('User', $userType);
 *
 * // 2. 在 Resolver 中构建数据
 * $result = ConnectionBuilder::build($users, 120, 15, 15);
 * // 返回:
 * // [
 * //   'edges' => [['node' => $user1, 'cursor' => '...'], ...],
 * //   'pageInfo' => [
 * //     'hasNextPage' => true,
 * //     'hasPreviousPage' => true,
 * //     'startCursor' => '...',
 * //     'endCursor' => '...',
 * //   ],
 * //   'totalCount' => 120,
 * // ]
 * ```
 *
 * 设计说明
 * --------
 * - 类型按节点名称缓存，同一节点重复调用不会重复构建 Connection / Edge 类型。
 * - `type()` 方法接受 `ObjectType` 实例（而非字符串），这是最近的重构变更，
 *   以便在构造 Edge 时直接复用已构建的节点类型实例。
 * - 游标格式为 `base64({cursorPrefix}:{1-based 序号})`，默认前缀为 `cursor`。
 *
 * @see PageInfo          PageInfo 类型定义
 * @see PaginationType    偏移分页（完整版）
 * @see PaginationHelper::cursorPaginate() 从 Query Builder 直接构建 Connection 的便捷方法
 */
class ConnectionBuilder
{
    /**
     * 类型缓存表
     *
     * 以节点名称为键缓存已生成的 Connection ObjectType，
     * 避免在同一请求中重复构造相同的 Connection 及其配套 Edge 类型。
     *
     * @var array<string, ObjectType>
     */
    private static array $cache = [];

    /**
     * 构建（或从缓存读取）指定节点类型的 Relay Connection ObjectType
     *
     * 流程：
     * 1. 以 `nodeTypeName` 为缓存键查找，命中则直接返回；
     * 2. 未命中则先构造 `{Node}Edge` 类型（含 node + cursor）；
     * 3. 再构造 `{Node}Connection` 类型（含 edges + nodes + pageInfo + totalCount）；
     * 4. 写入缓存后返回。
     *
     * @param string     $nodeTypeName 节点类型名称（如 'User'），用于生成 `{Node}Connection` / `{Node}Edge` 类型名
     * @param ObjectType $nodeType     节点 ObjectType 实例（最近重构后接受 ObjectType 而非字符串），
     *                                 作为 Edge.node 与 Connection.nodes 的元素类型
     * @return ObjectType              生成的 `{Node}Connection` 类型
     */
    public static function type(string $nodeTypeName, ObjectType $nodeType): ObjectType
    {
        // 命中缓存则直接返回，避免重复构造 Connection 及 Edge
        if (isset(self::$cache[$nodeTypeName])) {
            return self::$cache[$nodeTypeName];
        }

        // 构造 Edge 类型：每条边包含节点本体与 base64 游标
        $edgeType = new ObjectType([
            'name' => $nodeTypeName . 'Edge',
            'fields' => [
                // 节点本体：非空节点类型
                'node' => [
                    'type' => Type::nonNull($nodeType),
                    'resolve' => static fn($edge) => $edge['node'],
                ],
                // 游标：非空 String，base64 编码的位置标识
                'cursor' => [
                    'type' => Type::nonNull(Type::string()),
                    'resolve' => static fn($edge) => $edge['cursor'],
                ],
            ],
        ]);

        // 构造 Connection 类型：edges + nodes + pageInfo + totalCount
        $connection = new ObjectType([
            'name' => $nodeTypeName . 'Connection',
            'fields' => [
                'edges' => [
                    'type' => Type::nonNull(Type::listOf(Type::nonNull($edgeType))),
                    'resolve' => static function ($conn) {
                        $conn = self::normalize($conn);
                        return $conn['edges'];
                    },
                ],
                'nodes' => [
                    'type' => Type::nonNull(Type::listOf(Type::nonNull($nodeType))),
                    'resolve' => static function ($conn) {
                        $conn = self::normalize($conn);
                        return array_map(static fn($e) => $e['node'], $conn['edges']);
                    },
                ],
                'pageInfo' => [
                    'type' => Type::nonNull(PageInfo::type()),
                    'resolve' => static function ($conn) {
                        $conn = self::normalize($conn);
                        return $conn['pageInfo'];
                    },
                ],
                'totalCount' => [
                    'type' => Type::nonNull(Type::int()),
                    'resolve' => static function ($conn) {
                        $conn = self::normalize($conn);
                        return $conn['totalCount'] ?? 0;
                    },
                ],
            ],
        ]);

        // 写入缓存，后续相同节点的调用将直接复用
        self::$cache[$nodeTypeName] = $connection;
        return $connection;
    }

    /**
     * 将节点列表组装为 Relay Connection 数据结构（供 Resolver 返回）
     *
     * 流程：
     * 1. 遍历节点列表，为每个节点生成 base64 游标（`{cursorPrefix}:{offset + i + 1}`），
     *    组装成 `['node' => ..., 'cursor' => ...]` 形式的 edge；
     * 2. 计算 pageInfo：
     *    - `hasNextPage` = (offset + count(nodes)) < total；
     *    - `hasPreviousPage` = offset > 0；
     *    - `startCursor` / `endCursor` 取首尾 edge 的游标，空列表时为 null。
     *
     * @param array<int, mixed> $nodes        当前页节点列表（已按 offset/limit 取出）
     * @param int               $total        总条数
     * @param int               $limit        每页大小（用于判断 hasNextPage）
     * @param int               $offset       当前偏移量（用于计算游标序号与 hasPreviousPage，默认 0）
     * @param string            $cursorPrefix 游标前缀（默认 'cursor'），用于 base64 编码格式
     * @return array                            符合 ConnectionBuilder::type() 字段结构的关联数组
     */
    public static function build(array $nodes, int $total, int $limit, int $offset = 0, string $cursorPrefix = 'cursor'): array
    {
        $edges = [];
        foreach ($nodes as $i => $node) {
            $cursor = base64_encode($cursorPrefix . ':' . ($offset + $i + 1));
            $edges[] = ['node' => $node, 'cursor' => $cursor];
        }

        return [
            'edges' => $edges,
            'pageInfo' => [
                'hasNextPage' => ($offset + count($nodes)) < $total,
                'hasPreviousPage' => $offset > 0,
                'startCursor' => $edges[0]['cursor'] ?? null,
                'endCursor' => $edges[array_key_last($edges)]['cursor'] ?? null,
            ],
            'totalCount' => $total,
        ];
    }

    private static function normalize(mixed $p): array
    {
        if (is_array($p) && isset($p['edges'])) {
            return $p;
        }

        if (interface_exists(\Hyperf\Contract\LengthAwarePaginatorInterface::class)
            && $p instanceof \Hyperf\Contract\LengthAwarePaginatorInterface) {
            $offset = ($p->currentPage() - 1) * $p->perPage();
            return self::build($p->items(), $p->total(), $p->perPage(), $offset);
        }

        return [
            'edges' => [],
            'pageInfo' => [
                'hasNextPage' => false,
                'hasPreviousPage' => false,
                'startCursor' => null,
                'endCursor' => null,
            ],
            'totalCount' => 0,
        ];
    }
}
