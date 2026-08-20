<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

use Maiscraft\GraphQL\Executor\ExecutionContext;

/**
 * 错误事件
 *
 * GraphQL 查询执行过程中发生错误时触发的事件。
 * 携带执行上下文与异常，用于错误日志、错误上报、错误转换等。
 *
 * 架构中的位置：
 * - 位于 Event 目录，实现 EventInterface
 * - 在执行器捕获异常时分发
 * - 监听器可用于记录错误日志、上报 Sentry、转换错误格式等
 *
 * 使用示例：
 * ```php
 * $dispatcher->addListener(ErrorEvent::getEventName(), function (ErrorEvent $event) {
 *     $error = $event->getError();
 *     Sentry::captureException($error);
 * });
 * ```
 *
 * @see EventInterface 实现的接口
 * @see \Maiscraft\GraphQL\Executor\ExecutionContext 执行上下文
 */
class ErrorEvent implements EventInterface
{
    /** @var ExecutionContext 执行上下文 */
    private ExecutionContext $context;

    /** @var \Throwable 异常 */
    private \Throwable $error;

    /**
     * 构造错误事件
     *
     * @param ExecutionContext $context 执行上下文
     * @param \Throwable $error 异常
     */
    public function __construct(ExecutionContext $context, \Throwable $error)
    {
        $this->context = $context;
        $this->error = $error;
    }

    /**
     * 获取事件名称
     *
     * @return string 事件名称，固定为 `graphql.error`
     */
    public function getName(): string
    {
        return 'graphql.error';
    }

    /**
     * 获取事件名称（静态）
     *
     * 用于在不实例化事件的情况下注册监听器。
     *
     * @return string 事件名称，固定为 `graphql.error`
     */
    public static function getEventName(): string
    {
        return 'graphql.error';
    }

    /**
     * 获取事件数据
     *
     * @return array 事件数据，含 query、variables、operation_name、error（含 message、code、file、line）
     */
    public function getData(): array
    {
        return [
            'query' => $this->context->getQuery(),
            'variables' => $this->context->getVariables(),
            'operation_name' => $this->context->getOperationName(),
            'error' => [
                'message' => $this->error->getMessage(),
                'code' => $this->error->getCode(),
                'file' => $this->error->getFile(),
                'line' => $this->error->getLine(),
            ],
        ];
    }

    /**
     * 获取执行上下文
     *
     * @return ExecutionContext 执行上下文
     */
    public function getContext(): ExecutionContext
    {
        return $this->context;
    }

    /**
     * 获取异常
     *
     * @return \Throwable 异常
     */
    public function getError(): \Throwable
    {
        return $this->error;
    }
}
