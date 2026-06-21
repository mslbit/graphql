<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Annotation\Field;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 对象类型转换器 — 纯转换，注册全走 TypeResolver
 */
class ObjectTypeConverter implements TypeConverterInterface
{
    use \Maiscraft\GraphQL\ReflectionHelper;

    private MetadataInspector $inspector;

    public function __construct()
    {
        $this->inspector = new MetadataInspector();
    }

    public function supports(TypeKind $kind): bool
    {
        return $kind === TypeKind::OBJECT;
    }

    public function convert(string $className, TypeResolver $typeResolver): Type
    {
        $reflection = new \ReflectionClass($className);
        $annotation = $this->inspector->readTypeAnnotation($reflection);

        if ($annotation?->hidden) {
            throw new \RuntimeException(
                sprintf('Cannot generate ObjectType for hidden class %s', $className)
            );
        }

        $typeName = ($annotation?->name) ?: $reflection->getShortName();

        return new ObjectType([
            'name' => $typeName,
            'description' => $annotation?->description,
            'fields' => fn() => $this->collectOutputFields($className, $typeResolver),
        ]);
    }

    private function collectOutputFields(string $className, TypeResolver $typeResolver): array
    {
        $fields = [];
        $reflection = new \ReflectionClass($className);
        $typeMapper = $typeResolver->getContainer()->get(PhpTypeMapper::class);

        foreach ($this->getConstructorParams($reflection) as $param) {
            $fieldAnnotation = $this->inspector->readParamFieldAnnotation($param);
            if ($fieldAnnotation?->hidden) {
                continue;
            }

            $fieldName = $this->camelToSnake($param->getName());
            $fields[$fieldName] = [
                'type' => $this->mapOutputFieldType($param->getType(), $fieldAnnotation, $typeMapper, $typeResolver),
                'description' => $fieldAnnotation?->description,
            ];
        }

        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $methodName = $method->getName();
            if (str_starts_with($methodName, '__')) {
                continue;
            }

            if ($this->inspector->isHiddenMethod($method)) {
                continue;
            }

            $fieldName = $this->getterToFieldName($methodName);
            if ($fieldName === null || isset($fields[$fieldName])) {
                continue;
            }

            $fieldAnnotation = $this->inspector->readFieldAnnotation($method);
            $fields[$fieldName] = [
                'type' => $this->mapOutputFieldType($method->getReturnType(), $fieldAnnotation, $typeMapper, $typeResolver),
                'description' => $fieldAnnotation?->description,
            ];
        }

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $fieldName = $this->camelToSnake($property->getName());
            if (isset($fields[$fieldName])) {
                continue;
            }

            if ($this->inspector->isHiddenProperty($property)) {
                continue;
            }

            $fieldAnnotation = $this->inspector->readFieldAnnotation($property);
            if ($fieldAnnotation === null) {
                continue;
            }

            $fields[$fieldName] = [
                'type' => $this->mapOutputFieldType($property->getType(), $fieldAnnotation, $typeMapper, $typeResolver),
                'description' => $fieldAnnotation?->description,
            ];
        }

        return $fields;
    }

    private function mapOutputFieldType(?\ReflectionType $refType, ?Field $fieldAnnotation, PhpTypeMapper $typeMapper, TypeResolver $typeResolver): Type
    {
        $namedType = $refType !== null ? $this->unwrapToNamedType($refType) : null;

        if ($namedType !== null && $typeResolver->isRegistrable($namedType->getName())) {
            $innerClassName = $namedType->getName();
            $shortName = $typeResolver->getShortName($innerClassName);
            $nonNull = !$refType->allowsNull();

            $typeResolver->register($innerClassName, asInput: false);

            return $typeMapper->resolve($shortName . ($nonNull ? '!' : ''));
        }

        return $typeMapper->mapReturnType($refType, $fieldAnnotation);
    }

    private function getterToFieldName(string $methodName): ?string
    {
        if (str_starts_with($methodName, 'get')) {
            $name = substr($methodName, 3);
            if ($name === '') {
                return null;
            }
            return $this->camelToSnake(lcfirst($name));
        }

        if (str_starts_with($methodName, 'is')) {
            $name = substr($methodName, 2);
            if ($name === '') {
                return null;
            }
            return 'is_' . $this->camelToSnake(lcfirst($name));
        }

        return null;
    }
}
