<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

use GraphQL\Executor\ExecutionResult as WebonyxExecutionResult;
use GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter;
use GraphQL\Executor\Promise\Promise;
use Maiscraft\GraphQL\Contract\EventDispatcherInterface;
use Maiscraft\GraphQL\Event\AfterExecuteEvent;
use Maiscraft\GraphQL\Event\ErrorEvent;

/**
 * 事件派发 PromiseAdapter —— 在结果就绪时派发 AfterExecuteEvent / ErrorEvent
 *
 * 继承 SyncPromiseAdapter，保持同步执行语义。
 * webonyx 在 executeOperation() / executeBatch() 结束时调用 wait() 解析 Promise，
 * 此处拦截 wait() 的返回值，完成事件派发：
 *
 * - AfterExecuteEvent：wait() 成功返回后，对每个 ExecutionResult 派发
 * - ErrorEvent：wait() 抛出异常时派发，然后重新抛出
 *
 * BeforeExecuteEvent 在 ServerConfig::setContext() callable 中派发（执行前），
 * AfterExecuteEvent / ErrorEvent 在此处派发（执行后），形成完整的事件生命周期。
 *
 * 批量操作：executeBatch() 只调用一次 wait()，返回 array<ExecutionResult>，
 * 此处遍历结果数组，对每个 (context, result) 对派发 AfterExecuteEvent。
 *
 * @see \Maiscraft\GraphQL\Executor\Executor::createServerConfig() 创建此实例
 * @see \GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter 被继承的同步实现
 */
class EventDispatchingPromiseAdapter extends SyncPromiseAdapter
{
    private EventDispatcherInterface $eventDispatcher;

    /** @var array<ExecutionContext> 按执行顺序收集的上下文（引用共享，由 setContext callable 填充） */
    private array $contexts;

    /**
     * @param EventDispatcherInterface $eventDispatcher 事件分发器
     * @param array<ExecutionContext> &$contexts 上下文收集数组（引用，由 setContext callable 追加）
     */
    public function __construct(EventDispatcherInterface $eventDispatcher, array &$contexts)
    {
        $this->eventDispatcher = $eventDispatcher;
        $this->contexts = &$contexts;
    }

    /**
     * 等待 Promise 完成并派发事件
     *
     * webonyx 在 executeOperation() / executeBatch() 中调用此方法。
     * - 成功：对每个 ExecutionResult 派发 AfterExecuteEvent
     * - 失败：派发 ErrorEvent 然后重新抛出异常
     *
     * @param Promise $promise 待解析的 Promise
     * @return mixed 解析后的值（ExecutionResult 或 array<ExecutionResult>）
     * @throws \Throwable 从 parent::wait() 传播的异常
     */
    public function wait(Promise $promise)
    {
        try {
            $result = parent::wait($promise);
        } catch (\Throwable $e) {
            $ctx = array_shift($this->contexts);
            if ($ctx !== null) {
                $this->eventDispatcher->dispatch(new ErrorEvent($ctx, $e));
            }
            throw $e;
        }

        if ($result instanceof WebonyxExecutionResult) {
            $ctx = array_shift($this->contexts);
            if ($ctx !== null) {
                $this->eventDispatcher->dispatch(new AfterExecuteEvent($ctx, $result));
            }
        } elseif (is_array($result)) {
            foreach ($result as $r) {
                $ctx = array_shift($this->contexts);
                if ($ctx !== null) {
                    $this->eventDispatcher->dispatch(new AfterExecuteEvent($ctx, $r));
                }
            }
        }

        return $result;
    }
}