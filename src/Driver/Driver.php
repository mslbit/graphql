<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Driver;

use GraphQL\Type\Schema;
use Maiscraft\GraphQL\Converter\RootFieldConverter;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\TypeRegistry;
use Maiscraft\GraphQL\TypeResolver;

/**
 * GraphQL 驱动入口
 * 组装核心服务（单例），构建 Schema
 *
 * 所有核心服务注册到容器，通过容器获取，保证单例
 */
class Driver
{
    private ContainerInterface $container;
    private ClassScanner $scanner;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
        $this->scanner = new ClassScanner();

        // 单例组装：注册核心服务到容器
        $this->container->set(TypeRegistry::class, new TypeRegistry());
        $this->container->set(TypeResolver::class, new TypeResolver($container));
        $this->container->set(PhpTypeMapper::class, new PhpTypeMapper($container));
        $this->container->set(RootFieldConverter::class, new RootFieldConverter($container));
    }

    /**
     * 构建 GraphQL Schema
     *
     * @param array $resolvers 显式解析器类名列表
     * @param array $types 显式类型类名列表
     * @param array $scanPaths 要扫描的目录路径列表
     */
    public function buildSchema(
        array $resolvers = [],
        array $types = [],
        array $scanPaths = []
    ): Schema {
        $discovered = $this->discover($scanPaths);

        $allResolvers = array_merge($resolvers, $discovered['resolvers']);
        $allExplicitTypes = array_merge($types, $discovered['types']);

        $typeResolver = $this->container->get(TypeResolver::class);
        foreach ($allExplicitTypes as $className) {
            $typeResolver->register($className);
        }

        $rootFieldConverter = $this->container->get(RootFieldConverter::class);
        $queryType = $rootFieldConverter->buildQueryType($allResolvers);
        $mutationType = $rootFieldConverter->buildMutationType($allResolvers);

        if ($queryType === null) {
            throw new \RuntimeException(
                'GraphQL schema requires a Query root type. '
                . 'Ensure at least one Resolver method has a #[Query] annotation. '
                . 'Scanned paths: ' . json_encode($scanPaths) . ', '
                . 'Explicit resolvers: ' . json_encode($resolvers)
            );
        }

        $typeRegistry = $this->container->get(TypeRegistry::class);

        return new Schema([
            'query' => $queryType,
            'mutation' => $mutationType,
            'typeLoader' => fn(string $name) => $typeRegistry->get($name),
        ]);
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

    private function discover(array $scanPaths): array
    {
        if (empty($scanPaths)) {
            return ['types' => [], 'resolvers' => []];
        }

        return $this->scanner->scanPaths($scanPaths);
    }
}
