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
 * 职责：
 *   - 在查询执行前对输入变量进行全局验证。
 *   - 仅当配置了全局验证规则（`globalRules` 非空）时生效；未配置则直接透传。
 *   - 校验失败时抛出 GraphQL Error（取第一条错误消息），阻止查询执行。
 *
 * 架构中的位置：
 *   - 位于 `Middleware\Builtins` 子命名空间，实现 {@see MiddlewareInterface}（查询级）。
 *   - 与 {@see FieldValidationMiddleware} 互补：本类按「整查询输入」校验，
 *     FieldValidationMiddleware 通过 #[Validation] 注解按「单字段参数」校验。两者可共存。
 *   - 依赖 {@see ValidatorInterface} 抽象，可对接 Hyperf Validator、Respect/Validation 等。
 *   - 属于前置校验型中间件，应位于 resolver 之前。
 *
 * 校验数据：
 *   - 将 query、variables、operationName 组装为待校验数据数组。
 *   - 按 `globalRules`（形如 `['field' => 'rule1|rule2']`）进行校验。
 *   - 错误消息来自 `globalMessages`（形如 `['field.rule' => 'message']`）。
 *
 * 使用示例：
 *   ```php
 *   // 1. 配置全局规则：限制 query 长度、variables 必填
 *   $middleware = new ValidationMiddleware(
 *       validator: $validator,
 *       globalRules: [
 *           'query' => 'required|string|max:2048',
 *       ],
 *       globalMessages: [
 *           'query.max' => 'Query too long',
 *       ],
 *   );
 *   $pipeline->add($middleware);
 *
 *   // 2. 无全局规则（默认）：等价于不注册此中间件，直接透传
 *   $noop = new ValidationMiddleware($validator);
 *   ```
 *
 * @see \Maiscraft\GraphQL\Middleware\Builtins\FieldValidationMiddleware 字段级验证中间件
 * @see \Maiscraft\GraphQL\Contract\ValidatorInterface                     验证器抽象接口
 * @see \GraphQL\Error\Error                                              webonyx GraphQL Error
 * @see \Maiscraft\GraphQL\Executor\ExecutionContext                       执行上下文
 */
class ValidationMiddleware implements MiddlewareInterface
{
    /**
     * 验证器实现实例。
     */
    private ValidatorInterface $validator;

    /**
     * 构造函数。
     *
     * @param ValidatorInterface $validator      验证器实现（Hyperf Validator 等）
     * @param array              $globalRules    全局验证规则，形如 `['field' => 'rule1|rule2']`。
     *                                           为空则禁用全局校验，直接透传。
     * @param array              $globalMessages 全局错误消息，形如 `['field.rule' => 'message']`。
     *                                           用于自定义校验失败时的提示文案。
     */
    public function __construct(
        ValidatorInterface $validator,
        private array $globalRules = [],
        private array $globalMessages = []
    ) {
        $this->validator = $validator;
    }

    /**
     * 处理查询级输入校验。
     *
     * 执行流程：
     *   1. 无全局规则则直接透传（等价于未注册此中间件）。
     *   2. 组装待校验数据：query、variables、operationName。
     *   3. 调用 `ValidatorInterface::validate()` 校验。
     *   4. 校验失败：取第一条错误消息（字符串或 JSON），抛出 GraphQL Error。
     *   5. 校验通过：调用 `$next($context)` 继续管道。
     *
     * @param ExecutionContext $context 当前查询执行上下文
     * @param callable(ExecutionContext): mixed $next 管道中的下一个中间件或 resolver
     * @return mixed 校验通过则返回下游执行结果
     *
     * @throws \GraphQL\Error\Error 当输入校验失败时抛出（取第一条错误消息）
     * @throws \Throwable           透传下游中间件/resolver 抛出的异常
     */
    public function handle(ExecutionContext $context, callable $next): mixed
    {
        // 无全局规则则跳过，直接透传
        if (empty($this->globalRules)) {
            return $next($context);
        }

        // 组装待校验数据：query 文本、变量、operation 名称
        $data = [
            'query' => $context->getQuery(),
            'variables' => $context->getVariables(),
            'operationName' => $context->getOperationName(),
        ];

        // 调用验证器校验整批数据
        if (!$this->validator->validate($data, $this->globalRules, $this->globalMessages)) {
            // 校验失败：取第一条错误消息
            $errors = $this->validator->errors();
            // reset 取数组首元素，兜底 'Validation failed'
            $firstError = reset($errors) ?: 'Validation failed';
            // 错误可能是字符串或结构化数据，统一转为字符串
            throw new Error(is_string($firstError) ? $firstError : json_encode($firstError));
        }

        // 校验通过，继续管道
        return $next($context);
    }

    /**
     * 获取中间件名称。
     *
     * @return string 固定返回 'validation'，作为 Registry 中的注册键
     */
    public function getName(): string
    {
        return 'validation';
    }
}
