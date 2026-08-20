<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Pagination;

use Hyperf\Database\Model\Builder;
use Hyperf\Contract\LengthAwarePaginatorInterface;

/**
 * 分页便捷工具 — 从 Query Builder 直接构建分页结果
 *
 * 职责
 * ----
 * 封装三种分页模式的便捷构建方法，直接接受 Hyperf 的 Query Builder（或 Paginator）
 * 并返回与对应分页类型字段结构一致的关联数组，供 GraphQL Resolver 直接返回。
 *
 * 三种分页模式
 * ------------
 * - `paginate()`       → 完整偏移分页（含 total / last_page），对应 {@see PaginationType}
 * - `simplePaginate()` → 简单偏移分页（无 total，通过多取 1 条判断 hasMore），对应 {@see SimplePaginationType}
 * - `cursorPaginate()` → Relay 风格游标分页（edges + pageInfo），对应 {@see ConnectionBuilder}
 *
 * 此外提供游标的编解码辅助方法 {@see encodeCursor()} / {@see decodeCursor()}，
 * 便于在 Resolver 中解析客户端传入的 `after` 参数或生成下一页游标。
 *
 * 使用示例
 * --------
 * ```php
 * // 1. 完整偏移分页
 * $result = PaginationHelper::paginate($query, page: 2, perPage: 15);
 *
 * // 2. 简单分页（避免 COUNT(*)）
 * $result = PaginationHelper::simplePaginate($query, page: 2, perPage: 15);
 *
 * // 3. 游标分页
 * $result = PaginationHelper::cursorPaginate($query, first: 15, after: $args['after'] ?? null);
 *
 * // 4. 游标编解码
 * $cursor = PaginationHelper::encodeCursor(30);          // 'cursor:30' 的 base64
 * $offset = PaginationHelper::decodeCursor($cursor);     // 30
 * ```
 *
 * @see PaginationType        完整偏移分页类型
 * @see SimplePaginationType  简单偏移分页类型
 * @see ConnectionBuilder     Relay 风格游标分页构建器
 */
class PaginationHelper
{
    /**
     * 完整偏移分页 — 从 Query Builder 构建 PaginationType::build() 格式
     *
     * 流程：
     * 1. 对 page / perPage 做下界保护（至少为 1）；
     * 2. 执行 `COUNT(*)` 查询获取总条数；
     * 3. 按 `(page - 1) * perPage` 计算 offset，结合 limit 取出当前页数据；
     * 4. 委托 {@see PaginationType::build()} 组装结果。
     *
     * 注意：本方法会触发一次额外的 `COUNT(*)` 查询，在大数据集上可能较慢。
     * 若不需要总条数，请使用 {@see simplePaginate()}。
     *
     * @param Builder $query  查询构建器（Hyperf Model Builder）
     * @param int     $page   当前页码（1-based，小于 1 会被修正为 1）
     * @param int     $perPage 每页条数（小于 1 会被修正为 1）
     * @return array           符合 PaginationType::build() 格式的关联数组
     */
    public static function paginate(Builder $query, int $page = 1, int $perPage = 15): array
    {
        // 下界保护：页码与每页条数至少为 1
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        // 查询总条数（会触发一次 COUNT(*) SQL）
        $total = $query->count();
        // 按 offset/limit 取出当前页数据，并转为纯数组
        $items = $query->offset(($page - 1) * $perPage)->limit($perPage)->get()->all();

        // 委托 PaginationType::build() 组装完整分页结构
        return PaginationType::build($items, $total, $perPage, $page);
    }

    /**
     * 从 LengthAwarePaginator 构建 PaginationType::build() 格式
     *
     * 当外部已通过 Hyperf 的 `paginate()` 获取到 LengthAwarePaginator 实例时，
     * 可通过本方法将其转换为 GraphQL Resolver 所需的关联数组结构，
     * 避免重复执行分页查询。
     *
     * @param LengthAwarePaginatorInterface $paginator Hyperf 长度感知分页器实例
     * @return array                                    符合 PaginationType::build() 格式的关联数组
     */
    public static function fromPaginator(LengthAwarePaginatorInterface $paginator): array
    {
        // 直接从 paginator 读取各项元数据，无需再次查询
        return PaginationType::build(
            $paginator->items(),
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage()
        );
    }

    /**
     * 简单偏移分页 — 不查 total，只多取 1 条判断 hasMore
     *
     * 流程：
     * 1. 对 page / perPage 做下界保护（至少为 1）；
     * 2. 按 `(page - 1) * perPage` 计算 offset，以 `perPage + 1` 为 limit 取数据；
     * 3. 若取到的条数大于 perPage，说明还有更多页，弹出多余的那一条；
     * 4. 委托 {@see SimplePaginationType::build()} 组装结果。
     *
     * 与 {@see paginate()} 相比，本方法**不执行 COUNT(*)**，仅多取 1 条数据判断是否还有下一页，
     * 在大数据集上性能更优，适用于无限滚动 / 加载更多场景。
     *
     * @param Builder $query  查询构建器（Hyperf Model Builder）
     * @param int     $page   当前页码（1-based，小于 1 会被修正为 1）
     * @param int     $perPage 每页条数（小于 1 会被修正为 1）
     * @return array           符合 SimplePaginationType::build() 格式的关联数组
     */
    public static function simplePaginate(Builder $query, int $page = 1, int $perPage = 15): array
    {
        // 下界保护：页码与每页条数至少为 1
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        // 多取 1 条数据：若返回条数 > perPage 则说明还有更多页
        $items = $query->offset(($page - 1) * $perPage)->limit($perPage + 1)->get()->all();
        // 判断是否还有更多页：取到的条数是否超过 perPage
        $hasMore = count($items) > $perPage;
        // 若还有更多页，弹出多余的那一条，仅保留 perPage 条
        if ($hasMore) {
            array_pop($items);
        }

        // 委托 SimplePaginationType::build() 组装简单分页结构
        return SimplePaginationType::build($items, $perPage, $page, $hasMore);
    }

    /**
     * Relay 风格游标分页 — 从 Query Builder 构建 ConnectionBuilder::build() 格式
     *
     * 流程：
     * 1. 对 first 做下界保护（至少为 1）；
     * 2. 解析 `after` 游标（base64 解码后提取 offset，格式需为 `{cursorPrefix}:N`）；
     * 3. 执行 `COUNT(*)` 查询获取总条数；
     * 4. 按 offset / first 取出当前页节点；
     * 5. 委托 {@see ConnectionBuilder::build()} 组装 Connection 结构。
     *
     * 注意：本方法会触发一次额外的 `COUNT(*)` 查询以填充 totalCount。
     * 若不需要 totalCount，可在 Resolver 中自行跳过 count 调用并直接使用
     * {@see ConnectionBuilder::build()}。
     *
     * @param Builder      $query        查询构建器（Hyperf Model Builder）
     * @param int          $first        每页条数（小于 1 会被修正为 1）
     * @param string|null  $after        base64 编码的游标（`{cursorPrefix}:N` 格式），null 表示从开头取
     * @param string       $cursorPrefix 游标前缀（默认 'cursor'），需与编码时一致
     * @return array                      符合 ConnectionBuilder::build() 格式的关联数组
     */
    public static function cursorPaginate(Builder $query, int $first = 15, ?string $after = null, string $cursorPrefix = 'cursor'): array
    {
        // 下界保护：每页条数至少为 1
        $first = max(1, $first);
        // 偏移量默认为 0（从头开始）
        $offset = 0;

        // 解析 after 游标：base64 解码后需匹配 {cursorPrefix}:N 格式
        if ($after !== null) {
            $decoded = base64_decode($after, true);
            // 仅当解码成功且前缀匹配时才提取 offset，否则保持 0
            if ($decoded !== false && str_starts_with($decoded, $cursorPrefix . ':')) {
                $offset = (int) substr($decoded, strlen($cursorPrefix) + 1);
            }
        }

        // 查询总条数（会触发一次 COUNT(*) SQL）
        $total = $query->count();
        // 按 offset / first 取出当前页节点，并转为纯数组
        $nodes = $query->offset($offset)->limit($first)->get()->all();

        // 委托 ConnectionBuilder::build() 组装 Relay Connection 结构
        return ConnectionBuilder::build($nodes, $total, $first, $offset, $cursorPrefix);
    }

    /**
     * 解析游标参数 — 从 base64 cursor 提取 offset
     *
     * 流程：
     * 1. cursor 为 null 时返回 0；
     * 2. base64 严格模式解码，失败返回 0；
     * 3. 解码结果需以 `{prefix}:` 开头，否则返回 0；
     * 4. 截取冒号后的部分转为整数返回。
     *
     * @param string|null $cursor base64 编码的游标，null 视为从头开始
     * @param string      $prefix 游标前缀（默认 'cursor'），需与编码时一致
     * @return int                解析出的 offset（无法解析时返回 0）
     */
    public static function decodeCursor(?string $cursor, string $prefix = 'cursor'): int
    {
        // null 游标视为从头开始
        if ($cursor === null) {
            return 0;
        }
        // base64 严格模式解码，非法字符时返回 0
        $decoded = base64_decode($cursor, true);
        if ($decoded === false) {
            return 0;
        }
        // 前缀不匹配时返回 0，避免误解析其他来源的游标
        if (!str_starts_with($decoded, $prefix . ':')) {
            return 0;
        }
        // 截取冒号后的数字部分并转为整数
        return (int) substr($decoded, strlen($prefix) + 1);
    }

    /**
     * 编码游标 — 从 offset 生成 base64 cursor
     *
     * 将 offset 编码为 `{prefix}:{offset}` 的 base64 字符串，
     * 便于在 pageInfo.endCursor 中返回给客户端，作为下一页的 `after` 参数。
     *
     * @param int    $offset 偏移量（通常为 1-based 序号）
     * @param string $prefix 游标前缀（默认 'cursor'）
     * @return string         base64 编码的游标字符串
     */
    public static function encodeCursor(int $offset, string $prefix = 'cursor'): string
    {
        // 拼接 {prefix}:{offset} 后 base64 编码
        return base64_encode($prefix . ':' . $offset);
    }
}
