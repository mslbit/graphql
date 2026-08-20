<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 速率限制器契约
 *
 * 定义 GraphQL 引擎所需的限流接口。
 * 核心包通过此接口在查询执行前校验访问频率，防止滥用与 DDoS。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是引擎与限流后端之间的解耦点
 * - 引擎在字段级或查询级中间件中调用此接口
 * - 适配层需实现此接口以桥接具体限流后端（Redis 计数器、Hyperf 限流器等）
 *
 * 使用示例：
 * ```php
 * // 适配层实现（基于 Redis 固定窗口）
 * class RedisRateLimiter implements RateLimiterInterface {
 *     public function attempt(string $key, int $maxAttempts, int $decaySeconds = 60): bool {
 *         $count = Redis::incr($key);
 *         if ($count === 1) {
 *             Redis::expire($key, $decaySeconds);
 *         }
 *         return $count <= $maxAttempts;
 *     }
 *     // ... 其他方法
 * }
 *
 * // 引擎内消费
 * if (!$limiter->attempt("query:{$userId}", 100, 60)) {
 *     throw new GraphQLError::rateLimited();
 * }
 * ```
 *
 * @see \Maiscraft\GraphQL\Default\SimpleRateLimiter 默认内存实现（固定窗口算法）
 * @see \Maiscraft\GraphQL\Error\GraphQLError::rateLimited() 限流触发时抛出的错误
 */
interface RateLimiterInterface
{
    /**
     * 尝试一次访问（增加计数并判断是否允许）
     *
     * 原子操作：先增加计数，再判断是否超过限制。
     * 若超过限制仍会增加计数（用于统计被拒绝次数）。
     *
     * @param string $key 限流键（如 `query:{$userId}`、`field:{$fieldName}`）
     * @param int $maxAttempts 在衰减窗口内允许的最大尝试次数
     * @param int $decaySeconds 衰减时间窗口（秒）；默认 60 秒
     * @return bool 允许访问返回 true，超过限制返回 false
     */
    public function attempt(string $key, int $maxAttempts, int $decaySeconds = 60): bool;

    /**
     * 获取剩余可尝试次数
     *
     * @param string $key 限流键
     * @param int $maxAttempts 最大尝试次数
     * @return int 剩余次数（>= 0）；键不存在时返回 maxAttempts
     */
    public function remaining(string $key, int $maxAttempts): int;

    /**
     * 检查是否已超过限制
     *
     * @param string $key 限流键
     * @param int $maxAttempts 最大尝试次数
     * @return bool 已超过限制返回 true，否则返回 false
     */
    public function tooManyAttempts(string $key, int $maxAttempts): bool;

    /**
     * 获取距离可重试的剩余秒数
     *
     * 用于在错误响应中告知客户端 `Retry-After` 头。
     *
     * @param string $key 限流键
     * @return int 剩余秒数；0 表示可以立即重试或键不存在
     */
    public function retryAfter(string $key): int;

    /**
     * 清除指定键的限流计数
     *
     * 用于手动重置限流（如管理员解封、测试清理）。
     *
     * @param string $key 限流键
     */
    public function clear(string $key): void;

    /**
     * 增加一次访问计数（不判断是否超过限制）
     *
     * 与 attempt() 的区别：仅计数不判断。用于需要分离计数与判断的场景。
     *
     * @param string $key 限流键
     * @param int $decaySeconds 衰减时间窗口（秒）；默认 60 秒
     * @return int 增加后的当前计数
     */
    public function hit(string $key, int $decaySeconds = 60): int;

    /**
     * 获取当前计数（不增加）
     *
     * @param string $key 限流键
     * @return int 当前计数；键不存在返回 0
     */
    public function count(string $key): int;
}
