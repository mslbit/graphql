<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Executor;

use Maiscraft\GraphQL\Annotation\Annotation;
use Maiscraft\GraphQL\Annotation\Cache;
use GraphQL\Type\Definition\FieldDefinition;

/**
 * 字段级执行上下文 —— 包含当前正在解析的字段的所有信息
 *
 * 在 RootFieldCollector::buildResolveClosure() 中创建，传递给字段级中间件管道。
 * 每个字段解析时都会创建一个新的实例。
 *
 * 字段中间件通过此上下文：
 * - 读取字段注解（`getAnnotation()`）来决定是否执行
 * - 读取字段参数、源对象、执行上下文
 * - 构建缓存键（`buildCacheKey()`），支持身份差异隔离
 *
 * @see \Maiscraft\GraphQL\Collector\RootFieldCollector 创建此上下文的收集器
 * @see \Maiscraft\GraphQL\Executor\FieldMiddlewarePipeline 消费此上下文的管道
 */
class FieldExecutionContext
{
    /**
     * @param string $parentTypeName 父类型名（如 "Query"、"User"）
     * @param FieldDefinition $field 字段定义
     * @param string $fieldName 字段名
     * @param array $args 字段参数
     * @param mixed $source 源对象（父字段的返回值）
     * @param array $variables 查询变量
     * @param mixed $context webonyx 执行上下文（contextValue），携带认证信息
     * @param string|null $fieldKey 字段唯一标识
     * @param array $annotations 字段级注解集合
     */
    public function __construct(
        public readonly string $parentTypeName,
        public readonly FieldDefinition $field,
        public readonly string $fieldName,
        public readonly array $args,
        public readonly mixed $source,
        public readonly array $variables,
        public readonly mixed $context = null,
        public readonly ?string $fieldKey = null,
        private array $annotations = [],
        public readonly ?string $resolverClass = null
    ) {}

    /**
     * 获取字段定义
     */
    public function getField(): FieldDefinition
    {
        return $this->field;
    }

    /**
     * 获取指定类型的注解
     *
     * @param string $annotationClass 注解类名
     * @return Annotation|null 注解实例或 null
     */
    public function getAnnotation(string $annotationClass): ?Annotation
    {
        return $this->annotations[$annotationClass] ?? null;
    }

    /**
     * 设置注解 —— 将注解实例存入上下文
     */
    public function setAnnotation(string $annotationClass, Annotation $annotation): void
    {
        $this->annotations[$annotationClass] = $annotation;
    }

    /**
     * 构建缓存键 —— 用于字段级缓存，支持身份差异隔离
     *
     * 基础格式：`{prefix}:{parentTypeName}:{fieldName}:{sourceId}:{md5(args)}`
     *
     * 身份差异后缀（由 #[Cache] 注解参数控制）：
     * - guard=true:  追加 `:auth`（已登录）或 `:guest`（未登录）
     * - userId=true: 追加 `:uid:{userId}`
     * - abilities:   追加 `:perm:{ability1},{ability2}`
     *
     * 身份信息从 context 中提取（与 Executor::extractClientId() 同源）：
     * - context 是对象且有 getId() → 用返回值
     * - context 是对象且有 public $id → 用属性值
     * - context 是数组且有 'id'/'auth_user_id'/'user_id' 键 → 用键值
     *
     * @param string|null $prefix 缓存键前缀（null 时用 "graphql"）
     * @param Cache|null $cacheAnnotation Cache 注解实例（提供身份差异参数）
     * @return string 缓存键
     */
    public function buildCacheKey(?string $prefix = null, ?Cache $cacheAnnotation = null): string
    {
        $prefix = $prefix ?? 'graphql';
        $key = sprintf(
            '%s:%s:%s:%s:%s',
            $prefix,
            $this->parentTypeName,
            $this->fieldName,
            $this->extractSourceId(),
            md5(json_encode($this->args))
        );

        if ($cacheAnnotation !== null) {
            $key .= $this->buildIdentitySuffix($cacheAnnotation);
        }

        return $key;
    }

    /**
     * 构建身份差异后缀
     *
     * 根据 #[Cache] 注解的 guard/userId/abilities 参数，
     * 从 context 提取身份信息并生成后缀字符串
     *
     * @param Cache $cache Cache 注解实例
     * @return string 身份后缀（如 ':auth'、':uid:123'、':perm:order:view'）
     */
    private function buildIdentitySuffix(Cache $cache): string
    {
        $suffix = '';
        $userId = $this->extractUserId();

        // 按登录状态区分
        if ($cache->guard) {
            $suffix .= $userId !== null ? ':auth' : ':guest';
        }

        // 按用户 ID 区分
        if ($cache->userId && $userId !== null) {
            $suffix .= ':uid:' . $userId;
        }

        // 按权限区分
        if (!empty($cache->abilities)) {
            $suffix .= ':perm:' . implode(',', $cache->abilities);
        }

        return $suffix;
    }

    /**
     * 从 context 提取用户 ID
     *
     * 与 Executor::extractClientId() 同源逻辑
     *
     * @return string|null 用户 ID 或 null（未登录）
     */
    private function extractUserId(): ?string
    {
        $context = $this->context;

        if ($context === null) {
            return null;
        }

        if (is_object($context)) {
            if (method_exists($context, 'getId')) {
                $id = $context->getId();
                return $id !== null ? (string) $id : null;
            }
            if (property_exists($context, 'id')) {
                return $context->id !== null ? (string) $context->id : null;
            }
        }

        if (is_array($context)) {
            foreach (['id', 'auth_user_id', 'user_id'] as $key) {
                if (isset($context[$key]) && $context[$key] !== '' && $context[$key] !== null) {
                    return (string) $context[$key];
                }
            }
        }

        return null;
    }

    /**
     * 从 source（父对象）提取唯一标识，用于缓存键隔离
     */
    private function extractSourceId(): string
    {
        $source = $this->source;

        if ($source === null) {
            return 'root';
        }

        if (is_object($source)) {
            if (method_exists($source, 'getId')) {
                return (string) $source->getId();
            }
            if (property_exists($source, 'id')) {
                return (string) $source->id;
            }
            return md5(serialize($source));
        }

        if (is_array($source) && isset($source['id'])) {
            return (string) $source['id'];
        }

        return md5(serialize($source));
    }

    /**
     * 获取字段唯一标识
     */
    public function getUniqueKey(): string
    {
        return $this->fieldKey ?? sprintf('%s.%s', $this->parentTypeName, $this->fieldName);
    }
}
