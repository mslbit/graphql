<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Annotation\Field;
use Maiscraft\GraphQL\Annotation\Input;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 输入类型转换器 —— 将 PHP class 转换为 GraphQL InputObjectType
 *
 * 纯转换，类型注册全走 TypeResolver。
 *
 * 字段收集策略（按优先级）：
 * 1. 构造函数参数 → 每个参数对应一个输入字段（camelCase → snake_case）
 * 2. setter 方法 setXxx() → setter 方法对应输入字段
 * 3. public 属性（需有 `#[Field]` 注解）→ 属性对应输入字段
 *
 * 类型名规则：若 `#[Type]` 注解未指定 name，则自动追加 `Input` 后缀。
 * 例如 `UserInput` class → `UserInputInput` GraphQL 类型。
 *
 * @see TypeConverterInterface 策略接口
 * @see \Maiscraft\GraphQL\Annotation\Field 字段注解
 */
class InputTypeConverter implements TypeConverterInterface
{
    use \Maiscraft\GraphQL\ReflectionHelper;

    /** 元数据检查器 */
    private MetadataInspector $inspector;

    public function __construct()
    {
        $this->inspector = new MetadataInspector();
    }

    /**
     * 是否支持该 TypeKind
     *
     * @param TypeKind $kind 类型种类
     * @return bool 仅支持 INPUT_OBJECT
     */
    public function supports(TypeKind $kind): bool
    {
        return $kind === TypeKind::INPUT_OBJECT;
    }

    /**
     * 将 PHP class 转换为 GraphQL InputObjectType
     *
     * @param string $className PHP 类名
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type InputObjectType 实例
     * @throws \RuntimeException 当类标记为 hidden 时
     */
    public function convert(string $className, TypeResolver $typeResolver): Type
    {
        $reflection = new \ReflectionClass($className);
        $annotation = $this->inspector->readTypeAnnotation($reflection);

        if ($annotation?->hidden) {
            throw new \RuntimeException(
                sprintf('Cannot generate InputType for hidden class %s', $className)
            );
        }

        // 类型名：始终追加 Input 后缀（与 TypeResolver::resolveTypeName 保持一致）
        $baseName = ($annotation?->name) ?: $reflection->getShortName();
        $typeName = $baseName . 'Input';

        return new InputObjectType([
            'name' => $typeName,
            'description' => $annotation?->description,
            'fields' => fn() => $this->collectInputFields($className, $typeResolver),
        ]);
    }

    /**
     * 收集输入字段 —— 按优先级从构造函数参数、setter 方法、public 属性收集
     *
     * @param string $className PHP 类名
     * @param TypeResolver $typeResolver 类型解析器
     * @return array<string, array> 字段名 => 字段配置
     */
    private function collectInputFields(string $className, TypeResolver $typeResolver): array
    {
        $fields = [];
        $reflection = new \ReflectionClass($className);
        $typeMapper = $typeResolver->getContainer()->get(PhpTypeMapper::class);

        foreach ($this->getConstructorParams($reflection) as $param) {
            $fieldAnnotation = $this->inspector->readParamFieldAnnotation($param);
            if ($fieldAnnotation?->hidden || $fieldAnnotation?->readonly) {
                continue;
            }

            $inputAnnotation = $this->inspector->readInputAnnotation($param);
            if ($inputAnnotation?->exclude) {
                continue;
            }

            $fieldName = $fieldAnnotation?->name ?: $param->getName();
            $gqlType = $this->mapInputFieldType($param->getType(), $fieldAnnotation, $typeMapper, $typeResolver, $fieldName);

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
            $fieldName = $property->getName();
            if (isset($fields[$fieldName])) {
                continue;
            }

            if ($this->inspector->isHiddenProperty($property)) {
                continue;
            }

            $fieldAnnotation = $this->inspector->readFieldAnnotation($property);
            if ($fieldAnnotation?->readonly) {
                continue;
            }

            $inputAnnotation = $this->inspector->readInputAnnotation($property);
            if ($inputAnnotation?->exclude) {
                continue;
            }

            $fieldDef = [
                'type' => $this->mapInputFieldType($property->getType(), $fieldAnnotation, $typeMapper, $typeResolver, $fieldName),
                'description' => $fieldAnnotation?->description,
            ];

            if ($inputAnnotation?->required === false) {
                $fieldDef['type'] = $this->unwrapNullable($fieldDef['type']);
            }

            if ($property->hasDefaultValue()) {
                $default = $property->getDefaultValue();
                if (is_array($default)) {
                    $fieldDef['type'] = $this->unwrapNullable($fieldDef['type']);
                } elseif (is_scalar($default) || $default === null) {
                    $fieldDef['defaultValue'] = $default;
                }
            }

            $fields[$fieldName] = $fieldDef;
        }

        return $fields;
    }

    /**
     * 收集 setter 方法对应的输入字段
     *
     * 遍历所有 `setXxx()` 方法，将 xxx 转为字段名（snake_case），
     * 用第一个参数的类型作为字段类型。
     *
     * @param \ReflectionClass $reflection 类反射
     * @param PhpTypeMapper $typeMapper 类型映射器
     * @param TypeResolver $typeResolver 类型解析器
     * @return array<string, array> 字段名 => 字段配置
     */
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

            $fieldAnnotation = $this->inspector->readFieldAnnotation($method);
            if ($fieldAnnotation?->readonly) {
                continue;
            }

            $inputAnnotation = $this->inspector->readInputAnnotation($method);
            if ($inputAnnotation?->exclude) {
                continue;
            }

            $name = substr($methodName, 3);
            if ($name === '') {
                continue;
            }

            $fieldName = $fieldAnnotation?->name ?: $this->camelToSnake(lcfirst($name));

            $parameters = $method->getParameters();
            if (empty($parameters)) {
                continue;
            }

            $firstParam = $parameters[0];
            $gqlType = $this->mapInputFieldType($firstParam->getType(), $fieldAnnotation, $typeMapper, $typeResolver, $fieldName);

            $fields[$fieldName] = [
                'type' => $gqlType,
                'description' => $fieldAnnotation?->description,
            ];

            if ($inputAnnotation?->required === false) {
                $fields[$fieldName]['type'] = $this->unwrapNullable($fields[$fieldName]['type']);
            }

            if ($firstParam->isDefaultValueAvailable()) {
                $fields[$fieldName]['defaultValue'] = $firstParam->getDefaultValue();
            }
        }

        return $fields;
    }

    /**
     * 映射输入字段类型 —— 将 PHP 反射类型转换为 GraphQL Type
     *
     * 若是可注册的自定义类型：
     * - ENUM → 用短名
     * - 其他 → 用短名 + `Input` 后缀，并作为 InputObject 注册
     *
     * @param \ReflectionType|null $refType PHP 反射类型
     * @param Field|null $fieldAnnotation 字段注解
     * @param PhpTypeMapper $typeMapper 类型映射器
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type GraphQL Type
     */
    private function mapInputFieldType(?\ReflectionType $refType, ?Field $fieldAnnotation, PhpTypeMapper $typeMapper, TypeResolver $typeResolver, string $fieldName = ''): Type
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

        if ($fieldAnnotation?->type !== null && $fieldAnnotation->type !== '') {
            $inputTypeString = $this->convertFieldToInputType($fieldAnnotation->type, $typeResolver);
            if ($inputTypeString !== null) {
                return $typeMapper->resolve($inputTypeString);
            }
        }

        if ($this->isIdFieldName($fieldName, $namedType)) {
            $nonNull = $refType !== null && !$refType->allowsNull();
            return $typeMapper->resolve('ID' . ($nonNull ? '!' : ''));
        }

        return $typeMapper->mapReturnType($refType, $fieldAnnotation);
    }

    private function isIdFieldName(string $fieldName, ?\ReflectionNamedType $namedType): bool
    {
        if ($namedType === null || $namedType->getName() !== 'int') {
            return false;
        }
        return $fieldName === 'id';
    }

    /**
     * 将 #[Field(type:)] 中的自定义类型名转为 Input 版本。
     *
     * 如 'ProductVariant[]' → 'ProductVariantInput[]'
     * 标量类型（JSON、String 等）原样返回 null，交由 mapReturnType 处理。
     */
    private function convertFieldToInputType(string $typeString, TypeResolver $typeResolver): ?string
    {
        $baseName = $this->extractBaseTypeName($typeString);

        $fqcn = $typeResolver->getTypeRegistry()->getClassName($baseName);
        if ($fqcn === null || !$typeResolver->isRegistrable($fqcn)) {
            return null;
        }

        $kind = $typeResolver->resolve($fqcn);
        if ($kind !== TypeKind::OBJECT) {
            return null;
        }

        $typeResolver->register($fqcn, asInput: true);
        $inputName = $baseName . 'Input';
        return str_replace($baseName, $inputName, $typeString);
    }

    /**
     * 将 NonNull 类型解包为可空类型
     *
     * 数组默认值字段在 GraphQL 中无法表示 [] 字面量，
     * 改为可空类型，由 PHP 对象默认值兜底。
     */
    private function unwrapNullable(Type $type): Type
    {
        if ($type instanceof \GraphQL\Type\Definition\NonNull) {
            return $type->getWrappedType();
        }
        return $type;
    }
}
