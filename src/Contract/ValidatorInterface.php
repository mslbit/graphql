<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 验证器契约
 *
 * 定义 GraphQL 引擎所需的验证操作接口。
 * 核心包通过此接口在 Input 参数解析时校验数据合法性，
 * 不绑定具体验证实现。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是引擎与验证系统之间的解耦点
 * - 引擎在 Input 参数解析、字段参数校验时调用此接口
 * - 适配层需实现此接口以桥接框架验证系统（Hyperf Validator、Laravel Validator 等）
 *
 * 使用示例：
 * ```php
 * // 适配层实现（桥接 Hyperf Validator）
 * class HyperfValidator implements ValidatorInterface {
 *     private array $errors = [];
 *
 *     public function validate(mixed $data, array $rules, array $messages = []): bool {
 *         $validator = ValidatorFactory::make($data, $rules, $messages);
 *         $this->errors = $validator->errors()->toArray();
 *         return $validator->passes();
 *     }
 *
 *     public function errors(): array {
 *         return $this->errors;
 *     }
 *
 *     public function validateField(string $field, mixed $value, string $rule): bool {
 *         return $this->validate([$field => $value], [$field => $rule]);
 *     }
 * }
 *
 * // 引擎内消费
 * if (!$validator->validate($input, ['email' => 'required|email'])) {
 *     throw new ValidationError('Validation failed', $validator->errors());
 * }
 * ```
 *
 * @see \Maiscraft\GraphQL\Default\SimpleValidator 默认简单实现
 * @see \Maiscraft\GraphQL\Error\ValidationError 验证失败时抛出的错误
 * @see \Maiscraft\GraphQL\Support\ValidationHelper 验证辅助工具（注解驱动）
 */
interface ValidatorInterface
{
    /**
     * 验证数据
     *
     * 对数据按规则批量校验，校验结果通过 errors() 获取。
     *
     * @param mixed $data 待验证数据（通常是数组或对象）
     * @param array $rules 验证规则，格式 `['field' => 'rule1|rule2']`，如 `['email' => 'required|email']`
     * @param array $messages 自定义错误消息，格式 `['field.rule' => 'message']`，如 `['email.required' => '邮箱必填']`
     * @return bool 全部规则通过返回 true，任一规则失败返回 false
     */
    public function validate(mixed $data, array $rules, array $messages = []): bool;

    /**
     * 获取上次验证的错误列表
     *
     * 应在 validate() 返回 false 后调用。
     *
     * @return array 错误列表，格式 `['field' => 'error message']`
     */
    public function errors(): array;

    /**
     * 验证单个字段
     *
     * 便捷方法，等价于 `validate([$field => $value], [$field => $rule])`。
     *
     * @param string $field 字段名
     * @param mixed $value 字段值
     * @param string $rule 验证规则（pipe 分隔，如 `required|email`）
     * @return bool 验证通过返回 true，否则返回 false
     */
    public function validateField(string $field, mixed $value, string $rule): bool;
}
