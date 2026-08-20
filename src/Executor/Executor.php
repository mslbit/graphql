<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

use GraphQL\GraphQL;
use GraphQL\Type\Schema;
use GraphQL\Error\DebugFlag;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\QueryDepth;
use GraphQL\Validator\Rules\QueryComplexity;
use Maiscraft\GraphQL\Middleware\MiddlewarePipeline;
use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Contract\EventDispatcherInterface;
use Maiscraft\GraphQL\Event\BeforeExecuteEvent;
use Maiscraft\GraphQL\Event\AfterExecuteEvent;
use Maiscraft\GraphQL\Event\ErrorEvent;
use Maiscraft\GraphQL\Error\ErrorHandler;

/**
 * 查询执行器 —— GraphQL 查询的完整执行流程
 *
 * 职责：
 * 1. 创建执行上下文（ExecutionContext）
 * 2. 派发 BeforeExecute 事件
 * 3. 执行查询级中间件管道（Logging → RateLimit → Validation → Cache → 应用层）
 * 4. 调用 webonyx/graphql-php 执行查询（含安全验证规则：QueryDepth + QueryComplexity）
 * 5. 派发 AfterExecute 事件
 * 6. 异常时派发 Error 事件并交由 ErrorHandler 处理
 *
 * 执行流程：
 * ```
 * 请求 → BeforeExecuteEvent → [中间件管道] → GraphQL::executeQuery() → AfterExecuteEvent → 响应
 *                                          ↓ 异常
 *                                   ErrorEvent → ErrorHandler → 错误响应
 * ```
 *
 * @see \Maiscraft\GraphQL\Engine\GraphQLEngine 创建此执行器的引擎
 * @see ExecutionContext 查询级执行上下文
 * @see ExecutionResult 执行结果
 */
class Executor implements ExecutorInterface
{
    /** GraphQL Schema */
    private Schema $schema;

    /** 查询级中间件管道 */
    private MiddlewarePipeline $middlewarePipeline;

    /** 日志接口 */
    private LoggerInterface $logger;

    /** 事件分发器 */
    private EventDispatcherInterface $eventDispatcher;

    /** 错误处理器 */
    private ErrorHandler $errorHandler;

    /** 是否开启 debug 模式 */
    private bool $debug;

    /** 最大查询深度 */
    private int $maxQueryDepth;

    /** 最大查询复杂度 */
    private int $maxQueryComplexity;

    /** 字段解析器（webonyx FieldResolver） */
    private $fieldResolver;

    /**
     * @param Schema $schema GraphQL Schema
     * @param MiddlewarePipeline $middlewarePipeline 查询级中间件管道
     * @param LoggerInterface $logger 日志接口
     * @param EventDispatcherInterface $eventDispatcher 事件分发器
     * @param ErrorHandler $errorHandler 错误处理器
     * @param bool $debug 是否开启 debug 模式
     * @param int $maxQueryDepth 最大查询深度（默认 15）
     * @param int $maxQueryComplexity 最大查询复杂度（默认 1000）
     * @param callable|null $fieldResolver 自定义字段解析器（null 用默认）
     */
    public function __construct(
        Schema $schema,
        MiddlewarePipeline $middlewarePipeline,
        LoggerInterface $logger,
        EventDispatcherInterface $eventDispatcher,
        ErrorHandler $errorHandler,
        bool $debug = false,
        int $maxQueryDepth = 15,
        int $maxQueryComplexity = 1000,
        ?callable $fieldResolver = null
    ) {
        $this->schema = $schema;
        $this->middlewarePipeline = $middlewarePipeline;
        $this->logger = $logger;
        $this->eventDispatcher = $eventDispatcher;
        $this->errorHandler = $errorHandler;
        $this->debug = $debug;
        $this->maxQueryDepth = $maxQueryDepth;
        $this->maxQueryComplexity = $maxQueryComplexity;
        $this->fieldResolver = $fieldResolver;
    }

    /**
     * 执行 GraphQL 查询
     *
     * 工作流程：
     * 1. 创建 ExecutionContext
     * 2. 派发 BeforeExecuteEvent
     * 3. 记录查询日志
     * 4. 构建安全验证规则（QueryDepth + QueryComplexity）
     * 5. 构建核心执行函数 `$executeFn`（调用 `GraphQL::executeQuery`）
     * 6. 通过 `array_reduce` 反向折叠构建中间件链
     * 7. 执行中间件管道 → 核心执行函数
     * 8. 派发 AfterExecuteEvent
     * 9. 异常时：记录日志 → 派发 ErrorEvent → ErrorHandler 处理 → 返回错误结果
     *
     * @param string $query GraphQL 查询字符串
     * @param array|null $rootValue 根解析值（通常 null）
     * @param mixed $context webonyx 执行上下文（contextValue），透传给每个 resolver
     * @param array $variables 查询变量
     * @param string|null $operationName 操作名称（多操作文档时指定）
     * @return ExecutionResult 执行结果
     */
    public function execute(
        string $query,
        ?array $rootValue = null,
        mixed $context = null,
        array $variables = [],
        ?string $operationName = null
    ): ExecutionResult {
        $contextObj = new ExecutionContext(
            query: $query,
            variables: $variables,
            operationName: $operationName,
            schema: $this->schema,
            context: $context,
            clientId: $this->extractClientId($context)
        );

        $this->eventDispatcher->dispatch(new BeforeExecuteEvent($contextObj));

        $this->logger->info('Executing GraphQL query', [
            'query' => $query,
            'variables' => $variables,
        ]);

        try {
            $middlewares = $this->middlewarePipeline->all();
            $debugFlag = $this->debug ? DebugFlag::INCLUDE_DEBUG_MESSAGE | DebugFlag::INCLUDE_TRACE : DebugFlag::NONE;

            // 注入安全验证规则：查询深度限制 + 复杂度限制
            $validationRules = DocumentValidator::allRules();
            $validationRules[QueryDepth::class] = new QueryDepth($this->maxQueryDepth);
            $validationRules[QueryComplexity::class] = new QueryComplexity($this->maxQueryComplexity);

            // 核心执行函数
            $executeFn = function (ExecutionContext $ctx) use ($debugFlag, $validationRules, $rootValue) {
                $result = GraphQL::executeQuery(
                    $this->schema,
                    $ctx->getQuery(),
                    $rootValue,
                    $ctx->getContext(),
                    $ctx->getVariables(),
                    $ctx->getOperationName(),
                    $this->fieldResolver,
                    $validationRules
                );
                return new ExecutionResult($result->data, $result->errors);
            };

            // 查询级中间件管道（array_reduce 反向折叠构建链式调用）
            if (!empty($middlewares)) {
                $pipeline = array_reduce(
                    array_reverse($middlewares),
                    function (callable $next, MiddlewareInterface $middleware) {
                        return function (ExecutionContext $ctx) use ($next, $middleware) {
                            return $middleware->handle($ctx, $next);
                        };
                    },
                    $executeFn
                );
                $result = $pipeline($contextObj);
            } else {
                $result = $executeFn($contextObj);
            }

            $this->eventDispatcher->dispatch(new AfterExecuteEvent($contextObj, $result->getData()));

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('GraphQL execution error', [
                'error' => $e->getMessage(),
            ]);

            $this->eventDispatcher->dispatch(new ErrorEvent($contextObj, $e));

            $error = $this->errorHandler->handle($e);

            return new ExecutionResult(null, [$error]);
        }
    }

    /**
     * 从执行上下文中提取客户端 ID，用于限流隔离
     *
     * 提取策略（按优先级）：
     * 1. context 是对象且有 getId() 方法 → 用其返回值
     * 2. context 是对象且有 public $id 属性 → 用属性值
     * 3. context 是数组且有 'id'/'auth_user_id'/'user_id' 键 → 用键值
     * 4. 其他 → null（匿名，共享限流桶）
     *
     * @param mixed $context 执行上下文（通常是认证用户对象）
     * @return string|null 客户端 ID 或 null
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
            // 兼容多种键名：核心约定 'id'，HTTP 适配层注入 'auth_user_id' / 'user_id'
            foreach (['id', 'auth_user_id', 'user_id'] as $key) {
                if (isset($context[$key]) && $context[$key] !== '' && $context[$key] !== null) {
                    return (string) $context[$key];
                }
            }
        }

        return null;
    }
}
