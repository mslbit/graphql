<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Driver;

use GraphQL\Type\Schema;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Executor\FieldMiddlewarePipeline;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeRegistry;
use Maiscraft\GraphQL\TypeResolver;
use Maiscraft\GraphQL\Director\SchemaDirector;

class Driver
{
    private ContainerInterface $container;
    private ClassScanner $scanner;
    private FieldMiddlewarePipeline $fieldPipeline;

    public function __construct(
        ContainerInterface $container,
        FieldMiddlewarePipeline $fieldPipeline
    ) {
        $this->container = $container;
        $this->container->set(TypeRegistry::class, new TypeRegistry($container));
        $this->container->set(TypeResolver::class, new TypeResolver($container));
        $this->container->set(PhpTypeMapper::class, new PhpTypeMapper($container));
        $this->container->set(MetadataInspector::class, new MetadataInspector());
        $this->scanner = new ClassScanner($container);
        $this->fieldPipeline = $fieldPipeline;
    }

    public function buildSchema(array $scanPaths = []): Schema
    {
        $director = new SchemaDirector(
            $this->container,
            $this->scanner,
            $this->fieldPipeline
        );

        return $director->build($scanPaths);
    }

    public function getTypeRegistry(): TypeRegistry
    {
        return $this->container->get(TypeRegistry::class);
    }

    public function getTypeResolver(): TypeResolver
    {
        return $this->container->get(TypeResolver::class);
    }

    public function getMapper(): PhpTypeMapper
    {
        return $this->container->get(PhpTypeMapper::class);
    }

    public function getScanner(): ClassScanner
    {
        return $this->scanner;
    }
}
