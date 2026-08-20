<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Pagination;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Contract\PaginatorInterface;

class PaginationType
{
    private static array $cache = [];

    public static function type(string $nodeTypeName, ObjectType $nodeType): ObjectType
    {
        $cacheKey = $nodeTypeName . '_pagination';

        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        $pagination = new ObjectType([
            'name' => $nodeTypeName . PaginationConstants::SUFFIX,
            'description' => "Offset 分页（{$nodeTypeName}）",
            'fields' => [
                'items' => [
                    'type' => Type::nonNull(Type::listOf(Type::nonNull($nodeType))),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['items'] ?? [];
                    },
                ],
                'total' => [
                    'type' => Type::nonNull(Type::int()),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['total'] ?? 0;
                    },
                ],
                'per_page' => [
                    'type' => Type::nonNull(Type::int()),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['per_page'] ?? PaginationConstants::DEFAULT_PER_PAGE;
                    },
                ],
                'current_page' => [
                    'type' => Type::nonNull(Type::int()),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['current_page'] ?? PaginationConstants::DEFAULT_PAGE;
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
                'last_page' => [
                    'type' => Type::nonNull(Type::int()),
                    'resolve' => static function ($p) {
                        $p = self::normalize($p);
                        return $p['last_page'] ?? PaginationConstants::DEFAULT_PAGE;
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

        self::$cache[$cacheKey] = $pagination;
        return $pagination;
    }

    /**
     * 将 Paginator 对象规范化为数组
     *
     * Resolver 可以返回：
     * 1. 数组（已构建好） → 直接用
     * 2. PaginatorInterface → 自动提取 items/total/perPage/currentPage 并 build
     * 3. Hyperf LengthAwarePaginatorInterface → 同上
     */
    private static function normalize(mixed $p): array
    {
        if (is_array($p)) {
            return $p;
        }

        if ($p instanceof PaginatorInterface) {
            return self::build($p->items(), $p->total(), $p->perPage(), $p->currentPage());
        }

        if (interface_exists(\Hyperf\Contract\LengthAwarePaginatorInterface::class)
            && $p instanceof \Hyperf\Contract\LengthAwarePaginatorInterface) {
            return self::build($p->items(), $p->total(), $p->perPage(), $p->currentPage());
        }

        return is_array($p) ? $p : [];
    }

    public static function build(array $items, int $total, int $perPage, int $currentPage): array
    {
        $lastPage = $perPage > 0 ? (int) ceil($total / $perPage) : 1;
        $from = count($items) > 0 ? ($currentPage - 1) * $perPage + 1 : null;
        $to = $from !== null ? $from + count($items) - 1 : null;

        return [
            'items' => $items,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $currentPage,
            'from' => $from,
            'to' => $to,
            'last_page' => $lastPage,
            'has_more_pages' => $currentPage < $lastPage,
        ];
    }
}
