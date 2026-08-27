<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Resolver;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Factory\InputObjectFactory;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\ReflectionHelper;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 调用闭包构建器 —— 构建基础 invoke 闭包
 *
 * 职责：
 * 从容器获取 Resolver 实例，映射 GraphQL args 到方法参数，调用方法并返回结果。
 * 这是 resolve 闭包构建链的第一步，后续可被 MiddlewareDecorator 包装。
 *
 * 架构中的位置：
 * - 位于 Resolver 目录，由 RootFieldCollector 调用
 * - 从原 RootFieldConverter::buildResolver() 第 1 步迁移而来
 *
 * @see \Maiscraft\GraphQL\Resolver\MiddlewareDecorator 中间件装饰器
 * @see \Maiscraft\GraphQL\Factory\InputObjectFactory Input 对象工厂
 */
class InvokeBuilder
{
    use ReflectionHelper;

    /** DI 容器，用于获取 Resolver 实例和 TypeResolver 单例 */
    private ContainerInterface $container;
    private InputObjectFactory $inputObjectFactory;
    private MetadataInspector $inspector;

    public function __construct(ContainerInterface $container, InputObjectFactory $inputObjectFactory)
    {
        $this->container = $container;
        $this->inputObjectFactory = $inputObjectFactory;
        $this->inspector = $container->has(MetadataInspector::class)
            ? $container->get(MetadataInspector::class)
            : new MetadataInspector();
    }

    /**
     * 通过容器获取 TypeResolver（单例）
     *
     * @return TypeResolver 类型解析器
     */
    private function typeResolver(): TypeResolver
    {
        return $this->container->get(TypeResolver::class);
    }

    /**
     * 构建基础 invoke 闭包 —— 从容器获取 Resolver 实例，映射参数，调用方法
     *
     * 构建过程：
     * 1. 从容器获取 Resolver 实例（容器无注册时直接 new）
     * 2. 遍历方法参数，将 GraphQL $args 映射到方法参数
     * 3. 参数类型是可注册的自定义类型时，通过 InputObjectFactory 构造对象
     * 4. 调用 `$resolver->$methodName(...$callArgs)` 并返回结果
     *
     * @param string $resolverClass Resolver 类名
     * @param string $methodName 方法名
     * @return callable GraphQL resolve 函数 ($root, $args, $context, $info) => mixed
     */
    public function build(string $resolverClass, string $methodName): callable
    {
        $container = $this->container;
        $typeResolver = $this->typeResolver();
        $inputObjectFactory = $this->inputObjectFactory;
        $invokeBuilder = $this;
        $method = new \ReflectionMethod($resolverClass, $methodName);
        $params = $method->getParameters();

        return function ($root, $args, $context, $info) use (
            $resolverClass,
            $methodName,
            $container,
            $typeResolver,
            $inputObjectFactory,
            $invokeBuilder,
            $method,
            $params
        ) {
            $resolver = $container->has($resolverClass)
                ? $container->get($resolverClass)
                : new $resolverClass();

            $callArgs = [];

            foreach ($params as $param) {
                $argAnnotation = $this->inspector->readParameterArgAnnotation($param);
                $argName = $argAnnotation?->name ?: $param->getName();
                $paramType = $param->getType();
                $namedType = $paramType !== null ? $invokeBuilder->unwrapToNamedType($paramType) : null;

                if (!array_key_exists($argName, $args) && $namedType !== null && !$namedType->isBuiltin()) {
                    $typeName = $namedType->getName();
                    if ($container->has($typeName)) {
                        $callArgs[] = $container->get($typeName);
                        continue;
                    }
                }

                if (array_key_exists($argName, $args)) {
                    if ($namedType !== null && $typeResolver->isRegistrable($namedType->getName())) {
                        $callArgs[] = $inputObjectFactory->create($namedType->getName(), $args[$argName]);
                    } else {
                        $callArgs[] = $args[$argName];
                    }
                } elseif ($param->isDefaultValueAvailable()) {
                    $callArgs[] = $param->getDefaultValue();
                } else {
                    $callArgs[] = null;
                }
            }

            return $resolver->$methodName(...$callArgs);
        };
    }
}