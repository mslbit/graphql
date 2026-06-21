<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\RateLimiterInterface;

/**
 * 简单限流器实现
 * 
 * 提供基础的限流功能，用于无依赖场景
 * 使用固定窗口算法
 */
class SimpleRateLimiter implements RateLimiterInterface
{
    private array $attempts = [];
    private array $decayTimes = [];
    private int $now;

    public function __construct()
    {
        $this->now = time();
    }

    /**
     * 尝试限流（增加一次访问计数）
     */
    public function attempt(string $key, int $maxAttempts, int $decaySeconds = 60): bool
    {
        $this->cleanupExpired();
        $this->now = time();

        if (!isset($this->attempts[$key])) {
            $this->attempts[$key] = 0;
            $this->decayTimes[$key] = $this->now + $decaySeconds;
        }

        if ($this->attempts[$key] >= $maxAttempts) {
            return false;
        }

        $this->attempts[$key]++;

        return true;
    }

    /**
     * 获取剩余次数
     */
    public function remaining(string $key, int $maxAttempts): int
    {
        $this->cleanupExpired();

        if (!isset($this->attempts[$key])) {
            return $maxAttempts;
        }

        return max(0, $maxAttempts - $this->attempts[$key]);
    }

    /**
     * 检查是否超过限制
     */
    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        return $this->remaining($key, $maxAttempts) <= 0;
    }

    /**
     * 获取距离可重试的秒数
     */
    public function retryAfter(string $key): int
    {
        $this->now = time();

        if (!isset($this->decayTimes[$key])) {
            return 0;
        }

        $remaining = $this->decayTimes[$key] - $this->now;

        return max(0, $remaining);
    }

    /**
     * 清除限流
     */
    public function clear(string $key): void
    {
        unset($this->attempts[$key]);
        unset($this->decayTimes[$key]);
    }

    /**
     * 增加一次访问计数
     */
    public function hit(string $key, int $decaySeconds = 60): int
    {
        $this->cleanupExpired();
        $this->now = time();

        if (!isset($this->attempts[$key])) {
            $this->attempts[$key] = 0;
            $this->decayTimes[$key] = $this->now + $decaySeconds;
        }

        $this->attempts[$key]++;

        return $this->attempts[$key];
    }

    /**
     * 获取当前计数
     */
    public function count(string $key): int
    {
        $this->cleanupExpired();

        return $this->attempts[$key] ?? 0;
    }

    /**
     * 清理过期记录
     */
    private function cleanupExpired(): void
    {
        $this->now = time();

        foreach ($this->decayTimes as $key => $decayTime) {
            if ($decayTime < $this->now) {
                unset($this->attempts[$key]);
                unset($this->decayTimes[$key]);
            }
        }
    }
}
