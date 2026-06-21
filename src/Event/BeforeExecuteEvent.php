<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

use Maiscraft\GraphQL\Executor\ExecutionContext;

class BeforeExecuteEvent implements EventInterface
{
    private ExecutionContext $context;

    public function __construct(ExecutionContext $context)
    {
        $this->context = $context;
    }

    public function getName(): string
    {
        return 'graphql.before_execute';
    }

    public static function getEventName(): string
    {
        return 'graphql.before_execute';
    }

    public function getData(): array
    {
        return [
            'query' => $this->context->getQuery(),
            'variables' => $this->context->getVariables(),
            'operation_name' => $this->context->getOperationName(),
        ];
    }

    public function getContext(): ExecutionContext
    {
        return $this->context;
    }
}
