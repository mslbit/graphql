<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Engine;

use Maiscraft\GraphQL\Contract\CacheInterface;
use Maiscraft\GraphQL\Contract\ValidatorInterface;
use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Contract\EventDispatcherInterface;
use Maiscraft\GraphQL\Contract\RateLimiterInterface;
use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;

/**
 * 引擎配置 —— GraphQLEngine 的唯一配置入口
 *
 * 采用 Builder 模式（链式调用），所有 setter 返回 `$this`。
 *
 * 配置分三类：
 * 1. 标量配置：debug、maxQueryDepth、rateLimit 等
 * 2. 服务配置：container、cache、logger 等（通过 autoWire 或 setter 注入）
 * 3. 中间件配置：middlewares（查询级）、fieldMiddlewares（字段级）
 *
 * 使用示例：
 * ```php
 * // 方式一：autoWire（推荐，从容器自动拉取服务）
 * $config = EngineConfig::autoWire($container)
 *     ->setScanPaths(['/app/src/GraphQL'])
 *     ->setDebug(true)
 *     ->setMaxQueryDepth(20);
 *
 * // 方式二：手动创建（用于测试或无容器的场景）
 * $config = EngineConfig::create()
 *     ->setContainer(new SimpleContainer())
 *     ->setCache(new InMemoryCache())
 *     ->setLogger(new NullLogger())
 *     ->setScanPaths(['/app/src/GraphQL']);
 *
 * // 方式三：追加单个中间件
 * $config->addMiddleware(new MyCustomMiddleware());
 * $config->addFieldMiddleware(new MyFieldMiddleware());
 * ```
 *
 * @see GraphQLEngine 使用此配置的引擎
 * @see \Maiscraft\GraphQL\GraphQL\graphql-hyperf\ConfigProvider autoWire 的典型调用方
 */
class EngineConfig
{
    /**
     * 文件系统扫描路径
     *
     * ClassScanner 会遍历这些目录下的所有 `.php` 文件，用于：
     * 1. 发现带 `#[Type]`/`#[Interface]`/`#[Union]` 注解的类型类
     * 2. 发现实现 ResolverInterface 或含 `#[Query]`/`#[Mutation]` 方法的 Resolver 类
     * 3. 发现带 `#[QueryMiddleware]`/`#[FieldMiddleware]` 注解的中间件类
     *
     * @var string[] 绝对路径
     */
    public array $scanPaths = [];

    /** 是否开启 debug 模式（true 时错误信息包含完整堆栈，生产环境应设为 false） */
    public bool $debug = false;

    /** 最大查询深度（防止过深嵌套查询导致性能问题，默认 15 层） */
    public int $maxQueryDepth = 15;

    /** 最大查询复杂度（防止高成本查询，默认 1000） */
    public int $maxQueryComplexity = 1000;

    /** 速率限制：最大请求次数（默认 100 次/窗口期） */
    public int $rateLimitMaxAttempts = 100;

    /** 速率限制：窗口期秒数（默认 60 秒） */
    public int $rateLimitDecaySeconds = 60;

    /**

     * 查询级全局验证规则，形如 `['query' => 'required|string|max:2048']`。
     * 为空则禁用全局校验（默认）。
     *
     * @var array<string, string>
     */
    public array $globalValidationRules = [];

    /**
     * 查询级全局验证错误消息，形如 `['query.max' => 'Query too long']`。
     *
     * @var array<string, string>
     */
    public array $globalValidationMessages = [];

    /**
     * 应用层查询级中间件（在引擎内置中间件之后追加）
     *
     * 引擎内置中间件顺序：Logging → RateLimit → Validation → Cache
     * 此数组中的中间件会追加在内置中间件之后。
     *
     * @var MiddlewareInterface[]
     */
    public array $middlewares = [];

    /**
     * 应用层字段级中间件（在引擎内置字段中间件之后追加）
     *
     * 引擎内置字段中间件顺序：Security → Validation → Cache
     * 此数组中的中间件会追加在内置中间件之后。
     *
     * @var FieldMiddlewareInterface[]
     */
    public array $fieldMiddlewares = [];


    /** DI 容器（null 时引擎自动用 SimpleContainer 兜底） */
    public ?ContainerInterface $container = null;

    /** 缓存服务（null 时引擎自动用 InMemoryCache 兜底） */
    public ?CacheInterface $cache = null;

    /** 验证器服务（null 时引擎自动用 SimpleValidator 兜底） */
    public ?ValidatorInterface $validator = null;

    /** 日志服务（null 时引擎自动用 NullLogger 兜底） */
    public ?LoggerInterface $logger = null;

    /** 事件分发器（null 时引擎自动用 SimpleEventDispatcher 兜底） */
    public ?EventDispatcherInterface $eventDispatcher = null;

    /** 速率限制器（null 时引擎自动用 SimpleRateLimiter 兜底） */
    public ?RateLimiterInterface $rateLimiter = null;

    /**
     * 工厂方法 —— 创建空配置实例
     *
     * 用于手动配置场景（无 DI 容器），需手动 set 各服务。
     * 推荐使用 `autoWire()` 代替。
     *
     * @return self 空配置实例
     */
    public static function create(): self
    {
        return new self();
    }

    /**
     * 从 DI 容器自动装配 6 个契约服务
     *
     * 从容器中按需拉取以下服务（容器中有则注入，无则保持 null，引擎会用默认实现兜底）：
     * - CacheInterface
     * - ContainerInterface
     * - EventDispatcherInterface
     * - LoggerInterface
     * - ValidatorInterface
     * - RateLimiterInterface
     *
     * 只需调一次，后续用 setter 覆盖标量配置即可。
     *
     * @param ContainerInterface $container DI 容器（通常是 Hyperf 容器）
     * @return self 已自动装配的配置实例
     *
 * 示例：
 * ```php
 * $config = EngineConfig::autoWire($container)
 *     ->setScanPaths([BASE_PATH . '/app/GraphQL'])
 *     ->setDebug(true);
 * ```
 */
    public static function autoWire(ContainerInterface $container): self
    {
        $config = new self();
        $config->container = $container;

        // 按需从容器拉取服务，有则注入，无则保持 null（引擎会用默认实现兜底）
        if ($container->has(CacheInterface::class)) {
            $config->cache = $container->get(CacheInterface::class);
        }
        if ($container->has(EventDispatcherInterface::class)) {
            $config->eventDispatcher = $container->get(EventDispatcherInterface::class);
        }
        if ($container->has(LoggerInterface::class)) {
            $config->logger = $container->get(LoggerInterface::class);
        }
        if ($container->has(ValidatorInterface::class)) {
            $config->validator = $container->get(ValidatorInterface::class);
        }
        if ($container->has(RateLimiterInterface::class)) {
            $config->rateLimiter = $container->get(RateLimiterInterface::class);
        }

        return $config;
    }

    /**

     * 追加一个文件扫描路径
     *
     * @param string $path 绝对路径
     * @return self 链式调用
     */
    public function addScanPath(string $path): self
    {
        $this->scanPaths[] = $path;
        return $this;
    }

    /**
     * 批量设置文件扫描路径
     *
     * @param string[] $paths 绝对路径数组
     * @return self 链式调用
     */
    public function setScanPaths(array $paths): self
    {
        $this->scanPaths = $paths;
        return $this;
    }

    /**
     * 设置 debug 模式
     *
     * @param bool $debug true 时错误信息包含完整堆栈（生产环境应设为 false）
     * @return self 链式调用
     */
    public function setDebug(bool $debug): self
    {
        $this->debug = $debug;
        return $this;
    }

    /**
     * 设置最大查询深度
     *
     * @param int $depth 最大嵌套深度（默认 15）
     * @return self 链式调用
     */
    public function setMaxQueryDepth(int $depth): self
    {
        $this->maxQueryDepth = $depth;
        return $this;
    }

    /**
     * 设置最大查询复杂度
     *
     * @param int $complexity 最大复杂度值（默认 1000）
     * @return self 链式调用
     */
    public function setMaxQueryComplexity(int $complexity): self
    {
        $this->maxQueryComplexity = $complexity;
        return $this;
    }

    /**
     * 设置 DI 容器
     *
     * @param ContainerInterface $container DI 容器
     * @return self 链式调用
     */
    public function setContainer(ContainerInterface $container): self
    {
        $this->container = $container;
        return $this;
    }

    /**
     * 设置缓存服务
     *
     * @param CacheInterface $cache 缓存实现
     * @return self 链式调用
     */
    public function setCache(CacheInterface $cache): self
    {
        $this->cache = $cache;
        return $this;
    }

    /**
     * 设置验证器服务
     *
     * @param ValidatorInterface $validator 验证器实现
     * @return self 链式调用
     */
    public function setValidator(ValidatorInterface $validator): self
    {
        $this->validator = $validator;
        return $this;
    }

    /**
     * 设置日志服务
     *
     * @param LoggerInterface $logger 日志实现
     * @return self 链式调用
     */
    public function setLogger(LoggerInterface $logger): self
    {
        $this->logger = $logger;
        return $this;
    }

    /**
     * 设置事件分发器
     *
     * @param EventDispatcherInterface $eventDispatcher 事件分发器
     * @return self 链式调用
     */
    public function setEventDispatcher(EventDispatcherInterface $eventDispatcher): self
    {
        $this->eventDispatcher = $eventDispatcher;
        return $this;
    }

    /**
     * 设置速率限制器
     *
     * @param RateLimiterInterface $rateLimiter 速率限制器
     * @return self 链式调用
     */
    public function setRateLimiter(RateLimiterInterface $rateLimiter): self
    {
        $this->rateLimiter = $rateLimiter;
        return $this;
    }

    /**
     * 设置速率限制参数
     *
     * @param int $maxAttempts 窗口期内最大请求次数
     * @param int $decaySeconds 窗口期秒数
     * @return self 链式调用
     */
    public function setRateLimit(int $maxAttempts, int $decaySeconds): self
    {
        $this->rateLimitMaxAttempts = $maxAttempts;
        $this->rateLimitDecaySeconds = $decaySeconds;
        return $this;
    }

    /**

     * 设置查询级全局验证规则
     *
     * @param array<string, string> $rules 规则，如 `['query' => 'required|string|max:2048']`
     * @param array<string, string> $messages 错误消息，如 `['query.max' => 'Query too long']`
     * @return self 链式调用
     */
    public function setGlobalValidation(array $rules, array $messages = []): self
    {
        $this->globalValidationRules = $rules;
        $this->globalValidationMessages = $messages;
        return $this;
    }

    /**
     * 追加一个应用层查询级中间件
     *
     * 该中间件会追加在引擎内置中间件（Logging → RateLimit → Validation → Cache）之后。
     *
     * @param MiddlewareInterface $middleware 查询级中间件实例
     * @return self 链式调用
     */
    public function addMiddleware(MiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    /**
     * 批量设置应用层查询级中间件
     *
     * @param MiddlewareInterface[] $middlewares 查询级中间件数组
     * @return self 链式调用
     */
    public function setMiddlewares(array $middlewares): self
    {
        $this->middlewares = $middlewares;
        return $this;
    }

    /**
     * 追加一个应用层字段级中间件
     *
     * 该中间件会追加在引擎内置字段中间件（Security → Validation → Cache）之后。
     *
     * @param FieldMiddlewareInterface $middleware 字段级中间件实例
     * @return self 链式调用
     */
    public function addFieldMiddleware(FieldMiddlewareInterface $middleware): self
    {
        $this->fieldMiddlewares[] = $middleware;
        return $this;
    }

    /**
     * 批量设置应用层字段级中间件
     *
     * @param FieldMiddlewareInterface[] $middlewares 字段级中间件数组
     * @return self 链式调用
     */
    public function setFieldMiddlewares(array $middlewares): self
    {
        $this->fieldMiddlewares = $middlewares;
        return $this;
    }
}
