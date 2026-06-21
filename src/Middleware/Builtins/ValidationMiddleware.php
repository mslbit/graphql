<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use Maiscraft\GraphQL\Middleware\MiddlewareInterface;
use Maiscraft\GraphQL\Executor\ExecutionContext;
use Maiscraft\GraphQL\Contract\ValidatorInterface;
use GraphQL\Error\Error;

/**
 * 全局验证中间件（查询级）
 *
 * 在查询执行前对输入变量进行全局验证。
 * 仅当配置了全局验证规则时生效。
 *
 * 字段级细粒度验证由 FieldValidationMiddleware 通过 #[Validation] 注解实现。
 */
class ValidationMiddleware implements MiddlewareInterface
{
    private ValidatorInterface $validator;

    /**
     * @param ValidatorInterface $validator 验证器实现
     * @param array $globalRules 全局验证规则 ['field' => 'rule1|rule2']
     * @param array $globalMessages 全局错误消息 ['field.rule' => 'message']
     */
    public function __construct(
        ValidatorInterface $validator,
        private array $globalRules = [],
        private array $globalMessages = []
    ) {
        $this->validator = $validator;
    }

    public function handle(ExecutionContext $context, callable $next): mixed
    {
        // 无全局规则则跳过
        if (empty($this->globalRules)) {
            return $next($context);
        }

        $data = [
            'query' => $context->getQuery(),
            'variables' => $context->getVariables(),
            'operationName' => $context->getOperationName(),
        ];

        if (!$this->validator->validate($data, $this->globalRules, $this->globalMessages)) {
            $errors = $this->validator->errors();
            $firstError = reset($errors) ?: 'Validation failed';
            throw new Error(is_string($firstError) ? $firstError : json_encode($firstError));
        }

        return $next($context);
    }

    public function getName(): string
    {
        return 'validation';
    }
}
