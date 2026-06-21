<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * GraphQL Resolver 接口
 * 实现此接口的类被识别为 GraphQL 解析器入口
 * 扫描时仅收集实现了此接口的类作为 Resolver，忽略无关类
 */
interface ResolverInterface
{
}