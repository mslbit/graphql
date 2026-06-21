<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

use Maiscraft\GraphQL\Annotation\Annotation;
use GraphQL\Type\Definition\FieldArgument;
use GraphQL\Type\Definition\FieldDefinition;

/**
 * 字段执行上下文
 *
 * 包含当前正在解析的字段的所有信息
 */
class FieldExecutionContext
{
    public function __construct(
        public readonly string $parentTypeName,
        public readonly FieldDefinition $field,
        public readonly string $fieldName,
        public readonly array $args,
        public readonly mixed $source,
        public readonly array $variables,
        public readonly ?string $fieldKey = null,
        private array $annotations = []
    ) {}

    /**
     * 获取字段定义
     */
    public function getField(): FieldDefinition
    {
        return $this->field;
    }

    /**
     * 获取注解
     */
    public function getAnnotation(string $annotationClass): ?Annotation
    {
        return $this->annotations[$annotationClass] ?? null;
    }

    /**
     * 设置注解
     */
    public function setAnnotation(string $annotationClass, Annotation $annotation): void
    {
        $this->annotations[$annotationClass] = $annotation;
    }

    /**
     * 构建缓存键
     */
    public function buildCacheKey(?string $prefix = null): string
    {
        $prefix = $prefix ?? 'graphql';
        return sprintf(
            '%s:%s:%s:%s',
            $prefix,
            $this->parentTypeName,
            $this->fieldName,
            md5(json_encode($this->args))
        );
    }

    /**
     * 获取唯一标识
     */
    public function getUniqueKey(): string
    {
        return $this->fieldKey ?? sprintf('%s.%s', $this->parentTypeName, $this->fieldName);
    }
}
