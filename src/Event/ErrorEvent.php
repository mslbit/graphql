<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

use Maiscraft\GraphQL\Executor\ExecutionContext;

class ErrorEvent implements EventInterface
{
    private ExecutionContext $context;
    private \Throwable $error;

    public function __construct(ExecutionContext $context, \Throwable $error)
    {
        $this->context = $context;
        $this->error = $error;
    }

    public function getName(): string
    {
        return 'graphql.error';
    }

    public static function getEventName(): string
    {
        return 'graphql.error';
    }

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

    public function getContext(): ExecutionContext
    {
        return $this->context;
    }

    public function getError(): \Throwable
    {
        return $this->error;
    }
}
