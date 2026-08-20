<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Collector;

use GraphQL\Type\Definition\ObjectType;
use Maiscraft\GraphQL\Annotation\Mutation;
use Maiscraft\GraphQL\Annotation\Query;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Executor\FieldMiddlewarePipeline;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\Resolver\ArgResolver;
use Maiscraft\GraphQL\Resolver\InvokeBuilder;
use Maiscraft\GraphQL\Resolver\MiddlewareDecorator;
use Maiscraft\GraphQL\Resolver\ReturnTypeResolver;
use Maiscraft\GraphQL\SchemaConstants;
use ReflectionMethod;

class RootFieldCollector
{
    private ContainerInterface $container;
    private ReturnTypeResolver $returnTypeResolver;
    private ArgResolver $argResolver;
    private InvokeBuilder $invokeBuilder;
    private MiddlewareDecorator $middlewareDecorator;
    private FieldMiddlewarePipeline $fieldPipeline;
    private MetadataInspector $inspector;

    public function __construct(
        ContainerInterface $container,
        ReturnTypeResolver $returnTypeResolver,
        ArgResolver $argResolver,
        InvokeBuilder $invokeBuilder,
        MiddlewareDecorator $middlewareDecorator,
        FieldMiddlewarePipeline $fieldPipeline
    ) {
        $this->container = $container;
        $this->returnTypeResolver = $returnTypeResolver;
        $this->argResolver = $argResolver;
        $this->invokeBuilder = $invokeBuilder;
        $this->middlewareDecorator = $middlewareDecorator;
        $this->fieldPipeline = $fieldPipeline;
        $this->inspector = $container->has(MetadataInspector::class)
            ? $container->get(MetadataInspector::class)
            : new MetadataInspector();
    }

    public function collectQueryType(array $resolverClasses): ?ObjectType
    {
        $fields = $this->collectRootFields($resolverClasses, Query::class);
        if (empty($fields)) {
            return null;
        }
        return new ObjectType([
            'name' => SchemaConstants::QUERY_TYPE,
            'fields' => $fields,
        ]);
    }

    public function collectMutationType(array $resolverClasses): ?ObjectType
    {
        $fields = $this->collectRootFields($resolverClasses, Mutation::class);
        if (empty($fields)) {
            return null;
        }
        return new ObjectType([
            'name' => SchemaConstants::MUTATION_TYPE,
            'fields' => $fields,
        ]);
    }

    private function collectRootFields(array $resolverClasses, string $annotationClass): array
    {
        $fields = [];

        foreach ($resolverClasses as $resolverClass) {
            if (!class_exists($resolverClass)) {
                continue;
            }

            $reflection = new \ReflectionClass($resolverClass);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $annotation = $this->inspector->readMethodAnnotation($method, $annotationClass);
                if ($annotation === null) {
                    continue;
                }

                $fieldName = $annotation->name ?: $method->getName();
                $args = $this->argResolver->resolve($method);

                $field = [
                    'type' => $this->returnTypeResolver->resolve($method, $annotation),
                    'description' => $annotation->description,
                    'resolve' => $this->buildResolveClosure($resolverClass, $method->getName()),
                ];

                if (!empty($args)) {
                    $field['args'] = $args;
                }

                $fields[$fieldName] = $field;
            }
        }

        return $fields;
    }

    private function buildResolveClosure(string $resolverClass, string $methodName): callable
    {
        $invoke = $this->invokeBuilder->build($resolverClass, $methodName);

        return $this->middlewareDecorator->decorate(
            $invoke,
            $resolverClass,
            $methodName,
            $this->fieldPipeline
        );
    }
}
