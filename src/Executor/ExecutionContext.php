<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

use GraphQL\Type\Schema;
use Maiscraft\GraphQL\Annotation\Annotation;
use Maiscraft\GraphQL\Contract\GuardInterface;

/**
 * 执行上下文
 * 
 * 包含 GraphQL 查询执行所需的所有信息
 */
class ExecutionContext
{
    private string $query;
    private array $variables;
    private ?string $operationName;
    private Schema $schema;
    private string $fieldName;
    private array $args;
    private ?string $clientId;
    private array $annotations = [];
    private ?GuardInterface $guard = null;
    private $resolver = null;

    public function __construct(
        string $query,
        array $variables = [],
        ?string $operationName = null,
        ?Schema $schema = null,
        ?string $fieldName = null,
        array $args = [],
        ?string $clientId = null
    ) {
        $this->query = $query;
        $this->variables = $variables;
        $this->operationName = $operationName;
        $this->schema = $schema;
        $this->fieldName = $fieldName ?? '';
        $this->args = $args;
        $this->clientId = $clientId;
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
}