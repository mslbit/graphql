<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Executor\ExecutionContext;
use Maiscraft\GraphQL\Contract\CacheInterface;

/**
 * 全局缓存中间件（查询级）
 *
 * 对整个查询结果按查询指纹（query + variables + operationName）进行缓存。
 * 适用于查询结果全局一致的场景（如公共数据查询）。
 *
 * 字段级细粒度缓存由 FieldCacheMiddleware 通过 #[Cache] 注解实现。
 */
class CacheMiddleware implements MiddlewareInterface
{
    private CacheInterface $cache;

    /**
     * @param CacheInterface $cache 缓存实现
     * @param int $ttl 默认缓存时间（秒），0 表示不启用全局缓存
     * @param string $prefix 缓存键前缀
     */
    public function __construct(
        CacheInterface $cache,
        private int $ttl = 0,
        private string $prefix = 'graphql:query'
    ) {
        $this->cache = $cache;
    }

    public function handle(ExecutionContext $context, callable $next): mixed
    {
        // ttl 为 0 表示不启用全局查询缓存
        if ($this->ttl <= 0) {
            return $next($context);
        }

        $key = $this->buildKey($context);

        if ($this->cache->has($key)) {
            return $this->cache->get($key);
        }

        $result = $next($context);

        $this->cache->set($key, $result, $this->ttl);

        return $result;
    }

    public function getName(): string
    {
        return 'cache';
    }

    /**
     * 构建查询指纹缓存键
     *
     * 基于 query + variables + operationName 的 MD5 哈希
     */
    private function buildKey(ExecutionContext $context): string
    {
        $fingerprint = md5(json_encode([
            'query' => $context->getQuery(),
            'variables' => $context->getVariables(),
            'operationName' => $context->getOperationName(),
        ]));

        return sprintf('%s:%s', $this->prefix, $fingerprint);
    }
}
