<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

use GraphQL\Type\Schema;
use Maiscraft\GraphQL\Annotation\Annotation;
use Maiscraft\GraphQL\Contract\GuardInterface;

/**
 * 查询级执行上下文 —— 包含 GraphQL 查询执行所需的所有信息
 *
 * 在 Executor::execute() 中创建，传递给查询级中间件管道。
 * 中间件可以读取/修改上下文中的信息（如设置 Guard、修改 args 等）。
 *
 * @see \Maiscraft\GraphQL\Executor\Executor 创建此上下文的执行器
 * @see \Maiscraft\GraphQL\Middleware\MiddlewareInterface 消费此上下文的中间件
 */
class ExecutionContext
{
    /** GraphQL 查询字符串 */
    private string $query;

    /** 查询变量 */
    private array $variables;

    /** 操作名称（多操作文档时指定） */
    private ?string $operationName;

    /** GraphQL Schema */
    private Schema $schema;

    /** 当前字段名 */
    private string $fieldName;

    /** 字段参数 */
    private array $args;

    /** 客户端 ID（用于限流等） */
    private ?string $clientId;

    /** 字段级注解集合（注解类名 => 注解实例） */
    private array $annotations = [];

    /** 安全守卫（GuardInterface 实例） */
    private ?GuardInterface $guard = null;

    /** 解析器 */
    private $resolver = null;

    /** webonyx 执行上下文（contextValue），透传给 resolver */
    private $context = null;

    /**
     * @param string $query GraphQL 查询字符串
     * @param array $variables 查询变量
     * @param string|null $operationName 操作名称
     * @param Schema|null $schema GraphQL Schema
     * @param string|null $fieldName 当前字段名
     * @param array $args 字段参数
     * @param string|null $clientId 客户端 ID
     * @param mixed $context webonyx 执行上下文
     */
    public function __construct(
        string $query,
        array $variables = [],
        ?string $operationName = null,
        ?Schema $schema = null,
        ?string $fieldName = null,
        array $args = [],
        ?string $clientId = null,
        mixed $context = null
    ) {
        $this->query = $query;
        $this->variables = $variables;
        $this->operationName = $operationName;
        $this->schema = $schema;
        $this->fieldName = $fieldName ?? '';
        $this->args = $args;
        $this->clientId = $clientId;
        $this->context = $context;
    }

    /**
     * 获取查询字符串
     */
    public function getQuery(): string
    {
        return $this->query;
    }

    /**
     * 获取变量
     */
    public function getVariables(): array
    {
        return $this->variables;
    }

    /**
     * 获取操作名称
     */
    public function getOperationName(): ?string
    {
        return $this->operationName;
    }

    /**
     * 获取 Schema
     */
    public function getSchema(): ?Schema
    {
        return $this->schema;
    }

    /**
     * 获取字段名称
     */
    public function getFieldName(): string
    {
        return $this->fieldName;
    }

    /**
     * 设置字段名称
     */
    public function setFieldName(string $fieldName): void
    {
        $this->fieldName = $fieldName;
    }

    /**
     * 获取参数
     */
    public function getArgs(): array
    {
        return $this->args;
    }

    /**
     * 设置参数
     */
    public function setArgs(array $args): void
    {
        $this->args = $args;
    }

    /**
     * 获取客户端 ID
     */
    public function getClientId(): ?string
    {
        return $this->clientId;
    }

    /**
     * 设置客户端 ID
     */
    public function setClientId(string $clientId): void
    {
        $this->clientId = $clientId;
    }

    /**
     * 获取注解
     */
    public function getAnnotation(string $annotationClass): ?Annotation
    {
        return $this->annotations[$annotationClass] ?? null;
    }

    /**
     * 获取所有注解
     */
    public function getAnnotations(string $annotationClass): array
    {
        return isset($this->annotations[$annotationClass]) 
            ? [$this->annotations[$annotationClass]] 
            : [];
    }

    /**
     * 设置注解
     */
    public function setAnnotation(string $annotationClass, Annotation $annotation): void
    {
        $this->annotations[$annotationClass] = $annotation;
    }

    /**
     * 获取安全守卫
     */
    public function getGuard(): ?GuardInterface
    {
        return $this->guard;
    }

    /**
     * 设置安全守卫
     */
    public function setGuard(GuardInterface $guard): void
    {
        $this->guard = $guard;
    }

    /**
     * 获取解析器
     */
    public function getResolver(): mixed
    {
        return $this->resolver;
    }

    /**
     * 设置解析器
     */
    public function setResolver(mixed $resolver): void
    {
        $this->resolver = $resolver;
    }

    /**
     * 获取 webonyx 执行上下文（contextValue）
     */
    public function getContext(): mixed
    {
        return $this->context;
    }

    /**
     * 设置 webonyx 执行上下文（contextValue）
     */
    public function setContext(mixed $context): void
    {
        $this->context = $context;
    }
}