<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 分页器契约 —— 框架无关的分页结果抽象
 *
 * 所有框架的 Paginator 适配器都实现此接口，
 * 使核心分页转换逻辑不依赖任何具体框架。
 *
 * @see \Maiscraft\GraphQL\Collector\RootFieldCollector 使用此接口做自动分页转换
 * @see \Maiscraft\GraphQL\Pagination\PaginationType 分页类型构建器
 */
interface PaginatorInterface
{
    /**
     * 获取当前页数据项
     *
     * @return array 数据项数组（元素可能是 Model、DTO、stdClass 等）
     */
    public function items(): array;

    /**
     * 获取满足查询条件的总条数
     *
     * @return int
     */
    public function total(): int;

    /**
     * 获取每页条数
     *
     * @return int
     */
    public function perPage(): int;

    /**
     * 获取当前页码（1-based）
     *
     * @return int
     */
    public function currentPage(): int;
}