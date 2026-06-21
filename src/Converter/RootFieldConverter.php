<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Annotation\Arg;
use Maiscraft\GraphQL\Annotation\Query;
use Maiscraft\GraphQL\Annotation\Mutation;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeRegistry;
use Maiscraft\GraphQL\TypeResolver;
use ReflectionMethod;

/**
 * 根字段转换器 — 注册全走 TypeResolver
 */
class RootFieldConverter
{
    use \Maiscraft\GraphQL\ReflectionHelper;

    private ContainerInterface $container;
    private MetadataInspector $inspector;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
        $this->inspector = new MetadataInspector();
    }

    /**
     * 通过容器获取 PhpTypeMapper（单例）
     */
    private function typeMapper(): PhpTypeMapper
    {
        return $this->container->get(PhpTypeMapper::class);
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

    public function buildQueryType(array $resolverClasses): ?ObjectType
    {
        $fields = $this->collectRootFields($resolverClasses, Query::class);
        if (empty($fields)) {
            return null;
        }

        return new ObjectType([
            'name' => 'Query',
            'fields' => $fields,
        ]);
    }

    public function buildMutationType(array $resolverClasses): ?ObjectType
    {
        $fields = $this->collectRootFields($resolverClasses, Mutation::class);
        if (empty($fields)) {
            return null;
        }

        return new ObjectType([
            'name' => 'Mutation',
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
                $annotation = $this->readAnnotation($method, $annotationClass);
                if ($annotation === null) {
                    continue;
                }

                $this->registerMethodTypes($method);

                $fieldName = $annotation->name ?: $method->getName();
                $args = $this->buildArgs($method);

                $field = [
                    'type' => $this->typeMapper()->mapReturnType($method->getReturnType(), $annotation),
                    'description' => $annotation->description ?? null,
                    'resolve' => $this->buildResolver($resolverClass, $method->getName()),
                ];

                if (!empty($args)) {
                    $field['args'] = $args;
                }

                $fields[$fieldName] = $field;
            }
        }

        return $fields;
    }

    private function registerMethodTypes(ReflectionMethod $method): void
    {
        $queryAnnotation = null;
        $mutationAnnotation = null;
        foreach ($method->getAttributes(Query::class) as $attr) {
            $queryAnnotation = $attr->newInstance();
            break;
        }
        foreach ($method->getAttributes(Mutation::class) as $attr) {
            $mutationAnnotation = $attr->newInstance();
            break;
        }

        $annotationType = $queryAnnotation?->type ?? $mutationAnnotation?->type ?? null;
        if ($annotationType !== null && $annotationType !== '') {
            $this->ensureRegisteredByTypeName($annotationType);
        }

        $returnType = $method->getReturnType();
        if ($returnType !== null) {
            $namedType = $this->unwrapToNamedType($returnType);
            if ($namedType !== null) {
                $this->typeResolver()->register($namedType->getName());
            }
        }

        foreach ($method->getParameters() as $param) {
            $paramType = $param->getType();
            if ($paramType !== null) {
                $namedType = $this->unwrapToNamedType($paramType);
                if ($namedType !== null && $this->typeResolver()->isRegistrable($namedType->getName())) {
                    $this->typeResolver()->register($namedType->getName(), asInput: true);
                }
            }

            $argAnnotation = null;
            foreach ($param->getAttributes(Arg::class) as $attr) {
                $argAnnotation = $attr->newInstance();
                break;
            }
            if ($argAnnotation?->type !== null && $argAnnotation->type !== '') {
                $this->ensureRegisteredByTypeName($argAnnotation->type, asInput: true);
            }
        }
    }

    private function ensureRegisteredByTypeName(string $typeString, bool $asInput = false): void
    {
        $baseName = $typeString;
        $baseName = str_replace('[]!', '', $baseName);
        $baseName = str_replace('[]', '', $baseName);
        $baseName = rtrim($baseName, '!');

        if ($this->typeResolver()->isScalar($baseName)) {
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
        }
    }

    private function buildArgs(ReflectionMethod $method): array
    {
        $args = [];

        foreach ($method->getParameters() as $parameter) {
            $argAnnotation = null;
            foreach ($parameter->getAttributes(Arg::class) as $attr) {
                $argAnnotation = $attr->newInstance();
                break;
            }

            $argName = $argAnnotation?->name ?: $parameter->getName();
            $paramType = $parameter->getType();
            $namedType = $paramType !== null ? $this->unwrapToNamedType($paramType) : null;

            if ($namedType !== null && $this->typeResolver()->isRegistrable($namedType->getName())) {
                $className = $namedType->getName();
                $kind = $this->typeResolver()->resolve($className);
                $shortName = $this->typeResolver()->getShortName($className);
                $typeName = $kind === TypeKind::ENUM ? $shortName : $shortName . 'Input';
                $gqlType = $this->typeMapper()->resolve(
                    $typeName . (!$paramType->allowsNull() ? '!' : '')
                );
            } else {
                $gqlType = $this->typeMapper()->mapParameterType($paramType, $argAnnotation);
            }

            $args[$argName] = [
                'type' => $gqlType,
                'description' => $argAnnotation?->description ?? null,
            ];

            if ($parameter->isDefaultValueAvailable()) {
                $args[$argName]['defaultValue'] = $parameter->getDefaultValue();
            }
        }

        return $args;
    }

    private function buildResolver(string $resolverClass, string $methodName): callable
    {
        $container = $this->container;

        return function ($root, $args, $context, $info) use ($resolverClass, $methodName, $container) {
            $resolver = $container->has($resolverClass)
                ? $container->get($resolverClass)
                : new $resolverClass();

            $method = new \ReflectionMethod($resolverClass, $methodName);
            $callArgs = [];
            foreach ($method->getParameters() as $param) {
                $name = $param->getName();
                $paramType = $param->getType();
                $namedType = $paramType !== null ? $this->unwrapToNamedType($paramType) : null;

                if (array_key_exists($name, $args)) {
                    $callArgs[] = $namedType !== null && $this->typeResolver()->isRegistrable($namedType->getName())
                        ? $this->resolveArgValue($namedType->getName(), $args[$name])
                        : $args[$name];
                } elseif ($param->isDefaultValueAvailable()) {
                    $callArgs[] = $param->getDefaultValue();
                } else {
                    $callArgs[] = null;
                }
            }

            return $resolver->$methodName(...$callArgs);
        };
    }

    /**
     * 根据 TypeKind 将 GraphQL 输入值转换为 PHP 值
     * ENUM → 反射获取枚举实例
     * OBJECT/INPUT_OBJECT → 反射构造对象
     */
    private function resolveArgValue(string $className, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        $kind = $this->typeResolver()->resolve($className);

        if ($kind === TypeKind::ENUM) {
            return (new \ReflectionEnum($className))->getCase($value)->getValue();
        }

        return $this->constructFromArgs($className, (array) $value);
    }

    /**
     * 用反射从 args 数组构造对象实例
     * 将 GraphQL 输入字段（snake_case）映射到构造函数参数（camelCase）
     */
    private function constructFromArgs(string $className, array $args): object
    {
        $reflection = new \ReflectionClass($className);
        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return $reflection->newInstance();
        }

        $constructorArgs = [];
        foreach ($constructor->getParameters() as $param) {
            $snakeName = $this->camelToSnake($param->getName());
            $value = $args[$snakeName] ?? $args[$param->getName()] ?? null;

            if ($value === null && $param->isDefaultValueAvailable()) {
                $constructorArgs[] = $param->getDefaultValue();
            } else {
                $paramType = $param->getType();
                $namedType = $paramType !== null ? $this->unwrapToNamedType($paramType) : null;

                if ($namedType !== null && $value !== null && $this->typeResolver()->isRegistrable($namedType->getName())) {
                    $constructorArgs[] = $this->resolveArgValue($namedType->getName(), $value);
                } else {
                    $constructorArgs[] = $value;
                }
            }
        }

        return $reflection->newInstanceArgs($constructorArgs);
    }

    private function readAnnotation(ReflectionMethod $method, string $annotationClass): ?object
    {
        foreach ($method->getAttributes($annotationClass) as $attr) {
            return $attr->newInstance();
        }
        return null;
    }
}
