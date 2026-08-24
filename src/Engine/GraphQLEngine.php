<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Engine;

use GraphQL\Type\Schema;

use Psr\Http\Message\RequestInterface as PsrRequestInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Psr\Http\Message\StreamInterface;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Default\InMemoryCache;
use Maiscraft\GraphQL\Default\SimpleContainer;
use Maiscraft\GraphQL\Default\SimpleEventDispatcher;
use Maiscraft\GraphQL\Default\SimpleRateLimiter;
use Maiscraft\GraphQL\Default\SimpleValidator;
use Maiscraft\GraphQL\Default\NullLogger;
use Maiscraft\GraphQL\DefaultFieldResolver;
use Maiscraft\GraphQL\Driver\Driver;
use Maiscraft\GraphQL\Driver\ClassScanner;


use Maiscraft\GraphQL\Executor\Executor;
use Maiscraft\GraphQL\Contract\EventDispatcherInterface;
use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Middleware\MiddlewarePipeline;
use Maiscraft\GraphQL\Middleware\MiddlewareInterface;


use Maiscraft\GraphQL\Executor\FieldMiddlewarePipeline;
use Maiscraft\GraphQL\Middleware\Builtins\LoggingMiddleware;
use Maiscraft\GraphQL\Middleware\Builtins\RateLimitMiddleware;
use Maiscraft\GraphQL\Middleware\Builtins\ValidationMiddleware;/**
 * GraphQL 引擎核心 —— 整个 GraphQL 包的入口和编排中心
 *
 * 职责：
 * 1. 持有并初始化所有子系统（容器、驱动、Schema、执行器、中间件管道）
 * 2. 自动发现通过 `#[QueryMiddleware]` / `#[FieldMiddleware]` 注解声明的中间件
 * 3. 构建两级中间件管道：
 *    - 查询级管道（Logging → RateLimit → Validation → Cache → 应用层 → 注解发现层）
 *    - 字段级管道（Security → Validation → Cache → 应用层字段中间件）
 * 4. 对外暴露 `handleRequest()` 方法处理 GraphQL HTTP 请求
 *
 * 生命周期：
 * - 构造函数完成全部初始化（一次性，不可重复）
 * - 构造完成后，Schema 和中间件管道即固定，`handleRequest()` 可反复调用
 *
 * 两级中间件架构：
 * ```
 * 请求 → [查询级中间件管道] → Executor → [字段级中间件管道] → Resolver → 响应
 * ```
 * - 查询级中间件：对整个 GraphQL 请求做拦截（日志、限流、缓存、验证）
 * - 字段级中间件：对每个字段的 resolver 做拦截（认证、权限、字段验证、字段缓存）
 *
 * 使用示例：
 * ```php
 * // 1. 最简方式：通过 graphql-hyperf ConfigProvider 自动配置
 * //    （见 graphql-hyperf/src/ConfigProvider.php）
 *
 * // 2. 手动构建
 * $config = EngineConfig::autoWire($container)

 *     ->setScanPaths(['/app/src/GraphQL'])
 *     ->setDebug(true);
 *
 * $engine = new GraphQLEngine($config);
 *
 * // 3. 处理 HTTP 请求
 * $response = $engine->handleRequest(
 *     request: $psrRequest,
 *     context: $currentUser,
 *     response: $psrResponse,
 *     stream: $stream
 * );
 * // $response = PSR-7 Response with GraphQL JSON body
 * ```
 *
 * @see EngineConfig 引擎配置
 * @see \Maiscraft\GraphQL\Driver\Driver Schema 构建驱动
 * @see \Maiscraft\GraphQL\Executor\Executor 查询执行器
 * @see \Maiscraft\GraphQL\Middleware\MiddlewarePipeline 查询级中间件管道
 * @see \Maiscraft\GraphQL\Executor\FieldMiddlewarePipeline 字段级中间件管道
 */
class GraphQLEngine
{
    /** 引擎配置（不可变，构造后固定） */
    private EngineConfig $config;

    /** Schema 构建驱动，负责扫描注解、注册类型、生成 webonyx/graphql-php Schema */
    private Driver $driver;

    /** 构建完成的 GraphQL Schema，包含所有 Query/Mutation/Type 定义 */
    private Schema $schema;

    /** DI 容器，用于解析中间件、Guard 等服务实例 */
    private ContainerInterface $container;

    /** 查询级中间件管道（Logging → RateLimit → Validation → Cache → 应用层 → 注解发现层） */
    private MiddlewarePipeline $middlewarePipeline;

    /** 日志接口 */
    private LoggerInterface $logger;

    /** 事件分发器，在查询执行前后触发事件 */
    private EventDispatcherInterface $eventDispatcher;

    /** 查询执行器，调用 webonyx/graphql-php 的 StandardServer 执行查询 */
    private Executor $executor;

    /**
     * 通过 `#[QueryMiddleware]` 注解自动发现的查询级中间件实例
     *
     * @var MiddlewareInterface[]
     */
    private array $discoveredQueryMiddlewares = [];
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         
    /**

     * 构造函数 —— 完成全部初始化，构造后引擎即可用
     *
     * 初始化顺序（有依赖关系，不可调换）：
     * 1. 保存配置，初始化容器（若配置未提供则用 SimpleContainer 兜底）
     * 2. 初始化日志、事件分发器、错误处理器
     * 3. `discoverMiddlewares()` — 扫描注解发现中间件（必须在管道构建前完成）
     * 4. `initMiddlewarePipeline()` — 构建查询级中间件管道（含已发现的中间件）
     * 5. 创建 Driver（需字段级中间件管道，由 `buildFieldPipeline()` 构建）
     * 6. `initSchema()` — 通过 Driver 扫描注解构建 Schema
     * 7. `initExecutor()` — 创建执行器（需 Schema + 中间件管道）
     *
     * @param EngineConfig $config 引擎配置，通常通过 `EngineConfig::autoWire()` 创建
     */
    public function __construct(EngineConfig $config)
    {
        // --- 1. 保存配置，初始化容器 ---
        $this->config = $config;
        $this->container = $config->container ?? new SimpleContainer();

        // --- 2. 初始化日志、事件分发器 ---
        $this->logger = $config->logger ?? new NullLogger();
        $this->eventDispatcher = $config->eventDispatcher ?? new SimpleEventDispatcher();

        // --- 3. 扫描注解发现中间件（必须在管道构建前，因为管道需要包含已发现的中间件） ---
        $this->discoverMiddlewares();

        // --- 4. 构建查询级中间件管道 ---
        $this->middlewarePipeline = $this->initMiddlewarePipeline();

        // --- 5. 创建 Driver（传入字段级中间件管道，用于每个字段的 resolver 包装） ---
        $this->driver = new Driver(
            $this->container,
            $this->buildFieldPipeline($config->cache ?? new InMemoryCache())
        );

        // --- 6. 通过 Driver 扫描注解构建 Schema ---
        $this->schema = $this->initSchema();

        // --- 7. 创建执行器 ---
        $this->executor = $this->initExecutor();

    }

    /**
     * 扫描 `#[QueryMiddleware]` / `#[FieldMiddleware]` 注解，从容器解析实例
     *
     * 工作流程：
     * 1. 检查 `scanPaths` 是否配置，未配置则跳过（允许纯手动注册模式）
     * 2. 创建 ClassScanner 实例
     * 3. `scanQueryMiddlewares()` — 遍历 scanPaths 下所有 PHP 文件，收集带 `#[QueryMiddleware]` 注解的类
     * 4. 对每个发现的类名，检查容器中是否已注册，若已注册则从容器获取实例
     * 5. 同理处理 `#[FieldMiddleware]` 注解
     *
     * 注意：只有容器中已注册的类才会被实例化，未注册的注解类会被跳过。
     * 这确保了中间件可以有自己的依赖注入。
     *
     * 示例：
     * ```php
     * // 中间件类声明
     * #[QueryMiddleware(priority: 10)]
     * class FieldCountMiddleware implements MiddlewareInterface { ... }
     *
     * // 容器注册（通常在 ConfigProvider 中自动完成）
     * $container->set(FieldCountMiddleware::class, fn() => new FieldCountMiddleware());
     *
     * // 引擎构造时会自动发现并实例化
     * ```
     */
    private function discoverMiddlewares(): void
    {
        if (empty($this->config->scanPaths)) {
            return;
        }
        $scanner = new ClassScanner($this->container);

        foreach ($scanner->scanQueryMiddlewares($this->config->scanPaths) as $className => $_) {
            if ($this->container->has($className)) {
                $this->discoveredQueryMiddlewares[] = $this->container->get($className);
            }
        }
    }

    /**
     * 构建查询级中间件管道
     *
     * 管道顺序（从外到内，先执行的在前）：
     * ```
     * LoggingMiddleware → RateLimitMiddleware → ValidationMiddleware
     *   → [应用层中间件 (config->middlewares)]
     *   → [注解发现的中间件 (discoveredQueryMiddlewares)]
     * ```
     *
     * 各中间件职责：
     * - LoggingMiddleware：记录查询日志（开始时间、查询内容、执行耗时）
     * - RateLimitMiddleware：请求频率限制（默认 100 次/60 秒）
     * - ValidationMiddleware：查询级全局输入验证（如 query 长度限制）
     *
     * @return MiddlewarePipeline 配置完成的查询级中间件管道
     */
    private function initMiddlewarePipeline(): MiddlewarePipeline
    {
        // 初始化各中间件所需的依赖（若配置未提供则用默认实现兜底）
        $cache = $this->config->cache ?? new InMemoryCache();
        $validator = $this->config->validator ?? new SimpleValidator();
        $rateLimiter = $this->config->rateLimiter ?? new SimpleRateLimiter();

        $pipeline = new MiddlewarePipeline();

        // 引擎内置中间件（固定顺序，不可调换）
        $pipeline->add(new LoggingMiddleware($this->logger));
        $pipeline->add(new RateLimitMiddleware($rateLimiter, $this->config->rateLimitMaxAttempts, $this->config->rateLimitDecaySeconds));
        $pipeline->add(new ValidationMiddleware($validator, $this->config->globalValidationRules, $this->config->globalValidationMessages));


        // 应用层手动注册的查询级中间件（通过 EngineConfig::addMiddleware()）
        foreach ($this->config->middlewares as $middleware) {
            $pipeline->add($middleware);
        }

        // 通过 #[QueryMiddleware] 注解自动发现的中间件
        foreach ($this->discoveredQueryMiddlewares as $middleware) {
            $pipeline->add($middleware);
        }

        return $pipeline;
    }

    /**
     * 构建 Schema —— 委托给 Driver 扫描注解、收集类型和解析器
     *
     * Driver 通过 ClassScanner 遍历 scanPaths 目录下的所有 .php 文件，
     * 通过反射自动发现 #[Type]/#[Query]/#[Mutation] 注解的类，
     * 生成 webonyx/graphql-php 的 Schema 实例。
     *
     * @return Schema 构建完成的 GraphQL Schema
     */
    private function initSchema(): Schema
    {
        return $this->driver->buildSchema($this->config->scanPaths);
    }

    /**
     * 构建 Executor —— 创建查询执行器
     *
     * Executor 封装了 webonyx/graphql-php 的 StandardServer，
     * 并集成中间件管道、事件派发、查询深度/复杂度限制。
     *
     * @return Executor 配置完成的执行器
     */
    private function initExecutor(): Executor
    {
        return new Executor(
            schema: $this->schema,
            middlewarePipeline: $this->middlewarePipeline,
            eventDispatcher: $this->eventDispatcher,
            debug: $this->config->debug,
            maxQueryDepth: $this->config->maxQueryDepth,
            maxQueryComplexity: $this->config->maxQueryComplexity,
            fieldResolver: new DefaultFieldResolver()
        );
    }

    /**

     * 处理 GraphQL HTTP 请求 —— 委托给 Executor::executePsr()
     *
     * Executor 内部用 StandardServer::processPsrRequest() 完成：
     * 1. Helper::parsePsrRequest() 解析 PSR-7 请求（自动检测 batching）
     * 2. executeRequest() 执行（单操作或批量，共享 promise queue）
     * 3. Helper::toPsrResponse() 将结果 JSON 写入 Stream，返回 PSR-7 Response
     *
     * 事件派发由 EventDispatchingPromiseAdapter 自动处理：
     * - BeforeExecuteEvent 在 setContext callable 中派发
     * - AfterExecuteEvent / ErrorEvent 在 PromiseAdapter::wait() 中派发
     *
     * @param PsrRequestInterface $request PSR-7 HTTP 请求
     * @param mixed $context 执行上下文（auth_user_id、token 等）
     * @param PsrResponseInterface|null $response PSR-7 Response 模板
     * @param StreamInterface|null $stream 可写流（webonyx 将 JSON 写入此流）
     * @return PsrResponseInterface 包含 GraphQL 响应 JSON 的 PSR-7 Response
     */
    public function handleRequest(
        PsrRequestInterface $request,
        mixed $context = null,
        ?PsrResponseInterface $response = null,
        ?StreamInterface $stream = null
    ): PsrResponseInterface {
        return $this->executor->executePsr($request, $context, $response, $stream);
    }


    /**
     * 获取构建完成的 Schema 实例
     *
     * 用于调试、 introspection、或在运行时检查 Schema 定义。
     *
     * @return Schema webonyx/graphql-php Schema 实例
     */
    public function getSchema(): Schema
    {
        return $this->schema;
    }

    /**
     * 获取 Driver 实例
     *
     * 用于在运行时动态注册类型或解析器（高级用法，一般不需要）。
     *
     * @return Driver Schema 构建驱动
     */
    public function getDriver(): Driver
    {
        return $this->driver;
    }

    /**
     * 获取 DI 容器
     *
     * 用于在引擎外部从容器解析服务（高级用法）。
     *
     * @return ContainerInterface DI 容器
     */
    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }

    /**
     * 构建字段级中间件管道 —— 对每个字段的 resolver 做拦截
     *
     * 管道顺序（从外到内）：
     * ```
     * FieldSecurityMiddleware → FieldCacheMiddleware
     *   → [应用层字段中间件 (config->fieldMiddlewares)]
     *   → [注解发现的字段中间件 (discoveredFieldMiddlewares)]
     * ```
     *
     * 各中间件职责：
     * - FieldSecurityMiddleware：检查 `#[Guard]` 注解，执行认证和 RBAC 权限校验
     *   - 无 `#[Guard]` 注解 → 公开字段，直接放行
     *   - `#[Guard]` 无参数 → 只检查登录
     *   - `#[Guard(['permission:view'])]` → 检查登录 + RBAC 权限
     * - FieldCacheMiddleware：检查 `#[Cache]` 注解，缓存字段 resolver 返回值
     *
     * 注意：各中间件从 `FieldExecutionContext` 读取自己的注解，无对应注解则跳过（no-op）。
     * 这实现了"注解驱动"的中间件行为，而非硬编码。
     *
     * @param mixed $cache 缓存实现（CacheInterface 或 InMemoryCache）
     * @return FieldMiddlewarePipeline 配置完成的字段级中间件管道
     */
    private function buildFieldPipeline($cache): FieldMiddlewarePipeline
    {
        $pipeline = new FieldMiddlewarePipeline($this->logger);

        // --- Security 中间件：认证 + RBAC ---
        // 从容器获取 AuthManagerInterface + AuthContextInterface 实现，未注册则传 null（跳过认证）
         
        $fieldSecurity = $this->getContainer()->has(\Maiscraft\GraphQL\Middleware\FieldSecurityMiddlewareInterface::class) 
             ? $this->getContainer()->get(\Maiscraft\GraphQL\Middleware\FieldSecurityMiddlewareInterface::class)
             : new \Maiscraft\GraphQL\Middleware\FieldSecurityMiddleware($this->container);
        $pipeline->add($fieldSecurity);


        // --- Cache 中间件：字段结果缓存 ---
        $pipeline->add(new \Maiscraft\GraphQL\Middleware\Builtins\FieldCacheMiddleware($cache));

        // --- 应用层手动注册的字段中间件 ---
        foreach ($this->config->fieldMiddlewares as $middleware) {
            $pipeline->add($middleware);
        }

        return $pipeline;
    }
}
