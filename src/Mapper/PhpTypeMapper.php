<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Mapper;

use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\TypeRegistry;
use Maiscraft\GraphQL\TypeResolver;

/**
 * PHP → GraphQL 类型映射器 — 注册全走 TypeResolver
 */
class PhpTypeMapper
{
    use \Maiscraft\GraphQL\ReflectionHelper;

    private ContainerInterface $container;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    /**
     * 通过容器获取 TypeResolver（单例）
     */
    private function typeResolver(): TypeResolver
    {
        return $this->container->get(TypeResolver::class);
    }

    /**
     * 通过容器获取 TypeRegistry（单例）
     */
    private function typeRegistry(): TypeRegistry
    {
        return $this->container->get(TypeRegistry::class);
    }

    public function mapReturnType(?\ReflectionType $reflectionType, ?object $fieldAnnotation = null): Type
    {
        $annotationType = $fieldAnnotation->type ?? null;

        if ($reflectionType === null) {
            if ($annotationType !== null && $annotationType !== '') {
                return $this->resolve($annotationType);
            }
            return Type::string();
        }

        $namedType = $this->unwrapToNamedType($reflectionType);
        if ($namedType === null) {
            return Type::string();
        }

        $phpType = $namedType->getName();
        $phpNonNull = !$reflectionType->allowsNull();

        if ($annotationType !== null && $annotationType !== '') {
            return $this->resolveWithAnnotation($phpType, $phpNonNull, $annotationType);
        }

        if ($phpType === 'array') {
            return $this->resolve($phpNonNull ? 'String[]!' : 'String[]');
        }

        $mapped = $this->phpScalarToGraphQL($phpType);
        if ($mapped !== null) {
            return $this->resolve($mapped . ($phpNonNull ? '!' : ''));
        }

        $shortName = $this->typeResolver()->getShortName($phpType);
        $this->typeResolver()->register($phpType);
        return $this->resolve($shortName . ($phpNonNull ? '!' : ''));
    }

    public function mapParameterType(?\ReflectionType $reflectionType, ?object $argAnnotation = null): Type
    {
        return $this->mapReturnType($reflectionType, $argAnnotation);
    }

    public function resolve(string $typeString): Type
    {
        $parsed = $this->parseTypeString($typeString);
        $type = $this->resolveBaseType($parsed['baseName']);

        if ($parsed['isList']) {
            if ($parsed['elementNonNull']) {
                $type = Type::nonNull($type);
            }
            $type = Type::listOf($type);
            if ($parsed['listNonNull']) {
                $type = Type::nonNull($type);
            }
        } elseif ($parsed['elementNonNull']) {
            $type = Type::nonNull($type);
        }

        return $type;
    }

    private function resolveWithAnnotation(string $phpType, bool $phpNonNull, string $annotationType): Type
    {
        $parsed = $this->parseTypeString($annotationType);

        if ($parsed['isList']) {
            $this->ensureRegistered($parsed['baseName']);
            $listNonNull = $phpNonNull || $parsed['listNonNull'];
            return $this->resolve(
                $parsed['baseName']
                . ($parsed['elementNonNull'] ? '!' : '')
                . '[]'
                . ($listNonNull ? '!' : '')
            );
        }

        $this->ensureRegistered($parsed['baseName']);
        $elementNonNull = $phpNonNull || $parsed['elementNonNull'];
        return $this->resolve(
            $parsed['baseName'] . ($elementNonNull ? '!' : '')
        );
    }

    private function ensureRegistered(string $typeNameOrClass): void
    {
        if ($this->typeResolver()->isScalar($typeNameOrClass)) {
            return;
        }

        $shortName = $this->typeResolver()->getShortName($typeNameOrClass);
        if ($this->typeRegistry()->has($shortName)) {
            return;
        }

        $mappedClass = $this->typeRegistry()->getClassName($typeNameOrClass);
        if ($mappedClass !== null) {
            $this->typeResolver()->register($mappedClass);
            return;
        }

        if ($this->typeResolver()->isRegistrable($typeNameOrClass)) {
            $this->typeResolver()->register($typeNameOrClass);
        }
    }

    private function parseTypeString(string $typeString): array
    {
        $result = [
            'baseName' => $typeString,
            'elementNonNull' => false,
            'isList' => false,
            'listNonNull' => false,
        ];

        if (str_contains($typeString, '[]')) {
            $result['isList'] = true;
            $result['listNonNull'] = str_ends_with($typeString, '[]!');
            $result['elementNonNull'] = str_contains($typeString, '![]');

            $baseName = $typeString;
            $baseName = str_replace('[]!', '', $baseName);
            $baseName = str_replace('[]', '', $baseName);
            $baseName = rtrim($baseName, '!');
            $result['baseName'] = $baseName;
        } elseif (str_ends_with($typeString, '!')) {
            $result['elementNonNull'] = true;
            $result['baseName'] = rtrim($typeString, '!');
        }

        return $result;
    }

    private function resolveBaseType(string $typeName): Type
    {
        $lowerName = strtolower($typeName);
        $scalar = match ($lowerName) {
            'string' => Type::string(),
            'int' => Type::int(),
            'float' => Type::float(),
            'boolean' => Type::boolean(),
            'id' => Type::id(),
            'json' => $this->typeRegistry()->get('JSON') ?? Type::string(),
            default => null,
        };

        if ($scalar !== null) {
            return $scalar;
        }

        $fromRegistry = $this->typeRegistry()->get($typeName);
        if ($fromRegistry !== null) {
            return $fromRegistry;
        }

        $className = $this->typeRegistry()->getClassName($typeName);
        if ($className !== null && $this->typeResolver()->isRegistrable($className)) {
            $this->typeResolver()->register($className);
            $fromRegistry = $this->typeRegistry()->get($typeName);
            if ($fromRegistry !== null) {
                return $fromRegistry;
            }
        }

        if ($this->typeResolver()->isRegistrable($typeName)) {
            $this->typeResolver()->register($typeName);
            $fromRegistry = $this->typeRegistry()->get($typeName);
            if ($fromRegistry !== null) {
                return $fromRegistry;
            }
        }

        return Type::string();
    }

    private function phpScalarToGraphQL(string $phpType): ?string
    {
        return match ($phpType) {
            'string' => 'String',
            'int' => 'Int',
            'float' => 'Float',
            'bool' => 'Boolean',
            default => null,
        };
    }
}
