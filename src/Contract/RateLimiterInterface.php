<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 限流接口
 * 
 * 定义 GraphQL 引擎所需的限流接口
 * 适配层需要实现此接口以注入具体的限流实现
 */
interface RateLimiterInterface
{
    /**
     * 尝试限流（增加一次访问计数）
     *
     * @param string $key 限流键
     * @param int $maxAttempts 最大尝试次数
     * @param int $decaySeconds 衰减时间（秒）
     * @return bool 是否允许访问
     */
    public function attempt(string $key, int $maxAttempts, int $decaySeconds = 60): bool;

    /**
     * 获取剩余次数
     *
     * @param string $key 限流键
     * @param int $maxAttempts 最大尝试次数
     * @return int 剩余次数
     */
    public function remaining(string $key, int $maxAttempts): int;

    /**
     * 检查是否超过限制
     *
     * @param string $key 限流键
     * @param int $maxAttempts 最大尝试次数
     * @return bool 是否超过限制
     */
    public function tooManyAttempts(string $key, int $maxAttempts): bool;

    /**
     * 获取距离可重试的秒数
     *
     * @param string $key 限流键
     * @return int 秒数（0 表示可以立即重试）
     */
    public function retryAfter(string $key): int;

    /**
     * 清除限流
     *
     * @param string $key 限流键
     */
    public function clear(string $key): void;

    /**
     * 增加一次访问计数
     *
     * @param string $key 限流键
     * @param int $decaySeconds 衰减时间（秒）
     * @return int 当前计数
     */
    public function hit(string $key, int $decaySeconds = 60): int;

    /**
     * 获取当前计数
     *
     * @param string $key 限流键
     * @return int 当前计数
     */
    public function count(string $key): int;
}
