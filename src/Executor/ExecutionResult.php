<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

/**
 * 执行结果
 * 
 * 包含 GraphQL 查询执行的结果
 */
class ExecutionResult
{
    private mixed $data;
    private ?array $errors;

    public function __construct(mixed $data, ?array $errors = null)
    {
        $this->data = $data;
        $this->errors = $errors;
    }

    /**
     * 获取数据
     */
    public function getData(): mixed
    {
        return $this->data;
    }

    /**
     * 获取错误
     */
    public function getErrors(): ?array
    {
        return $this->errors;
    }

    /**
     * 转换为数组
     */
    public function toArray(): array
    {
        $result = [];

        if ($this->data !== null) {
            $result['data'] = $this->data;
        }

        if ($this->errors !== null && count($this->errors) > 0) {
            $result['errors'] = array_map(function ($error) {
                if ($error instanceof \GraphQL\Error\Error) {
                    return [
                        'message' => $error->getMessage(),
                        'locations' => $error->getLocations(),
                        'path' => $error->getPath(),
                    ];
                }
                return ['message' => (string) $error];
            }, $this->errors);
        }

        return $result;
    }

    /**
     * 检查是否有错误
     */
    public function hasErrors(): bool
    {
        return $this->errors !== null && count($this->errors) > 0;
    }
}