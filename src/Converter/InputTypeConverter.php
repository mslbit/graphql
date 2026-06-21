<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Annotation\Field;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 输入类型转换器 — 纯转换，注册全走 TypeResolver
 */
class InputTypeConverter implements TypeConverterInterface
{
    use \Maiscraft\GraphQL\ReflectionHelper;

    private MetadataInspector $inspector;

    public function __construct()
    {
        $this->inspector = new MetadataInspector();
    }

    public function supports(TypeKind $kind): bool
    {
        return $kind === TypeKind::INPUT_OBJECT;
    }

    public function convert(string $className, TypeResolver $typeResolver): Type
    {
        $reflection = new \ReflectionClass($className);
        $annotation = $this->inspector->readTypeAnnotation($reflection);

        if ($annotation?->hidden) {
            throw new \RuntimeException(
                sprintf('Cannot generate InputType for hidden class %s', $className)
            );
        }

        $typeName = ($annotation?->name) ?: $reflection->getShortName() . 'Input';

        return new InputObjectType([
            'name' => $typeName,
            'description' => $annotation?->description,
            'fields' => fn() => $this->collectInputFields($className, $typeResolver),
        ]);
    }

    private function collectInputFields(string $className, TypeResolver $typeResolver): array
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
            $gqlType = $this->mapInputFieldType($param->getType(), $fieldAnnotation, $typeMapper, $typeResolver);

            $fields[$fieldName] = [
                'type' => $gqlType,
                'description' => $fieldAnnotation?->description,
            ];

            if ($param->isDefaultValueAvailable()) {
                $fields[$fieldName]['defaultValue'] = $param->getDefaultValue();
            }
        }

        foreach ($this->collectSetterFields($reflection, $typeMapper, $typeResolver) as $fieldName => $fieldDef) {
            if (!isset($fields[$fieldName])) {
                $fields[$fieldName] = $fieldDef;
            }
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
                'type' => $this->mapInputFieldType($property->getType(), $fieldAnnotation, $typeMapper, $typeResolver),
                'description' => $fieldAnnotation?->description,
            ];
        }

        return $fields;
    }

    private function collectSetterFields(\ReflectionClass $reflection, PhpTypeMapper $typeMapper, TypeResolver $typeResolver): array
    {
        $fields = [];

        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $methodName = $method->getName();

            if (!str_starts_with($methodName, 'set') || str_starts_with($methodName, '__')) {
                continue;
            }

            if ($this->inspector->isHiddenMethod($method)) {
                continue;
            }

            $name = substr($methodName, 3);
            if ($name === '') {
                continue;
            }

            $fieldName = $this->camelToSnake(lcfirst($name));
            $fieldAnnotation = $this->inspector->readFieldAnnotation($method);

            $parameters = $method->getParameters();
            if (empty($parameters)) {
                continue;
            }

            $firstParam = $parameters[0];
            $gqlType = $this->mapInputFieldType($firstParam->getType(), $fieldAnnotation, $typeMapper, $typeResolver);

            $fields[$fieldName] = [
                'type' => $gqlType,
                'description' => $fieldAnnotation?->description,
            ];

            if ($firstParam->isDefaultValueAvailable()) {
                $fields[$fieldName]['defaultValue'] = $firstParam->getDefaultValue();
            }
        }

        return $fields;
    }

    private function mapInputFieldType(?\ReflectionType $refType, ?Field $fieldAnnotation, PhpTypeMapper $typeMapper, TypeResolver $typeResolver): Type
    {
        $namedType = $refType !== null ? $this->unwrapToNamedType($refType) : null;

        if ($namedType !== null && $typeResolver->isRegistrable($namedType->getName())) {
            $innerClassName = $namedType->getName();
            $kind = $typeResolver->resolve($innerClassName);
            $shortName = $typeResolver->getShortName($innerClassName);
            $nonNull = !$refType->allowsNull();

            $typeResolver->register($innerClassName, asInput: $kind !== TypeKind::ENUM);

            $typeName = $kind === TypeKind::ENUM ? $shortName : $shortName . 'Input';
            return $typeMapper->resolve($typeName . ($nonNull ? '!' : ''));
        }

        return $typeMapper->mapReturnType($refType, $fieldAnnotation);
    }
}
