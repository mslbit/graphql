<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware;

use Maiscraft\GraphQL\Executor\ExecutionContext;

/**
 * 查询级中间件管道
 *
 * 职责：
 *   - 按「洋葱模型」串联多个 {@see MiddlewareInterface} 实例，构建可执行的中间件链。
 *   - 管道末端为最终 resolver 包装，即所有中间件都通过 `$next($context)` 传递控制权后，
 *     最终调用 `ExecutionContext::getResolver()->resolve($context)` 执行实际查询解析。
 *   - 支持链式 API（`add()` 返回 `self`），便于在配置阶段流畅地组装管道。
 *
 * 架构中的位置：
 *   - 位于 `Middleware` 命名空间根，是查询级中间件的执行编排器。
 *   - 与 {@see MiddlewareRegistry} 互补：Registry 负责「注册/查找」，Pipeline 负责「按序执行」。
 *   - 通常由 GraphQL Server 在每次请求时从 Registry 取出全部中间件，注入到 Pipeline 后执行。
 *
 * 执行顺序说明：
 *   - `add()` 顺序即为中间件「外层到内层」的顺序。例如依次 add(A)、add(B)、add(C)，
 *     则执行链为：A 前 → B 前 → C 前 → resolver → C 后 → B 后 → A 后。
 *   - 内部通过 `array_reverse` + `array_reduce` 从内向外包装：先包装最内层 C（包裹 resolver），
 *     再包装 B（包裹 C），最后包装 A（包裹 B），从而得到 A→B→C→resolver 的调用顺序。
 *
 * 使用示例：
 *   ```php
 *   $pipeline = new MiddlewarePipeline();
 *   $pipeline->add(new LoggingMiddleware($logger))     // 最外层：记录整体耗时
 *            ->add(new RateLimitMiddleware($limiter))   // 限流：在日志之后、缓存之前
 *            ->add(new CacheMiddleware($cache, 300));   // 缓存：命中则短路后续中间件与 resolver
 *
 *   $result = $pipeline->execute($context);
 *   ```
 *
 * @see \Maiscraft\GraphQL\Middleware\MiddlewareInterface 中间件接口
 * @see \Maiscraft\GraphQL\Middleware\MiddlewareRegistry 中间件注册表
 * @see \Maiscraft\GraphQL\Executor\ExecutionContext       执行上下文
 */
class MiddlewarePipeline
{
    /**
     * 已注册的中间件列表，按 add() 调用顺序排列（索引数组）。
     *
     * @var MiddlewareInterface[]
     */
    private array $middlewares = [];

    /**
     * 向管道追加一个中间件（追加到链尾，即更内层位置）。
     *
     * 注意：追加顺序即「外层到内层」顺序。先 add 的中间件最先执行其前置逻辑、
     * 最后执行其后置逻辑。
     *
     * @param MiddlewareInterface $middleware 要追加的中间件实例
     * @return self 支持链式调用
     */
    public function add(MiddlewareInterface $middleware): self
    {
        // 追加到末尾：后 add 的中间件位于更内层，更接近 resolver
        $this->middlewares[] = $middleware;
        return $this;
    }

    /**
     * 执行中间件管道。
     *
     * 实现细节：
     *   1. 将中间件列表反转，使最内层（最后 add 的）中间件最先被 `array_reduce` 处理，
     *      从而最先包裹 resolver。
     *   2. 使用 `array_reduce` 从内向外逐层包装：每一层返回一个闭包，闭包内调用
     *      `$middleware->handle($context, $next)`，其中 `$next` 是更内层的闭包。
     *   3. 初始值（最内层闭包）直接调用 resolver 完成实际查询解析。
     *   4. 最终得到最外层闭包，传入 `$context` 启动整条链。
     *
     * @param ExecutionContext $context 当前查询的执行上下文
     * @return mixed 查询执行结果（GraphQL Data 数组或错误结构）
     *
     * @throws \Throwable 管道中任意中间件或最终 resolver 抛出的异常都会向上冒泡
     */
    public function execute(ExecutionContext $context): mixed
    {
        // 构建中间件链：从内向外逐层包装，得到最外层闭包
        $pipeline = array_reduce(
            // 反转使最内层中间件最先被 reduce 处理，从而最先包裹 resolver
            array_reverse($this->middlewares),
            // reducer：将当前中间件包裹在已有的 $next 之外
            function (callable $next, MiddlewareInterface $middleware) {
                // 返回新的闭包作为更外层的 $next
                return function (ExecutionContext $context) use ($middleware, $next) {
                    return $middleware->handle($context, $next);
                };
            },
            // 初始 $next：管道末端，调用最终 resolver 执行实际查询解析
            function (ExecutionContext $context) {
                // 最终执行解析器
                return $context->getResolver()->resolve($context);
            }
        );

        // 启动整条中间件链
        return $pipeline($context);
    }

    /**
     * 获取管道中所有中间件（按 add 顺序）。
     *
     * 用途：调试、日志、或在不重新构建管道的情况下检查当前链。
     *
     * @return MiddlewareInterface[] 中间件列表，外层到内层顺序
     */
    public function all(): array
    {
        return $this->middlewares;
    }
}