<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

use GraphQL\Type\Schema;
use GraphQL\Error\DebugFlag;
use GraphQL\Server\ServerConfig;
use GraphQL\Server\StandardServer;
use GraphQL\Server\OperationParams;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\QueryDepth;
use GraphQL\Validator\Rules\QueryComplexity;
use GraphQL\Validator\Rules\DisableIntrospection;
use Psr\Http\Message\RequestInterface as PsrRequestInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Psr\Http\Message\StreamInterface;
use Maiscraft\GraphQL\Middleware\MiddlewarePipeline;
use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Contract\EventDispatcherInterface;
use Maiscraft\GraphQL\Event\BeforeExecuteEvent;

/**
 * 查询执行器 —— GraphQL 查询的完整执行流程
 *
 * 职责：
 * 1. 构建 ServerConfig（含中间件管道 + EventDispatchingPromiseAdapter）
 * 2. 提供 executePsr()（PSR-7 HTTP 请求）入口
 *
 * 事件生命周期（通过 PromiseAdapter 自动派发）：
 * ```
 * 请求 → BeforeExecuteEvent → [中间件管道] → GraphQL 执行 → AfterExecuteEvent → 响应
 *                                         ↓ 异常
 *                                  ErrorEvent → 异常传播
 * ```
 * - BeforeExecuteEvent：setContext callable 中派发（执行前）
 * - AfterExecuteEvent / ErrorEvent：EventDispatchingPromiseAdapter::wait() 中派发（执行后）
 *
 * @see \Maiscraft\GraphQL\Engine\GraphQLEngine 创建此执行器的引擎
 * @see EventDispatchingPromiseAdapter 事件派发 PromiseAdapter
 * @see ExecutionContext 查询级执行上下文
 * @see ExecutionResult 执行结果
 */
class Executor
{
    private Schema $schema;
    private MiddlewarePipeline $middlewarePipeline;
    private EventDispatcherInterface $eventDispatcher;
    private bool $debug;
    private int $maxQueryDepth;
    private int $maxQueryComplexity;
    private $fieldResolver;

    public function __construct(
        Schema $schema,
        MiddlewarePipeline $middlewarePipeline,
        EventDispatcherInterface $eventDispatcher,
        bool $debug = false,
        int $maxQueryDepth = 15,
        int $maxQueryComplexity = 1000,
        ?callable $fieldResolver = null
    ) {
        $this->schema = $schema;
        $this->middlewarePipeline = $middlewarePipeline;
        $this->eventDispatcher = $eventDispatcher;
        $this->debug = $debug;
        $this->maxQueryDepth = $maxQueryDepth;
        $this->maxQueryComplexity = $maxQueryComplexity;
        $this->fieldResolver = $fieldResolver;
    }

    /**
     * 构建 ServerConfig —— execute() 和 executePsr() 共用
     *
     * ServerConfig 包含：
     * - setContext(callable)：创建 ExecutionContext → 派发 BeforeExecuteEvent → 执行中间件管道
     * - setPromiseAdapter(EventDispatchingPromiseAdapter)：wait() 时派发 AfterExecuteEvent / ErrorEvent
     * - setValidationRules(callable)：QueryDepth + QueryComplexity
     * - setFieldResolver：自定义字段解析器
     * - setQueryBatching(true)：开启 batching
     *
     * @param mixed $context 用户上下文（auth_user_id 等），透传给 resolver
     * @param array &$contexts 收集每个操作创建的 ExecutionContext（供 PromiseAdapter 使用）
     * @return ServerConfig
     */
    public function createServerConfig(mixed $context, array &$contexts = []): ServerConfig
    {
        $middlewares = $this->middlewarePipeline->all();
        $schema = $this->schema;
        $fieldResolver = $this->fieldResolver;
        $maxQueryDepth = $this->maxQueryDepth;
        $maxQueryComplexity = $this->maxQueryComplexity;
        $clientId = $this->extractClientId($context);
        $eventDispatcher = $this->eventDispatcher;
        $debug = $this->debug;

        $promiseAdapter = new EventDispatchingPromiseAdapter($eventDispatcher, $contexts);

        $debugFlag = $this->debug
            ? DebugFlag::INCLUDE_DEBUG_MESSAGE | DebugFlag::INCLUDE_TRACE
            : DebugFlag::NONE;

        return ServerConfig::create()
            ->setSchema($schema)
            ->setContext(
                function (OperationParams $op, DocumentNode $doc, string $opType) use ($middlewares, $schema, $context, $clientId, $eventDispatcher, &$contexts) {
                    $ctx = new ExecutionContext(
                        query: $op->query ?? '',
                        variables: $op->variables ?? [],
                        operationName: $op->operation ?? null,
                        schema: $schema,
                        context: $context,
                        clientId: $clientId,
                    );
                    $contexts[] = $ctx;

                    $eventDispatcher->dispatch(new BeforeExecuteEvent($ctx));

                    $executeFn = fn(ExecutionContext $c) => $c->getContext();

                    if (empty($middlewares)) {
                        return $executeFn($ctx);
                    }

                    $chain = array_reduce(
                        array_reverse($middlewares),
                        fn(callable $next, MiddlewareInterface $m) => fn(ExecutionContext $c) => $m->handle($c, $next),
                        $executeFn
                    );

                    return $chain($ctx);
                }
            )
            ->setPromiseAdapter($promiseAdapter)
            ->setFieldResolver($fieldResolver)
            ->setQueryBatching(true)
            ->setDebugFlag($debugFlag)
            ->setValidationRules(
                function (OperationParams $op, DocumentNode $doc, string $opType) use ($maxQueryDepth, $maxQueryComplexity, $debug) {
                    $rules = DocumentValidator::allRules();
                    $rules[QueryDepth::class] = new QueryDepth($maxQueryDepth);
                    $rules[QueryComplexity::class] = new QueryComplexity($maxQueryComplexity);
                    
                    $rules[DisableIntrospection::class] = new DisableIntrospection($debug ? 0:1);
                    
                    return $rules;
                }
            );
    }

    /**

     * 执行 PSR-7 HTTP 请求 —— 用 processPsrRequest() 返回 PSR-7 Response
     *
     * webonyx StandardServer::processPsrRequest() 完成：
     * 1. Helper::parsePsrRequest() 解析 PSR-7 请求（自动检测 batching）
     * 2. executeRequest() 执行（单操作或批量，共享 promise queue）
     * 3. Helper::toPsrResponse() 将结果写入 Stream，返回 PSR-7 Response
     *
     * 事件派发由 EventDispatchingPromiseAdapter 在 wait() 中自动处理。
     *
     * @param PsrRequestInterface $request PSR-7 HTTP 请求
     * @param mixed $context 用户上下文（auth_user_id 等）
     * @param PsrResponseInterface $response PSR-7 Response 模板（用于 withHeader/withBody）
     * @param StreamInterface $stream 可写流（webonyx 将 JSON 写入此流）
     * @return PsrResponseInterface 包含 GraphQL 响应 JSON 的 PSR-7 Response
     */
    public function executePsr(
        PsrRequestInterface $request,
        mixed $context = null,
        ?PsrResponseInterface $response = null,
        ?StreamInterface $stream = null
    ): PsrResponseInterface {
        $contexts = [];
        $config = $this->createServerConfig($context, $contexts);
        $server = new StandardServer($config);

        return $server->processPsrRequest($request, $response, $stream);
    }

    /**
     * 从执行上下文中提取客户端 ID，用于限流隔离
     */
    private function extractClientId(mixed $context): ?string
    {
        if ($context === null) {
            return null;
        }

        if (is_object($context)) {
            if (method_exists($context, 'getId')) {
                $id = $context->getId();
                return $id !== null ? (string) $id : null;
            }
            if (property_exists($context, 'id')) {
                return $context->id !== null ? (string) $context->id : null;
            }
        }

        if (is_array($context)) {
            foreach (['id', 'auth_user_id', 'user_id'] as $key) {
                if (isset($context[$key]) && $context[$key] !== '' && $context[$key] !== null) {
                    return (string) $context[$key];
                }
            }
        }

        return null;
    }
}
