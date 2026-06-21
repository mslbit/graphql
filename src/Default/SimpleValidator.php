<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\ValidatorInterface;

/**
 * 简单验证器实现
 * 
 * 提供基础的验证功能，用于无依赖场景
 */
class SimpleValidator implements ValidatorInterface
{
    private array $errors = [];

    /**
     * 验证数据
     */
    public function validate(mixed $data, array $rules, array $messages = []): bool
    {
        $this->errors = [];

        foreach ($rules as $field => $rule) {
            $value = is_array($data) ? ($data[$field] ?? null) : null;

            if (!$this->validateField($field, $value, $rule)) {
                $this->errors[$field] = $messages[$field] ?? "Field {$field} validation failed";
            }
        }

        return empty($this->errors);
    }

    /**
     * 获取验证错误
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * 验证单个字段
     */
    public function validateField(string $field, mixed $value, string $rule): bool
    {
        $rules = explode('|', $rule);

        foreach ($rules as $r) {
            if (!$this->checkRule($r, $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 检查单个规则
     */
    private function checkRule(string $rule, mixed $value): bool
    {
        // required 规则
        if ($rule === 'required') {
            return $value !== null && $value !== '';
        }

        // email 规则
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

        // min 规则
        if (str_starts_with($rule, 'min:')) {
            $min = (int) substr($rule, 4);
            if ($value === null || $value === '') {
                return true;
            }
            return strlen((string) $value) >= $min;
        }

        // max 规则
        if (str_starts_with($rule, 'max:')) {
            $max = (int) substr($rule, 4);
            if ($value === null || $value === '') {
                return true;
            }
            return strlen((string) $value) <= $max;
        }

        // between 规则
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

        // in 规则
        if (str_starts_with($rule, 'in:')) {
            $values = explode(',', substr($rule, 3));
            return in_array($value, $values);
        }

        // 默认通过
        return true;
    }
}