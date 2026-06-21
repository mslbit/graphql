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
 * 查询执行器
 *
 * 负责 GraphQL 查询的完整执行流程：
 * 1. 创建执行上下文
 * 2. 派发 BeforeExecute 事件
 * 3. 执行查询级中间件管道
 * 4. 调用 webonyx/graphql-php 执行查询（含安全验证规则）
 * 5. 派发 AfterExecute 事件
 * 6. 异常时派发 Error 事件并交由 ErrorHandler 处理
 */
class Executor implements ExecutorInterface
{
    private Schema $schema;
    private MiddlewarePipeline $middlewarePipeline;
    private LoggerInterface $logger;
    private EventDispatcherInterface $eventDispatcher;
    private ErrorHandler $errorHandler;
    private bool $debug;
    private int $maxQueryDepth;
    private int $maxQueryComplexity;

    public function __construct(
        Schema $schema,
        MiddlewarePipeline $middlewarePipeline,
        LoggerInterface $logger,
        EventDispatcherInterface $eventDispatcher,
        ErrorHandler $errorHandler,
        bool $debug = false,
        int $maxQueryDepth = 15,
        int $maxQueryComplexity = 1000
    ) {
        $this->schema = $schema;
        $this->middlewarePipeline = $middlewarePipeline;
        $this->logger = $logger;
        $this->eventDispatcher = $eventDispatcher;
        $this->errorHandler = $errorHandler;
        $this->debug = $debug;
        $this->maxQueryDepth = $maxQueryDepth;
        $this->maxQueryComplexity = $maxQueryComplexity;
    }

    /**
     * 执行 GraphQL 查询
     *
     * @param string $query GraphQL 查询字符串
     * @param array $variables 查询变量
     * @param string|null $operationName 操作名称（多操作文档时指定）
     */
    public function execute(string $query, array $variables = [], ?string $operationName = null): ExecutionResult
    {
        $context = new ExecutionContext(
            query: $query,
            variables: $variables,
            operationName: $operationName,
            schema: $this->schema
        );

        $this->eventDispatcher->dispatch(new BeforeExecuteEvent($context));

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
            $executeFn = function (ExecutionContext $ctx) use ($debugFlag, $validationRules) {
                $result = GraphQL::executeQuery(
                    $this->schema,
                    $ctx->getQuery(),
                    null,
                    null,
                    $ctx->getVariables(),
                    $ctx->getOperationName(),
                    null,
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
                $result = $pipeline($context);
            } else {
                $result = $executeFn($context);
            }

            $this->eventDispatcher->dispatch(new AfterExecuteEvent($context, $result->getData()));

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('GraphQL execution error', [
                'error' => $e->getMessage(),
            ]);

            $this->eventDispatcher->dispatch(new ErrorEvent($context, $e));

            $error = $this->errorHandler->handle($e);

            return new ExecutionResult(null, [$error]);
        }
    }
}
