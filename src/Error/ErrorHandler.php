<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Error;

use GraphQL\Error\Error;
use Maiscraft\GraphQL\Contract\LoggerInterface;

/**
 * 错误处理器
 * 
 * 处理 GraphQL 执行过程中的错误
 */
class ErrorHandler implements ErrorHandlerInterface
{
    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * 处理错误
     */
    public function handle(\Throwable $error): Error
    {
        $this->logger->error('GraphQL error occurred', [
            'message' => $error->getMessage(),
            'code' => $error->getCode(),
            'file' => $error->getFile(),
            'line' => $error->getLine(),
        ]);

        // 如果已经是 GraphQL Error，直接返回
        if ($error instanceof Error) {
            return $error;
        }

        // 转换为 GraphQL Error
        return new Error(
            $error->getMessage(),
            null,
            null,
            [],
            null,
            $error
        );
    }
}