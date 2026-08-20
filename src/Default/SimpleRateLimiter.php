<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\RateLimiterInterface;

/**
 * 简单速率限制器默认实现
 *
 * 提供基础的限流功能，用于无依赖场景（测试、CLI、原型开发）。
 * 使用固定窗口算法：在衰减时间窗口内累计计数，窗口结束后重置。
 *
 * 架构中的位置：
 * - 位于 Default 目录，是 RateLimiterInterface 的默认实现
 * - 适用于单进程环境；生产环境应替换为 Redis 等分布式限流器
 * - 注意：固定窗口算法在窗口边界存在突发流量问题，敏感场景应改用滑动窗口
 *
 * 使用示例：
 * ```php
 * $limiter = new SimpleRateLimiter();
 *
 * // 每分钟最多 100 次
 * if (!$limiter->attempt('api:user:1', 100, 60)) {
 *     throw new GraphQLError::rateLimited();
 * }
 *
 * // 查询剩余次数
 * $remaining = $limiter->remaining('api:user:1', 100);
 * ```
 *
 * @see RateLimiterInterface 实现的接口
 */
class SimpleRateLimiter implements RateLimiterInterface
{
    /** @var array<string, int> 限流计数，键为限流键，值为当前计数 */
    private array $attempts = [];

    /** @var array<string, int> 衰减时间戳，键为限流键，值为窗口结束时间戳 */
    private array $decayTimes = [];

    /** @var int 当前时间戳（构造时初始化，方法调用时刷新） */
    private int $now;

    /**
     * 构造函数，初始化当前时间戳
     */
    public function __construct()
    {
        $this->now = time();
    }

    /**
     * 尝试一次访问（增加计数并判断是否允许）
     *
     * @param string $key 限流键
     * @param int $maxAttempts 最大尝试次数
     * @param int $decaySeconds 衰减时间窗口（秒）；默认 60 秒
     * @return bool 允许访问返回 true，超过限制返回 false
     */
    public function attempt(string $key, int $maxAttempts, int $decaySeconds = 60): bool
    {
        // 先清理过期记录，避免内存泄漏
        $this->cleanupExpired();
        $this->now = time();

        // 首次访问该键时初始化计数与窗口结束时间
        if (!isset($this->attempts[$key])) {
            $this->attempts[$key] = 0;
            $this->decayTimes[$key] = $this->now + $decaySeconds;
        }

        // 已达上限，拒绝访问（不增加计数）
        if ($this->attempts[$key] >= $maxAttempts) {
            return false;
        }

        // 未达上限，增加计数并允许访问
        $this->attempts[$key]++;

        return true;
    }

    /**
     * 获取剩余可尝试次数
     *
     * @param string $key 限流键
     * @param int $maxAttempts 最大尝试次数
     * @return int 剩余次数（>= 0）
     */
    public function remaining(string $key, int $maxAttempts): int
    {
        $this->cleanupExpired();

        // 键不存在（未访问或已过期）返回满额
        if (!isset($this->attempts[$key])) {
            return $maxAttempts;
        }

        // 确保不返回负数
        return max(0, $maxAttempts - $this->attempts[$key]);
    }

    /**
     * 检查是否已超过限制
     *
     * @param string $key 限流键
     * @param int $maxAttempts 最大尝试次数
     * @return bool 已超过限制返回 true，否则返回 false
     */
    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        return $this->remaining($key, $maxAttempts) <= 0;
    }

    /**
     * 获取距离可重试的剩余秒数
     *
     * @param string $key 限流键
     * @return int 剩余秒数；0 表示可以立即重试或键不存在
     */
    public function retryAfter(string $key): int
    {
        $this->now = time();

        // 键不存在，可立即重试
        if (!isset($this->decayTimes[$key])) {
            return 0;
        }

        // 计算窗口结束时间与当前时间的差值
        $remaining = $this->decayTimes[$key] - $this->now;

        // 确保不返回负数
        return max(0, $remaining);
    }

    /**
     * 清除指定键的限流计数
     *
     * @param string $key 限流键
     */
    public function clear(string $key): void
    {
        unset($this->attempts[$key]);
        unset($this->decayTimes[$key]);
    }

    /**
     * 增加一次访问计数（不判断是否超过限制）
     *
     * @param string $key 限流键
     * @param int $decaySeconds 衰减时间窗口（秒）；默认 60 秒
     * @return int 增加后的当前计数
     */
    public function hit(string $key, int $decaySeconds = 60): int
    {
        $this->cleanupExpired();
        $this->now = time();

        // 首次访问该键时初始化
        if (!isset($this->attempts[$key])) {
            $this->attempts[$key] = 0;
            $this->decayTimes[$key] = $this->now + $decaySeconds;
        }

        $this->attempts[$key]++;

        return $this->attempts[$key];
    }

    /**
     * 获取当前计数
     *
     * @param string $key 限流键
     * @return int 当前计数；键不存在返回 0
     */
    public function count(string $key): int
    {
        $this->cleanupExpired();

        return $this->attempts[$key] ?? 0;
    }

    /**
     * 清理过期记录
     *
     * 遍历所有键，窗口已结束的键被清除。
     * 避免内存泄漏：长期运行进程中过期记录需定期清理。
     */
    private function cleanupExpired(): void
    {
        $this->now = time();

        foreach ($this->decayTimes as $key => $decayTime) {
            // 窗口结束时间早于当前时间，表示已过期
            if ($decayTime < $this->now) {
                unset($this->attempts[$key]);
                unset($this->decayTimes[$key]);
            }
        }
    }
}
