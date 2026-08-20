<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 字段级缓存注解 — 标注在 Resolver 方法上
 *
 * 由 FieldCacheMiddleware 读取，对该字段的解析结果进行缓存。
 * 支持身份差异隔离，确保不同用户/权限看到不同缓存。
 *
 * 参数说明：
 * - key:       缓存键，未设置时由 FieldExecutionContext::buildCacheKey() 自动生成
 * - prefix:    缓存键前缀（key 为空时使用）
 * - ttl:       缓存有效期（秒），null 表示使用缓存驱动默认策略
 * - guard:     是否按登录状态区分缓存（true 时，已登录/未登录各一份）
 * - userId:    是否按用户 ID 区分缓存（true 时，每个用户各一份）
 * - abilities: 按权限标识区分缓存（不同权限集各一份）
 *
 * 身份差异缓存键生成：
 * ```
 * 无身份差异：  graphql:Query:products:root:md5(args)
 * guard=true:   graphql:Query:products:root:md5(args):auth    或 :guest
 * userId=true:  graphql:Query:products:root:md5(args):uid:123
 * abilities:    graphql:Query:products:root:md5(args):perm:order:view
 * ```
 *
 * 使用示例：
 * ```php
 * // 公开数据，所有用户共享同一缓存
 * #[Cache(ttl: 300)]
 * public function products(): array { ... }
 *
 * // 按登录状态区分（已登录用户看到个性化数据，未登录看到公开数据）
 * #[Cache(ttl: 600, guard: true)]
 * public function recommendations(): array { ... }
 *
 * // 按用户 ID 区分（每个用户看到自己的数据）
 * #[Cache(ttl: 300, userId: true)]
 * public function myOrders(): array { ... }
 *
 * // 按权限区分（管理员看到全量，普通用户看到受限版本）
 * #[Cache(ttl: 600, abilities: ['commerce:view', 'commerce:manage'])]
 * public function dashboardStats(): array { ... }
 * ```
 *
 * @see \Maiscraft\GraphQL\Middleware\Builtins\FieldCacheMiddleware 读取此注解的中间件
 * @see \Maiscraft\GraphQL\Executor\FieldExecutionContext::buildCacheKey() 缓存键生成
 */
#[Attribute(Attribute::TARGET_METHOD)]
class Cache extends Annotation
{
    /**
     * @param string|null $key 缓存键（null 时自动生成）
     * @param string $prefix 缓存键前缀
     * @param int|null $ttl 缓存有效期（秒）
     * @param bool $guard 是否按登录状态区分缓存
     * @param bool $userId 是否按用户 ID 区分缓存
     * @param array<string> $abilities 按权限标识区分缓存
     */
    public function __construct(
        public ?string $key = null,
        public string $prefix = '',
        public ?int $ttl = null,
        public bool $guard = false,
        public bool $userId = false,
        public array $abilities = [],
    ) {}
}
