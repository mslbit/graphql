<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Middleware\Builtins;

use GraphQL\Language\Parser;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\InlineFragmentNode;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\SelectionSetNode;
use Maiscraft\GraphQL\Error\GraphQLError;
use Maiscraft\GraphQL\Executor\ExecutionContext;
use Maiscraft\GraphQL\Middleware\MiddlewareInterface;

/**
 * 字段数限制中间件（查询级）
 *
 * 职责：
 *   - 在查询执行前统计 AST 叶子字段数，超出阈值时抛出验证错误，阻止查询执行。
 *   - 防御恶意/低效查询：避免客户端请求过宽（如嵌套 list 全字段 + 多层关联），
 *     导致 DB 高负载或响应体过大。
 *   - 正确处理 FragmentSpread（通过 FragmentDefinitionNode 解引用）与 InlineFragment。
 *
 * 架构中的位置：
 *   - 位于 `Middleware\Builtins` 子命名空间，实现 {@see MiddlewareInterface}（查询级）。
 *   - 与 webonyx/graphql-php 内置的 QueryDepth、QueryComplexity 互补：
 *     Executor 已内置深度与复杂度限制，本中间件补充「字段数」维度限制。
 *   - 在管道中应位于 resolver 之前（前置校验型中间件），通常排在鉴权/限流之后。
 *
 * 统计规则：
 *   - 仅统计 FieldNode（叶子字段与非叶子字段都计 1）。
 *   - InlineFragment：递归统计其 selectionSet（不额外计数自身）。
 *   - FragmentSpread：通过 FragmentDefinitionNode 解引用后递归统计其 selectionSet。
 *   - 仅统计 OperationDefinitionNode（query/mutation/subscription），FragmentDefinition
 *     本身不计入（它们通过 spread 被引用时才计入）。
 *
 * 使用示例：
 *   ```php
 *   // 限制单次查询最多 200 个字段
 *   $middleware = new FieldCountMiddleware(maxFieldCount: 200);
 *   $pipeline->add($middleware);
 *
 *   // 严格场景：限制 50 个字段
 *   $strict = new FieldCountMiddleware(50);
 *   ```
 *
 * @see \Maiscraft\GraphQL\Middleware\MiddlewareInterface  中间件接口
 * @see \Maiscraft\GraphQL\Error\GraphQLError               GraphQL 错误工厂
 * @see \GraphQL\Language\Parser                            webonyx AST 解析器
 */
class FieldCountMiddleware implements MiddlewareInterface
{
    /**
     * 构造函数。
     *
     * @param int $maxFieldCount 单次查询允许的最大字段数，默认 200。
     *                            超出则抛出 validation 错误，阻止查询执行。
     */
    public function __construct(private int $maxFieldCount = 200)
    {
    }

    /**
     * 处理字段数限制校验。
     *
     * 执行流程：
     *   1. 空查询直接透传（无需统计）。
     *   2. 解析 query 为 AST；解析失败则透传（交由后续 resolver/Executor 报具体语法错误）。
     *   3. 统计 AST 字段数；超过阈值则抛出 GraphQLError::validation。
     *   4. 通过校验则调用 `$next($context)` 继续管道。
     *
     * @param ExecutionContext $context 当前查询执行上下文
     * @param callable(ExecutionContext): mixed $next 管道中的下一个中间件或 resolver
     * @return mixed 校验通过则返回下游执行结果
     *
     * @throws \Maiscraft\GraphQL\Error\GraphQLError 字段数超过 maxFieldCount 时抛出 validation 错误
     * @throws \Throwable                            透传下游中间件/resolver 抛出的异常
     */
    public function handle(ExecutionContext $context, callable $next): mixed
    {
        $query = $context->getQuery();
        // 空查询无需统计，直接透传
        if ($query === '') {
            return $next($context);
        }

        try {
            // 解析 query 为 AST DocumentNode
            $document = Parser::parse($query);
        } catch (\Throwable) {
            // 解析失败时不在此处报错，交由后续 resolver/Executor 报具体语法错误
            return $next($context);
        }

        // 统计 AST 字段数
        $fieldCount = $this->countFields($document);
        // 超过阈值则抛出验证错误，阻止查询执行
        if ($fieldCount > $this->maxFieldCount) {
            throw GraphQLError::validation(
                "Field count {$fieldCount} exceeds max {$this->maxFieldCount}"
            );
        }

        // 校验通过，继续管道
        return $next($context);
    }

    /**
     * 获取中间件名称。
     *
     * @return string 固定返回 'field_count'，作为 Registry 中的注册键
     */
    public function getName(): string
    {
        return 'field_count';
    }

    /**
     * 统计 DocumentNode 中所有 OperationDefinition 的字段数总和。
     *
     * 算法：
     *   1. 第一遍扫描：收集所有 FragmentDefinitionNode 到映射表，供 FragmentSpread 解引用。
     *   2. 第二遍扫描：对每个 OperationDefinitionNode 递归统计其 selectionSet 字段数。
     *
     * @param DocumentNode $document 已解析的 AST 文档节点
     * @return int 所有 operation 的字段数总和
     */
    private function countFields(DocumentNode $document): int
    {
        // 第一遍：建立 fragment 名称 → FragmentDefinitionNode 映射，供 spread 解引用
        $fragments = [];
        foreach ($document->definitions as $definition) {
            if ($definition instanceof FragmentDefinitionNode) {
                $fragments[$definition->name->value] = $definition;
            }
        }

        // 第二遍：累加每个 OperationDefinition 的字段数
        $count = 0;
        foreach ($document->definitions as $definition) {
            if ($definition instanceof OperationDefinitionNode && $definition->selectionSet !== null) {
                $count += $this->countSelections($definition->selectionSet, $fragments);
            }
        }
        return $count;
    }

    /**
     * 递归统计 SelectionSet 中的字段数。
     *
     * 处理三种 selection 类型：
     *   - FieldNode：计 1，并递归其子 selectionSet（嵌套字段）。
     *   - InlineFragmentNode：不额外计数自身，仅递归其 selectionSet。
     *   - FragmentSpreadNode：通过 fragments 映射解引用对应 FragmentDefinitionNode，
     *     递归其 selectionSet；未定义的 fragment 静默跳过（交由后续校验报错）。
     *
     * @param SelectionSetNode                       $selectionSet 当前要统计的选择集
     * @param array<string, FragmentDefinitionNode>  $fragments    fragment 名称 → 定义节点映射
     * @return int 当前选择集及其子节点的字段数总和
     */
    private function countSelections(SelectionSetNode $selectionSet, array $fragments): int
    {
        $count = 0;
        foreach ($selectionSet->selections as $selection) {
            if ($selection instanceof FieldNode) {
                // 字段节点：计 1
                $count++;
                // 若有子选择集（非叶子字段），递归统计
                if ($selection->selectionSet !== null) {
                    $count += $this->countSelections($selection->selectionSet, $fragments);
                }
            } elseif ($selection instanceof InlineFragmentNode && $selection->selectionSet !== null) {
                // 内联片段：不额外计数自身，仅递归其选择集
                $count += $this->countSelections($selection->selectionSet, $fragments);
            } elseif ($selection instanceof FragmentSpreadNode) {
                // 片段展开：解引用对应 FragmentDefinition 后递归统计
                $fragName = $selection->name->value;
                if (isset($fragments[$fragName])) {
                    $count += $this->countSelections($fragments[$fragName]->selectionSet, $fragments);
                }
            }
        }
        return $count;
    }
}