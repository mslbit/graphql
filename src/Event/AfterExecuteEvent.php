<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

use Maiscraft\GraphQL\Executor\ExecutionContext;

class AfterExecuteEvent implements EventInterface
{
    private ExecutionContext $context;
    private mixed $result;

    public function __construct(ExecutionContext $context, mixed $result)
    {
        $this->context = $context;
        $this->result = $result;
    }

    public function getName(): string
    {
        return 'graphql.after_execute';
    }

    public static function getEventName(): string
    {
        return 'graphql.after_execute';
    }

    public function getData(): array
    {
        return [
            'query' => $this->context->getQuery(),
            'variables' => $this->context->getVariables(),
            'operation_name' => $this->context->getOperationName(),
            'result' => $this->result,
        ];
    }

    public function getContext(): ExecutionContext
    {
        return $this->context;
    }

    public function getResult(): mixed
    {
        return $this->result;
    }
}
