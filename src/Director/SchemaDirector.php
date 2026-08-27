<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Director;

use GraphQL\Type\Definition\CustomScalarType;
use GraphQL\Type\Schema;
use Maiscraft\GraphQL\Collector\ResolverCollector;
use Maiscraft\GraphQL\Collector\RootFieldCollector;
use Maiscraft\GraphQL\Collector\TypeCollector;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Directive\GraphQLDirectives;
use Maiscraft\GraphQL\Driver\ClassScanner;
use Maiscraft\GraphQL\Executor\FieldMiddlewarePipeline;
use Maiscraft\GraphQL\Factory\InputObjectFactory;
use Maiscraft\GraphQL\Resolver\ArgResolver;
use Maiscraft\GraphQL\Resolver\InvokeBuilder;
use Maiscraft\GraphQL\Resolver\MiddlewareDecorator;
use Maiscraft\GraphQL\Resolver\ReturnTypeResolver;
use Maiscraft\GraphQL\SchemaConstants;
use Maiscraft\GraphQL\TypeRegistry;

class SchemaDirector
{
    private ContainerInterface $container;
    private ClassScanner $scanner;
    private FieldMiddlewarePipeline $fieldPipeline;

    public function __construct(
        ContainerInterface $container,
        ClassScanner $scanner,
        FieldMiddlewarePipeline $fieldPipeline
    ) {
        $this->container = $container;
        $this->scanner = $scanner;
        $this->fieldPipeline = $fieldPipeline;
    }

    public function build(array $scanPaths): Schema
    {
        $typeRegistry = $this->container->get(TypeRegistry::class);

        $typeCollector = new TypeCollector($this->container, $this->scanner);
        $resolverCollector = new ResolverCollector($this->container, $this->scanner);

        $typeCollector->collect($scanPaths);

        $allResolvers = $resolverCollector->collect($scanPaths);

        $returnTypeResolver = new ReturnTypeResolver($this->container);
        $argResolver = new ArgResolver($this->container, $returnTypeResolver);
        $inputObjectFactory = new InputObjectFactory($this->container);
        $invokeBuilder = new InvokeBuilder($this->container, $inputObjectFactory);
        $middlewareDecorator = new MiddlewareDecorator();

        $rootFieldCollector = new RootFieldCollector(
            $this->container,
            $returnTypeResolver,
            $argResolver,
            $invokeBuilder,
            $middlewareDecorator,
            $this->fieldPipeline
        );

        $queryType = $rootFieldCollector->collectQueryType($allResolvers);
        $mutationType = $rootFieldCollector->collectMutationType($allResolvers);

        if ($queryType === null) {
            throw new \RuntimeException(
                'GraphQL schema requires a Query root type. '
                . 'Ensure at least one Resolver method has a #[Query] annotation. '
                . 'Scanned paths: ' . json_encode($scanPaths)
            );
        }

        $typeRegistry->set(SchemaConstants::QUERY_TYPE, static fn() => $queryType);
        if ($mutationType !== null) {
            $typeRegistry->set(SchemaConstants::MUTATION_TYPE, static fn() => $mutationType);
        }

        $scalarOverrides = [];
        $idType = $typeRegistry->get('ID');
        if ($idType instanceof CustomScalarType) {
            $scalarOverrides['ID'] = $idType;
        }

        return new Schema([
            'query' => fn() => $typeRegistry->get(SchemaConstants::QUERY_TYPE),
            'mutation' => $mutationType !== null ? fn() => $typeRegistry->get(SchemaConstants::MUTATION_TYPE) : null,
            'typeLoader' => fn(string $name) => $typeRegistry->get($name),
            'directives' => GraphQLDirectives::all(),
            'scalarOverrides' => $scalarOverrides,
        ]);
    }
}
