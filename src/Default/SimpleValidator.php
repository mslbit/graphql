<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\ValidatorInterface;

/**
 * 简单验证器默认实现
 *
 * 提供基础的验证功能，用于无依赖场景（测试、CLI、原型开发）。
 * 支持管道分隔的规则字符串，如 `required|email|min:5`。
 *
 * 架构中的位置：
 * - 位于 Default 目录，是 ValidatorInterface 的默认实现
 * - 适用于无框架环境；生产环境应替换为 Hyperf Validator 等框架实现
 * - 支持规则：required、email、integer、numeric、min:N、max:N、between:N,M、in:a,b,c
 *
 * 使用示例：
 * ```php
 * $validator = new SimpleValidator();
 *
 * $rules = [
 *     'email' => 'required|email',
 *     'age' => 'integer|min:0|max:150',
 *     'role' => 'in:admin,user,guest',
 * ];
 *
 * if (!$validator->validate($input, $rules)) {
 *     $errors = $validator->errors();
 *     throw new ValidationError('Validation failed', $errors);
 * }
 * ```
 *
 * @see ValidatorInterface 实现的接口
 */
class SimpleValidator implements ValidatorInterface
{
    /** @var array<string, string> 验证错误，键为字段名，值为错误消息 */
    private array $errors = [];

    /**
     * 验证数据
     *
     * 对每个字段应用规则，失败的字段记录到 errors。
     *
     * @param mixed $data 待验证数据（数组）
     * @param array $rules 验证规则，格式 `['field' => 'rule1|rule2']`
     * @param array $messages 自定义错误消息，格式 `['field' => 'message']`
     * @return bool 全部通过返回 true，任一失败返回 false
     */
    public function validate(mixed $data, array $rules, array $messages = []): bool
    {
        // 重置错误列表
        $this->errors = [];

        foreach ($rules as $field => $rule) {
            // 仅支持数组数据；非数组数据的字段值视为 null
            $value = is_array($data) ? ($data[$field] ?? null) : null;

            if (!$this->validateField($field, $value, $rule)) {
                // 优先使用自定义消息，否则使用默认消息
                $this->errors[$field] = $messages[$field] ?? "Field {$field} validation failed";
            }
        }

        return empty($this->errors);
    }

    /**
     * 获取验证错误
     *
     * @return array 错误列表，格式 `['field' => 'error message']`
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * 验证单个字段
     *
     * 将管道分隔的规则拆分为多条，依次校验，任一失败即返回 false。
     *
     * @param string $field 字段名
     * @param mixed $value 字段值
     * @param string $rule 验证规则（pipe 分隔，如 `required|email`）
     * @return bool 全部规则通过返回 true，否则返回 false
     */
    public function validateField(string $field, mixed $value, string $rule): bool
    {
        // 拆分管道分隔的规则
        $rules = explode('|', $rule);

        foreach ($rules as $r) {
            if (!$this->checkRule($r, $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 检查单条规则
     *
     * 支持的规则：
     * - required：非 null 且非空字符串
     * - email：合法邮箱格式（空值跳过，由 required 单独校验）
     * - integer：合法整数
     * - numeric：合法数字
     * - min:N：字符串长度 >= N
     * - max:N：字符串长度 <= N
     * - between:N,M：字符串长度在 [N, M] 范围内
     * - in:a,b,c：值在枚举列表中
     *
     * @param string $rule 规则字符串
     * @param mixed $value 字段值
     * @return bool 通过返回 true，否则返回 false
     */
    private function checkRule(string $rule, mixed $value): bool
    {
        // required 规则：非 null 且非空字符串
        if ($rule === 'required') {
            return $value !== null && $value !== '';
        }

        // email 规则：空值跳过（非必填），非空则校验格式
        if ($rule === 'email') {
            if ($value === null || $value === '') {
                return true; // 非必填字段允许空值
            }
            return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
        }

        // integer 规则
        if ($rule === 'integer') {
            if ($value === null || $value === '') {
                return true;
            }
            return filter_var($value, FILTER_VALIDATE_INT) !== false;
        }

        // numeric 规则
        if ($rule === 'numeric') {
            if ($value === null || $value === '') {
                return true;
            }
            return is_numeric($value);
        }

        // min:N 规则：字符串长度 >= N
        if (str_starts_with($rule, 'min:')) {
            $min = (int) substr($rule, 4);
            if ($value === null || $value === '') {
                return true;
            }
            return strlen((string) $value) >= $min;
        }

        // max:N 规则：字符串长度 <= N
        if (str_starts_with($rule, 'max:')) {
            $max = (int) substr($rule, 4);
            if ($value === null || $value === '') {
                return true;
            }
            return strlen((string) $value) <= $max;
        }

        // between:N,M 规则：字符串长度在 [N, M] 范围内
        if (str_starts_with($rule, 'between:')) {
            $params = explode(',', substr($rule, 8));
            $min = (int) $params[0];
            $max = (int) $params[1];
            if ($value === null || $value === '') {
                return true;
            }
            $len = strlen((string) $value);
            return $len >= $min && $len <= $max;
        }

        // in:a,b,c 规则：值在枚举列表中
        if (str_starts_with($rule, 'in:')) {
            $values = explode(',', substr($rule, 3));
            return in_array($value, $values);
        }

        // 未知规则默认通过（宽松策略）
        return true;
    }
}
