<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Event;

use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Default\NullLogger;

class GraphQLEventListener
{
    private LoggerInterface $logger;

    public function __construct(?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new NullLogger();
    }

    public function onBeforeExecute(BeforeExecuteEvent $event): void
    {
        $data = $event->getData();
        $this->logger->info('GraphQL query started', [
            'query' => $data['query'],
            'operation_name' => $data['operation_name'],
            'variables' => $data['variables'],
        ]);
    }

    public function onAfterExecute(AfterExecuteEvent $event): void
    {
        $data = $event->getData();
        $this->logger->info('GraphQL query completed', [
            'query' => $data['query'],
            'operation_name' => $data['operation_name'],
            'result' => $data['result'],
        ]);
    }

    public function onError(ErrorEvent $event): void
    {
        $data = $event->getData();
        $this->logger->error('GraphQL query error', [
            'query' => $data['query'],
            'operation_name' => $data['operation_name'],
            'error' => $data['error'],
        ]);
    }
}
