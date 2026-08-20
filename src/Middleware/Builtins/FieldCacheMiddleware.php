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
 * 职责：
 *   - 在每个字段解析时检查/写入缓存，实现细粒度的字段结果缓存。
 *   - 仅对带 `#[Cache]` 注解的字段生效，无注解字段直接透传到下游。
 *   - 命中缓存时短路字段解析，不调用 `$next($context)`，跳过实际 resolver。
 *   - 支持身份差异隔离（guard/userId/abilities），确保不同用户/权限看到不同缓存。
 *
 * 缓存键策略：
 *   - 优先使用注解显式指定的 `#[Cache(key: 'xxx')]`。
 *   - 未指定时回退到 `FieldExecutionContext::buildCacheKey(prefix, cacheAnnotation)`，
 *     基于父对象类型 + 字段名 + 参数 + 父对象 id + 身份差异后缀生成。
 *
 * 序列化安全：
 *   - 缓存写入前尝试将结果转为可序列化格式（数组/标量）
 *   - 如果结果无法序列化（如含 Closure），跳过缓存写入，直接返回结果
 *
 * 使用示例：
 *   ```php
 *   // 公开数据，所有用户共享
 *   #[Cache(ttl: 300)]
 *   public function products(): array { ... }
 *
 *   // 按用户区分
 *   #[Cache(ttl: 300, userId: true)]
 *   public function myOrders(): array { ... }
 *
 *   // 按登录状态区分
 *   #[Cache(ttl: 600, guard: true)]
 *   public function recommendations(): array { ... }
 *
 *   // 按权限区分
 *   #[Cache(ttl: 600, abilities: ['commerce:view'])]
 *   public function dashboardStats(): array { ... }
 *   ```
 *
 * @see \Maiscraft\GraphQL\Annotation\Cache Cache 注解
 * @see \Maiscraft\GraphQL\Contract\CacheInterface 缓存抽象接口
 * @see \Maiscraft\GraphQL\Executor\FieldExecutionContext 字段执行上下文
 */
class FieldCacheMiddleware implements FieldMiddlewareInterface
{
    /**
     * @param CacheInterface $cache 缓存实现（Redis/Memcached/内存等）
     */
    public function __construct(
        private CacheInterface $cache
    ) {}

    /**
     * 处理单个字段的缓存逻辑
     *
     * 执行流程：
     *   1. 读取字段上的 `#[Cache]` 注解；无注解则直接透传
     *   2. 确定缓存键：优先用注解 `key`，否则由上下文自动生成（含身份差异后缀）
     *   3. 缓存命中：直接返回缓存值，短路字段 resolver
     *   4. 缓存未命中：调用 `$next($context)` 执行 resolver
     *   5. 结果可序列化时写入缓存；不可序列化时跳过缓存，直接返回
     *
     * @param FieldExecutionContext $context 当前字段执行上下文
     * @param callable $next 字段管道中的下一个处理器
     * @return mixed 缓存命中则返回缓存值，否则返回字段 resolver 执行结果
     */
    public function handleField(FieldExecutionContext $context, callable $next): mixed
    {
        $cacheAnnotation = $context->getAnnotation(Cache::class);
        if (!$cacheAnnotation instanceof Cache) {
            return $next($context);
        }

        $key = $cacheAnnotation->key ?? $context->buildCacheKey(
            $cacheAnnotation->prefix ?: null,
            $cacheAnnotation
        );
        $ttl = $cacheAnnotation->ttl ?? 60;

        if ($this->cache->has($key)) {
            return $this->cache->get($key);
        }

        $result = $next($context);

        $serializable = $this->toSerializable($result);
        if ($serializable !== null) {
            $this->cache->set($key, $serializable, $ttl);
        }

        return $result;
    }

    /**
     * 将结果转为可序列化格式
     *
     * 策略：
     * - 数组/标量/null：直接可序列化
     * - 对象有 toArray() 方法：调用 toArray()
     * - 对象实现 JsonSerializable：json_encode → json_decode 转为数组
     * - 其他（含 Closure 的对象）：返回 null，跳过缓存
     *
     * @param mixed $value 待序列化的值
     * @return mixed|null 可序列化的值，或 null（不可序列化）
     */
    private function toSerializable(mixed $value): mixed
    {
        if ($value === null || is_scalar($value) || is_array($value)) {
            return $value;
        }

        if (is_object($value)) {
            if (method_exists($value, 'toArray')) {
                return $value->toArray();
            }
            if ($value instanceof \JsonSerializable) {
                return json_decode(json_encode($value), true);
            }
        }

        return null;
    }
}
