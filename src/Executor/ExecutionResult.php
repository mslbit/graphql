<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

/**
 * 执行结果 —— 封装 GraphQL 查询的执行结果
 *
 * 遵循 GraphQL 规范的响应格式：
 * - 成功：`{ data: {...} }`
 * - 部分错误：`{ data: {...}, errors: [...] }`
 * - 完全失败：`{ data: null, errors: [...] }`
 *
 * @see \Maiscraft\GraphQL\Executor\Executor 产生此结果的执行器
 */
class ExecutionResult
{
    /** 查询数据（null 表示完全失败） */
    private mixed $data;

    /** 错误数组（null 或空数组表示无错误） */
    private ?array $errors;

    /**
     * @param mixed $data 查询数据
     * @param array|null $errors 错误数组
     */
    public function __construct(mixed $data, ?array $errors = null)
    {
        $this->data = $data;
        $this->errors = $errors;
    }

    /**
     * 获取数据
     *
     * @return mixed 查询数据
     */
    public function getData(): mixed
    {
        return $this->data;
    }

    /**
     * 获取错误
     *
     * @return array|null 错误数组或 null
     */
    public function getErrors(): ?array
    {
        return $this->errors;
    }

    /**
     * 转换为数组 —— 遵循 GraphQL 规范的响应格式
     *
     * @param bool $debug 为 true 时错误信息包含调试消息和堆栈（生产环境应设为 false）
     * @return array GraphQL 规范格式的响应数组
     */
    public function toArray(bool $debug = false): array
    {
        $result = [];

        if ($this->data !== null) {
            $result['data'] = $this->data;
        }

        if ($this->errors !== null && count($this->errors) > 0) {
            $flag = $debug ? (\GraphQL\Error\DebugFlag::INCLUDE_DEBUG_MESSAGE | \GraphQL\Error\DebugFlag::INCLUDE_TRACE) : \GraphQL\Error\DebugFlag::NONE;
            $result['errors'] = array_map(function ($error) use ($flag) {
                if ($error instanceof \GraphQL\Error\Error) {
                    $formatted = \GraphQL\Error\FormattedError::createFromException($error, $flag);
                    return $formatted;
                }
                return ['message' => (string) $error];
            }, $this->errors);
        }

        return $result;
    }

    /**
     * 检查是否有错误
     *
     * @return bool true 表示有错误
     */
    public function hasErrors(): bool
    {
        return $this->errors !== null && count($this->errors) > 0;
    }
}