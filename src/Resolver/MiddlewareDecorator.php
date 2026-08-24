<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Resolver;

use Maiscraft\GraphQL\Annotation\Annotation;
use Maiscraft\GraphQL\Annotation\Arg;
use Maiscraft\GraphQL\Annotation\AuthManager;
use Maiscraft\GraphQL\Annotation\Cache;
use Maiscraft\GraphQL\Annotation\Guard;
use Maiscraft\GraphQL\Annotation\Mutation;
use Maiscraft\GraphQL\Annotation\Permission;
use Maiscraft\GraphQL\Annotation\Query;
use Maiscraft\GraphQL\Contract\AuthResolverInterface;
use Maiscraft\GraphQL\Executor\FieldExecutionContext;
use Maiscraft\GraphQL\Executor\FieldMiddlewarePipeline;

/**
 * 中间件装饰器 —— 包装 invoke 闭包通过 FieldMiddlewarePipeline 执行
 *
 * 职责：
 * 如果方法有字段级注解（Guard/Permission/Cache 等），包装 invoke 闭包，
 * 创建 FieldExecutionContext 并通过 FieldMiddlewarePipeline 执行中间件链。
 *
 * 注解收集规则：
 * - #[Guard]：方法级优先于类级，方法级覆盖类级（不合并）
 * - #[Permission]：类级 + 方法级 permissions 取并集
 * - 其他注解通用扫描
 *
 * @see \Maiscraft\GraphQL\Executor\FieldMiddlewarePipeline 字段级中间件管道
 * @see \Maiscraft\GraphQL\Executor\FieldExecutionContext 字段执行上下文
 */
class MiddlewareDecorator
{
    public function decorate(
        callable $invoke,
        string $resolverClass,
        string $methodName,
        FieldMiddlewarePipeline $fieldPipeline
    ): callable {
        $fieldAnnotations = $this->resolveFieldAnnotations($resolverClass, $methodName);

        if ($fieldAnnotations === []) {
            return $invoke;
        }

        return function ($root, $args, $context, $info) use ($invoke, $fieldPipeline, $fieldAnnotations, $resolverClass) {
            $ctx = new FieldExecutionContext(
                parentTypeName: $info->parentType->name ?? 'Query',
                field: $info->fieldDefinition,
                fieldName: $info->fieldName,
                args: $args,
                source: $root,
                variables: $info->variableValues ?? [],
                context: $context,
                resolverClass: $resolverClass
            );

            foreach ($fieldAnnotations as $annotationClass => $annotation) {
                $ctx->setAnnotation($annotationClass, $annotation);
            }

            return $fieldPipeline->execute($ctx, function () use ($invoke, $root, $args, $context, $info) {
                return $invoke($root, $args, $context, $info);
            });
        };
    }

    /**
     * 解析字段级注解
     *
     * Guard 注解：方法级覆盖类级（只保留一个 Guard 实例）
     * Permission 注解：类级 + 方法级 permissions 取并集
     * 其他注解通用扫描
     */
    private function resolveFieldAnnotations(string $resolverClass, string $methodName): array
    {
        $annotations = [];
        $reflMethod = new \ReflectionMethod($resolverClass, $methodName);
        $reflClass = new \ReflectionClass($resolverClass);

        $classGuard = null;
        foreach ($reflClass->getAttributes(Guard::class) as $attr) {
            $classGuard = $attr->newInstance();
            break;
        }

        $methodGuard = null;
        foreach ($reflMethod->getAttributes(Guard::class) as $attr) {
            $methodGuard = $attr->newInstance();
            break;
        }

        $finalGuard = $methodGuard ?? $classGuard;
        if ($finalGuard === null && is_subclass_of($resolverClass, AuthResolverInterface::class)) {
            $finalGuard = new Guard();
        }
        if ($finalGuard !== null) {
            $annotations[Guard::class] = $finalGuard;
        }

        foreach ($reflClass->getAttributes(AuthManager::class) as $attr) {
            $annotations[AuthManager::class] = $attr->newInstance();
            break;
        }

        $classPermissions = [];
        $classPolicy = null;
        $hasClassPermission = false;
        foreach ($reflClass->getAttributes(Permission::class) as $attr) {
            $p = $attr->newInstance();
            $classPermissions = array_merge($classPermissions, $p->args);
            $classPolicy = $p->policy;
            $hasClassPermission = true;
            break;
        }

        $methodPermissions = [];
        $methodPolicy = null;
        $hasMethodPermission = false;
        foreach ($reflMethod->getAttributes(Permission::class) as $attr) {
            $p = $attr->newInstance();
            $methodPermissions = array_merge($methodPermissions, $p->args);
            $methodPolicy = $p->policy;
            $hasMethodPermission = true;
            break;
        }

        if ($hasClassPermission || $hasMethodPermission) {
            $merged = array_values(array_unique(array_merge($classPermissions, $methodPermissions)));
            $policy = $methodPolicy ?? $classPolicy;
            $annotations[Permission::class] = new Permission($merged, $policy);
        }

        $structural = [Query::class, Mutation::class, Arg::class, Guard::class, Permission::class, AuthManager::class];
        foreach ($reflMethod->getAttributes() as $attr) {
            $attrClass = $attr->getName();
            if (in_array($attrClass, $structural, true)) {
                continue;
            }
            if (!class_exists($attrClass)) {
                continue;
            }
            if (!is_subclass_of($attrClass, Annotation::class)) {
                continue;
            }
            $annotations[$attrClass] = $attr->newInstance();
        }

        return $annotations;
    }
}
