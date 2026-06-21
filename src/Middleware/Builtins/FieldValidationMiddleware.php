<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Executor\FieldExecutionContext;
use Maiscraft\GraphQL\Middleware\FieldMiddlewareInterface;
use Maiscraft\GraphQL\Contract\ValidatorInterface;
use Maiscraft\GraphQL\Annotation\Validation;
use GraphQL\Error\Error;

/**
 * 字段级验证中间件
 *
 * 在每个字段解析时，根据 #[Validation] 注解验证输入参数。
 * 仅对带 #[Validation] 注解的字段生效。
 */
class FieldValidationMiddleware implements FieldMiddlewareInterface
{
    private ValidatorInterface $validator;

    public function __construct(ValidatorInterface $validator)
    {
        $this->validator = $validator;
    }

    public function handleField(FieldExecutionContext $context, callable $next): mixed
    {
        $validationAnnotation = $context->getAnnotation(Validation::class);

        if (!$validationAnnotation instanceof Validation) {
            return $next($context);
        }

        $field = $validationAnnotation->field ?? $context->fieldName;
        $value = $context->args[$field] ?? null;

        if (!$this->validator->validateField($field, $value, $validationAnnotation->rules)) {
            $message = $validationAnnotation->message ?: "Validation failed for field {$field}";
            throw new Error($message);
        }

        return $next($context);
    }
}