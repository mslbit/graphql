<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

/**
 * 所有 GraphQL 注解的基类
 *
 * FieldExecutionContext::setAnnotation / getAnnotation 以本类型作为约束，
 * 因此所有可被收集进字段执行上下文的注解（如 Guard、Query、Mutation 等）
 * 都应继承本类。
 */
class Annotation
{
}
