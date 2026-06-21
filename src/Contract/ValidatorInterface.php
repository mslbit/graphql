<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 验证接口
 * 
 * 定义 GraphQL 引擎所需的验证操作接口
 * 适配层需要实现此接口以注入具体的验证实现
 */
interface ValidatorInterface
{
    /**
     * 验证数据
     *
     * @param mixed $data 待验证数据
     * @param array $rules 验证规则 ['field' => 'rule1|rule2']
     * @param array $messages 自定义错误消息 ['field.rule' => 'message']
     * @return bool 是否验证通过
     */
    public function validate(mixed $data, array $rules, array $messages = []): bool;

    /**
     * 获取验证错误
     *
     * @return array 错误列表 ['field' => 'error message']
     */
    public function errors(): array;

    /**
     * 验证单个字段
     *
     * @param string $field 字段名
     * @param mixed $value 字段值
     * @param string $rule 验证规则
     * @return bool 是否验证通过
     */
    public function validateField(string $field, mixed $value, string $rule): bool;
}