<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Executor\FieldExecutionContext;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;
use Maiscraft\GraphQL\Annotation\Cache;
use Maiscraft\GraphQL\Contract\CacheInterface;

/**
 * 字段级缓存中间件
 *
 * 在每个字段解析时检查/写入缓存
 */
class FieldCacheMiddleware implements FieldMiddlewareInterface
{
    public function __construct(
        private CacheInterface $cache
    ) {}

    public function handleField(FieldExecutionContext $context, callable $next): mixed
    {
        // 只对带 @Cache 注解的字段生效
        $cacheAnnotation = $context->getAnnotation(Cache::class);
        if (!$cacheAnnotation) {
            return $next($context);
        }

        $key = $cacheAnnotation->key ?? $context->buildCacheKey($cacheAnnotation->prefix);
        $ttl = $cacheAnnotation->ttl;

        // 检查缓存
        if ($this->cache->has($key)) {
            return $this->cache->get($key);
        }

        // 执行 resolver
        $result = $next($context);

        // 写入缓存
        $this->cache->set($key, $result, $ttl);

        return $result;
    }
}
