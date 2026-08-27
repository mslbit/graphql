<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Service;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\Pagination\ConnectionBuilder;
use Maiscraft\GraphQL\Pagination\PaginationConstants;
use Maiscraft\GraphQL\Pagination\PaginationType;
use Maiscraft\GraphQL\Pagination\SimplePaginationType;
use Maiscraft\GraphQL\ReflectionHelper;
use Maiscraft\GraphQL\TypeRegistry;
use Maiscraft\GraphQL\TypeResolver;

class TypeRegistrationService
{
    use ReflectionHelper;

    private ContainerInterface $container;
    private MetadataInspector $inspector;

    public function __construct(ContainerInterface $container, MetadataInspector $inspector)
    {
        $this->container = $container;
        $this->inspector = $inspector;
    }

    private function typeResolver(): TypeResolver
    {
        return $this->container->get(TypeResolver::class);
    }

    private function typeRegistry(): TypeRegistry
    {
        return $this->container->get(TypeRegistry::class);
    }

    public function ensureRegisteredByTypeName(string $typeString, bool $asInput = false): void
    {
        if (preg_match('/^Pagination<(\w+)>$/', $typeString, $m)) {
            $nodeTypeName = $m[1];
            $paginationTypeName = $nodeTypeName . PaginationConstants::SUFFIX;
            $this->registerPaginationTypeIfNeeded($paginationTypeName);
            return;
        }

        if (preg_match('/^SimplePagination<(\w+)>$/', $typeString, $m)) {
            $this->registerSimplePaginationType($m[1]);
            return;
        }

        if (preg_match('/^CursorPagination<(\w+)>$/', $typeString, $m)) {
            $this->registerCursorPaginationType($m[1]);
            return;
        }

        $baseName = $this->extractBaseTypeName($typeString);

        if ($this->typeResolver()->isScalar($baseName)) {
            return;
        }

        if ($this->registerPaginationTypeIfNeeded($baseName)) {
            return;
        }

        $className = $this->typeRegistry()->getClassName($baseName);
        if ($className !== null) {
            if ($this->inspector->isHiddenClass($className)) {
                return;
            }
            $this->typeResolver()->register($className, asInput: $asInput);
            return;
        }

        if ($this->typeResolver()->isRegistrable($baseName)) {
            if ($this->inspector->isHiddenClass($baseName)) {
                return;
            }
            $this->typeResolver()->register($baseName, asInput: $asInput);
            return;
        }

        if ($asInput && str_ends_with($baseName, 'Input')) {
            $entityName = substr($baseName, 0, -5);
            $className = $this->typeRegistry()->getClassName($entityName);
            if ($className !== null) {
                if ($this->inspector->isHiddenClass($className)) {
                    return;
                }
                $this->typeResolver()->register($className, asInput: true);
                return;
            }
            if ($this->typeResolver()->isRegistrable($entityName)) {
                if ($this->inspector->isHiddenClass($entityName)) {
                    return;
                }
                $this->typeResolver()->register($entityName, asInput: true);
            }
        }
    }

    public function registerPaginationTypeIfNeeded(string $typeName): bool
    {
        if (!str_ends_with($typeName, PaginationConstants::SUFFIX)) {
            return false;
        }

        $nodeTypeName = substr($typeName, 0, -strlen(PaginationConstants::SUFFIX));
        if (empty($nodeTypeName) || $this->typeResolver()->isScalar($nodeTypeName)) {
            return false;
        }

        $nodeClassName = $this->typeRegistry()->getClassName($nodeTypeName);
        if ($nodeClassName !== null) {
            $this->typeResolver()->register($nodeClassName);
        } elseif ($this->typeResolver()->isRegistrable($nodeTypeName)) {
            $this->typeResolver()->register($nodeTypeName);
            $nodeClassName = $nodeTypeName;
        }

        $nodeType = $this->typeRegistry()->get($nodeTypeName);
        if ($nodeType === null) {
            return false;
        }

        $paginationType = PaginationType::type($nodeTypeName, $nodeType);
        $this->typeRegistry()->set($typeName, static fn() => $paginationType);

        return true;
    }

    public function registerSimplePaginationType(string $nodeTypeName): void
    {
        $typeName = $nodeTypeName . 'SimplePagination';
        if ($this->typeRegistry()->has($typeName)) {
            return;
        }

        $nodeClassName = $this->typeRegistry()->getClassName($nodeTypeName);
        if ($nodeClassName !== null) {
            $this->typeResolver()->register($nodeClassName);
        } elseif ($this->typeResolver()->isRegistrable($nodeTypeName)) {
            $this->typeResolver()->register($nodeTypeName);
        }

        $nodeType = $this->typeRegistry()->get($nodeTypeName);
        if ($nodeType === null) {
            return;
        }

        $paginationType = SimplePaginationType::type($nodeTypeName, $nodeType);
        $this->typeRegistry()->set($typeName, static fn() => $paginationType);
    }

    public function registerCursorPaginationType(string $nodeTypeName): void
    {
        $typeName = $nodeTypeName . 'Connection';
        if ($this->typeRegistry()->has($typeName)) {
            return;
        }

        $nodeClassName = $this->typeRegistry()->getClassName($nodeTypeName);
        if ($nodeClassName !== null) {
            $this->typeResolver()->register($nodeClassName);
        } elseif ($this->typeResolver()->isRegistrable($nodeTypeName)) {
            $this->typeResolver()->register($nodeTypeName);
        }

        $nodeType = $this->typeRegistry()->get($nodeTypeName);
        if ($nodeType === null) {
            return;
        }

        $connectionType = ConnectionBuilder::type($nodeTypeName, $nodeType);
        $this->typeRegistry()->set($typeName, static fn() => $connectionType);
    }
}