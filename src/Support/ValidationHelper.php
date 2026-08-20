<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Support;

use Maiscraft\GraphQL\Annotation\Rules;
use Maiscraft\GraphQL\Contract\ValidatorInterface;
use Maiscraft\GraphQL\Default\SimpleValidator;
use Maiscraft\GraphQL\Error\ValidationError;
use ReflectionClass;
use ReflectionProperty;

/**
 * 验证助手 — 基于 #[Rules] 注解的 InputType 属性验证
 *
 * 验证策略：
 * 1. 优先使用 ValidatorInterface（通常是 Hyperf ValidatorFactory），
 *    支持 Laravel 全部规则（unique/exists/date_format/Rule 对象等）
 * 2. 无 ValidatorInterface 时回退到 SimpleValidator（内置基础规则兜底）
 *
 * 支持三层验证：
 * 1. 属性级 — InputType 属性上的 #[Rules] 注解
 * 2. 嵌套级 — InputType 属性引用另一个 InputType 时递归验证
 * 3. 数组级 — 对数组数据的键值对验证
 *
 * 使用示例：
 * ```php
 * class CreateUserInput {
 *     #[Rules(['required', 'string', 'email', 'unique:users,email'])]
 *     public string $email;
 *
 *     #[Rules(['required', 'string', 'min:8', 'max:32'])]
 *     public string $password;
 * }
 *
 * // 在 Resolver 中校验（ValidatorInterface 通过容器注入）
 * public function createUser(CreateUserInput $input): User {
 *     ValidationHelper::validateOrFail($input, validator: $this->validator);
 * }
 * ```
 *
 * @see Rules 规则注解
 * @see ValidatorInterface 验证器接口
 * @see SimpleValidator 默认兜底验证器
 * @see ValidationError 验证错误
 */
class ValidationHelper
{
    /** 兜底验证器（无 ValidatorInterface 时使用） */
    private static ?SimpleValidator $fallbackValidator = null;

    /**
     * 验证 Input 对象 — 读取其属性的 #[Rules] 注解并验证
 *
     * 遍历对象的所有公共属性，读取 #[Rules] 注解并校验。
     * 属性值为对象或数组时递归校验（嵌套 InputType）。
     *
     * @param object|array $input 输入对象或数组
     * @param string $prefix 错误消息前缀（用于嵌套，如 `user.address`）
     * @param ValidatorInterface|null $validator 验证器（null 时用 SimpleValidator 兜底）
     * @return array<string, string[]> 验证错误 [field => [messages]]；空数组表示通过
     */
    public static function validateInput(mixed $input, string $prefix = '', ?ValidatorInterface $validator = null): array
    {
        if (is_array($input)) {
            return self::validateArray($input, [], $prefix, $validator);
        }

        if (!is_object($input)) {
            return [];
        }

        $reflection = new ReflectionClass($input);
        $errors = [];
        $data = [];
        $rules = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $rulesAnnotation = self::readRulesAnnotation($property);
            if ($rulesAnnotation === null) {
                continue;
            }

            $fieldName = $property->getName();
            $value = $property->isInitialized($input) ? $property->getValue($input) : null;
            $data[$fieldName] = $value;
            $rules[$fieldName] = self::normalizeRules($rulesAnnotation->rules);

            if (is_object($value) || is_array($value)) {
                $nestedKey = $prefix === '' ? $fieldName : "{$prefix}.{$fieldName}";
                $nestedErrors = self::validateInput($value, $nestedKey, $validator);
                $errors = array_merge($errors, $nestedErrors);
            }
        }

        if (!empty($rules)) {
            $fieldErrors = self::validateWithValidator($data, $rules, $validator);
            foreach ($fieldErrors as $field => $messages) {
                $key = $prefix === '' ? $field : "{$prefix}.{$field}";
                $errors[$key] = $messages;
            }
        }

        return $errors;
    }

    /**
     * 验证数组 — 对每个键值对应用规则
     *
     * @param array $data 数据
     * @param array<string, array|string> $rules 规则 [field => ['rule1', 'rule2'] 或 'rule1|rule2']
     * @param string $prefix 错误消息前缀
     * @param ValidatorInterface|null $validator 验证器（null 时用 SimpleValidator 兜底）
     * @return array<string, string[]> 验证错误；空数组表示通过
     */
    public static function validateArray(array $data, array $rules = [], string $prefix = '', ?ValidatorInterface $validator = null): array
    {
        if (empty($rules)) {
            return [];
        }

        $errors = [];
        $normalizedRules = [];
        foreach ($rules as $field => $rule) {
            $normalizedRules[$field] = self::normalizeRules($rule);
        }

        $fieldErrors = self::validateWithValidator($data, $normalizedRules, $validator);
        foreach ($fieldErrors as $field => $messages) {
            $key = $prefix === '' ? $field : "{$prefix}.{$field}";
            $errors[$key] = $messages;
        }

        return $errors;
    }

    /**
     * 验证并抛出异常 — 用于 InputObjectFactory::constructFromArgs() 自动验证
     *
     * 校验失败时抛出 ValidationError，含所有字段级错误。
     *
     * @param mixed $input 输入对象或数组
     * @param string $prefix 错误消息前缀
     * @param ValidatorInterface|null $validator 验证器（null 时用 SimpleValidator 兜底）
     * @throws ValidationError 校验失败时抛出
     */
    public static function validateOrFail(mixed $input, string $prefix = '', ?ValidatorInterface $validator = null): void
    {
        $errors = self::validateInput($input, $prefix, $validator);
        if (!empty($errors)) {
            throw new ValidationError('Validation failed', $errors);
        }
    }

    /**
     * 使用 ValidatorInterface 或 SimpleValidator 执行验证
     *
     * @param array $data 待验证数据 [field => value]
     * @param array<string, array|string> $rules 规则 [field => ['rule1', 'rule2']]
     * @param ValidatorInterface|null $validator 外部注入的验证器
     * @return array<string, string[]> 验证错误 [field => [messages]]
     */
    private static function validateWithValidator(array $data, array $rules, ?ValidatorInterface $validator = null): array
    {
        $v = $validator ?? self::getFallbackValidator();

        // 将数组格式规则转为管道字符串（ValidatorInterface::validate 接受字符串格式）
        $stringRules = [];
        foreach ($rules as $field => $rule) {
            $stringRules[$field] = is_array($rule) ? implode('|', $rule) : $rule;
        }

        if (!$v->validate($data, $stringRules)) {
            $rawErrors = $v->errors();
            $result = [];
            foreach ($rawErrors as $field => $message) {
                $result[$field] = is_array($message) ? $message : [$message];
            }
            return $result;
        }

        return [];
    }

    /**
     * 规范化规则格式为数组
     *
     * @param array|string|null $rules 原始规则
     * @return array<string> 规则数组
     */
    private static function normalizeRules(array|string|null $rules): array
    {
        if ($rules === null || $rules === '') {
            return [];
        }
        if (is_array($rules)) {
            return $rules;
        }
        return explode('|', $rules);
    }

    /**
     * 获取兜底验证器（懒加载单例）
     */
    private static function getFallbackValidator(): SimpleValidator
    {
        if (self::$fallbackValidator === null) {
            self::$fallbackValidator = new SimpleValidator();
        }
        return self::$fallbackValidator;
    }

    /**
     * 读取属性上的 #[Rules] 注解实例
     *
     * @param ReflectionProperty $property 反射属性
     * @return Rules|null 注解实例；无注解返回 null
     */
    private static function readRulesAnnotation(ReflectionProperty $property): ?Rules
    {
        foreach ($property->getAttributes(Rules::class) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }
}
