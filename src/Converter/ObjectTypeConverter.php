<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Converter;

use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Annotation\Field;
use Maiscraft\GraphQL\Annotation\Privacy;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * 对象类型转换器 —— 将 PHP class 转换为 GraphQL ObjectType
 *
 * 纯转换，类型注册全走 TypeResolver。
 *
 * 字段收集策略（按优先级）：
 * 1. 构造函数参数 → 每个参数对应一个字段（camelCase → snake_case）
 * 2. public 方法 getXxx()/isXxx() → getter 方法对应字段
 * 3. public 属性 → 属性对应字段
 *
 * 增强功能：
 * - `interfaces()` — 自动检测 PHP interface 上的 `#[Interface]` 注解并关联
 * - 字段级 Privacy — 读取 `#[Privacy]` 注解，策略拒绝时返回 null
 * - `#[Field]` 注解 — 覆盖字段名、类型、描述；`#[Field(hidden: true)]` 隐藏字段
 *
 * 使用示例：
 * ```php
 * #[Type]
 * class UserDto {
 *     public function __construct(
 *         private string $id,
 *         private string $name,
 *         #[Field(hidden: true)] private string $email,
 *     ) {}
 *
 *     public function getDisplayName(): string { return $this->name; }
 * }
 * // → GraphQL: type User { id: ID!, name: String!, display_name: String! }
 * ```
 *
 * @see TypeConverterInterface 策略接口
 * @see \Maiscraft\GraphQL\Annotation\Field 字段注解
 * @see \Maiscraft\GraphQL\Annotation\Privacy 隐私注解
 */
class ObjectTypeConverter implements TypeConverterInterface
{
    use \Maiscraft\GraphQL\ReflectionHelper;

    /** 元数据检查器，用于读取各种注解 */
    private MetadataInspector $inspector;

    public function __construct()
    {
        $this->inspector = new MetadataInspector();
    }

    /**
     * 是否支持该 TypeKind
     *
     * @param TypeKind $kind 类型种类
     * @return bool 仅支持 OBJECT
     */
    public function supports(TypeKind $kind): bool
    {
        return $kind === TypeKind::OBJECT;
    }

    /**
     * 将 PHP class 转换为 GraphQL ObjectType
     *
     * @param string $className PHP 类名
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type ObjectType 实例
     * @throws \RuntimeException 当类标记为 hidden 时
     */
    public function convert(string $className, TypeResolver $typeResolver): Type
    {
        $reflection = new \ReflectionClass($className);
        $annotation = $this->inspector->readTypeAnnotation($reflection);

        if ($annotation?->hidden) {
            throw new \RuntimeException(
                sprintf('Cannot generate ObjectType for hidden class %s', $className)
            );
        }

        $baseName = ($annotation?->name) ?: $reflection->getShortName();
        $views = $this->detectViewsFromReflection($className);
        $interfaces = $this->collectInterfaces($reflection, $typeResolver);

        if (empty($views)) {
            $config = [
                'name' => $baseName,
                'description' => $annotation?->description,
                'fields' => fn() => $this->collectOutputFieldsForView($className, $typeResolver, null),
            ];
            if (!empty($interfaces)) {
                $config['interfaces'] = fn() => $interfaces;
            }
            return new ObjectType($config);
        }

        $firstType = null;
        foreach ($views as $view) {
            $viewName = $baseName . ucfirst($view);
            $config = [
                'name' => $viewName,
                'description' => $annotation?->description,
                'fields' => fn() => $this->collectOutputFieldsForView($className, $typeResolver, $view),
            ];
            if (!empty($interfaces)) {
                $config['interfaces'] = fn() => $interfaces;
            }
            $viewType = new ObjectType($config);
            $typeResolver->getTypeRegistry()->set($viewName, fn() => $viewType);
            if ($firstType === null) {
                $firstType = $viewType;
            }
        }

        return $firstType;
    }

    private function detectViewsFromReflection(string $className): array
    {
        $reflection = new \ReflectionClass($className);
        $views = [];

        foreach ($this->getConstructorParams($reflection) as $param) {
            $fieldAnnotation = $this->inspector->readParamFieldAnnotation($param);
            foreach ($fieldAnnotation?->view ?? [] as $view) {
                $views[$view] = true;
            }
        }

        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $fieldAnnotation = $this->inspector->readFieldAnnotation($method);
            foreach ($fieldAnnotation?->view ?? [] as $view) {
                $views[$view] = true;
            }
        }

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $fieldAnnotation = $this->inspector->readFieldAnnotation($property);
            foreach ($fieldAnnotation?->view ?? [] as $view) {
                $views[$view] = true;
            }
        }

        return array_keys($views);
    }

    /**
     * 收集该类实现的 GraphQL Interface
     *
     * 遍历类实现的所有 PHP interface，筛选出带 `#[Interface]` 注解的，
     * 注册到 TypeResolver 并返回对应的 InterfaceType 实例。
     *
     * @param \ReflectionClass $reflection 类反射
     * @param TypeResolver $typeResolver 类型解析器
     * @return InterfaceType[] GraphQL InterfaceType 实例数组
     */
    private function collectInterfaces(\ReflectionClass $reflection, TypeResolver $typeResolver): array
    {
        $interfaces = [];
        foreach ($reflection->getInterfaceNames() as $interfaceClassName) {
            if (!$this->inspector->isGraphqlInterface($interfaceClassName)) {
                continue;
            }
            $typeResolver->register($interfaceClassName);
            $shortName = $typeResolver->getShortName($interfaceClassName);
            $type = $typeResolver->getTypeRegistry()->get($shortName);
            if ($type instanceof InterfaceType) {
                $interfaces[] = $type;
            }
        }
        return $interfaces;
    }

    /**
     * 收集输出字段 —— 按优先级从构造函数参数、getter 方法、public 属性收集
     *
     * 优先级（后出现的不会覆盖先出现的）：
     * 1. 构造函数参数 → 字段名 camelCase → snake_case
     * 2. public 方法 getXxx()/isXxx() → getter 方法名转字段名
     * 3. public 属性 → 属性名 camelCase → snake_case
     *
     * 每个字段会检查 `#[Field]` 注解（覆盖名称/类型/描述/hidden）和 `#[Privacy]` 注解。
     *
     * @param string $className PHP 类名
     * @param TypeResolver $typeResolver 类型解析器
     * @return array<string, array> 字段名 => 字段配置
     */
    private function collectOutputFieldsForView(string $className, TypeResolver $typeResolver, ?string $view): array
    {
        $fields = [];
        $reflection = new \ReflectionClass($className);
        $typeMapper = $typeResolver->getContainer()->get(PhpTypeMapper::class);

        foreach ($this->getConstructorParams($reflection) as $param) {
            $fieldAnnotation = $this->inspector->readParamFieldAnnotation($param);
            if ($fieldAnnotation?->hidden || $fieldAnnotation?->writeonly) {
                continue;
            }
            if (!$this->fieldMatchesView($fieldAnnotation?->view ?? [], $view)) {
                continue;
            }

            $fieldName = $fieldAnnotation?->name ?: $param->getName();
            $fields[$fieldName] = $this->buildFieldConfig(
                $this->mapOutputFieldType($param->getType(), $fieldAnnotation, $typeMapper, $typeResolver, $fieldName),
                $fieldAnnotation?->description,
                $this->inspector->readPrivacyAnnotation($param),
                $param->getName()
            );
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
            if ($fieldAnnotation?->writeonly) {
                continue;
            }
            if (!$this->fieldMatchesView($fieldAnnotation?->view ?? [], $view)) {
                continue;
            }
            $fieldName = $fieldAnnotation?->name ?: $fieldName;

            $fields[$fieldName] = $this->buildFieldConfig(
                $this->mapOutputFieldType($method->getReturnType(), $fieldAnnotation, $typeMapper, $typeResolver, $fieldName),
                $fieldAnnotation?->description,
                $this->inspector->readPrivacyAnnotation($method),
                $methodName
            );
        }

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($this->inspector->isHiddenProperty($property)) {
                continue;
            }

            $fieldName = $property->getName();
            if (isset($fields[$fieldName])) {
                continue;
            }

            $fieldAnnotation = $this->inspector->readFieldAnnotation($property);
            if ($fieldAnnotation?->writeonly) {
                continue;
            }
            if (!$this->fieldMatchesView($fieldAnnotation?->view ?? [], $view)) {
                continue;
            }
            $fieldName = $fieldAnnotation?->name ?: $fieldName;

            $fields[$fieldName] = $this->buildFieldConfig(
                $this->mapOutputFieldType($property->getType(), $fieldAnnotation, $typeMapper, $typeResolver, $fieldName),
                $fieldAnnotation?->description,
                $this->inspector->readPrivacyAnnotation($property),
                $property->getName()
            );
        }

        return $fields;
    }

    private function fieldMatchesView(array $fieldViews, ?string $targetView): bool
    {
        if (empty($fieldViews)) {
            return true;
        }
        if ($targetView === null) {
            return false;
        }
        return in_array($targetView, $fieldViews, true);
    }

    /**
     * 构建字段配置，若存在 `#[Privacy]` 注解则包装 resolve
     *
     * @param Type $type GraphQL 类型
     * @param string|null $description 字段描述
     * @param Privacy|null $privacy 隐私注解（null 时不包装）
     * @param string $accessorName 访问器名（方法名或属性名）
     * @return array 字段配置
     */
    private function buildFieldConfig(Type $type, ?string $description, ?Privacy $privacy, string $accessorName): array
    {
        $config = [
            'type' => $type,
            'description' => $description,
        ];

        if ($privacy !== null) {
            $config['resolve'] = $this->wrapWithPrivacy($privacy, $accessorName);
        }

        return $config;
    }

    /**
     * 包装字段 resolve —— Privacy 策略拒绝时返回 null
     *
     * policy 可以是：
     * - callable($root, $args, $context): bool — 闭包策略
     * - string（类名）— 实例化后 `__invoke($root, $args, $context): bool` 或 `check(...): bool`
     *
     * @param Privacy $privacy 隐私注解
     * @param string $accessorName 访问器名（方法名或属性名）
     * @return callable 包装后的 resolve 函数
     */
    private function wrapWithPrivacy(Privacy $privacy, string $accessorName): callable
    {
        $policy = $privacy->policy;

        return static function ($root, array $args, $context) use ($policy, $accessorName) {
            $allowed = self::evaluatePolicy($policy, $root, $args, $context);
            if (!$allowed) {
                return null;
            }
            if (is_object($root) && method_exists($root, $accessorName)) {
                return $root->{$accessorName}();
            }
            if (is_object($root) && property_exists($root, $accessorName)) {
                return $root->{$accessorName};
            }
            if (is_array($root) && array_key_exists($accessorName, $root)) {
                return $root[$accessorName];
            }
            return null;
        };
    }

    /**
     * 评估 Privacy 策略 —— 返回是否允许访问
     *
     * @param mixed $policy 策略（callable 或类名字符串）
     * @param mixed $root 父对象
     * @param array $args 字段参数
     * @param mixed $context 执行上下文
     * @return bool true 表示允许访问
     */
    private static function evaluatePolicy(mixed $policy, mixed $root, array $args, mixed $context): bool
    {
        if (is_callable($policy)) {
            return (bool) $policy($root, $args, $context);
        }
        if (is_string($policy) && class_exists($policy)) {
            $instance = new $policy();
            if (is_callable($instance)) {
                return (bool) $instance($root, $args, $context);
            }
            if (method_exists($instance, 'check')) {
                return (bool) $instance->check($root, $args, $context);
            }
        }
        return true;
    }

    /**
     * 映射输出字段类型 —— 将 PHP 反射类型转换为 GraphQL Type
     *
     * 优先级：
     * 1. 若是可注册的自定义类型 → 注册并用短名解析
     * 2. 若 `#[Field]` 注解显式声明了 type → 注册引用类型并用注解类型
     * 3. 其他 → 用 PhpTypeMapper 自动映射
     *
     * @param \ReflectionType|null $refType PHP 反射类型
     * @param Field|null $fieldAnnotation 字段注解
     * @param PhpTypeMapper $typeMapper 类型映射器
     * @param TypeResolver $typeResolver 类型解析器
     * @return Type GraphQL Type
     */
    private function mapOutputFieldType(?\ReflectionType $refType, ?Field $fieldAnnotation, PhpTypeMapper $typeMapper, TypeResolver $typeResolver, string $fieldName = ''): Type
    {
        $namedType = $refType !== null ? $this->unwrapToNamedType($refType) : null;

        if ($namedType !== null && $typeResolver->isRegistrable($namedType->getName())) {
            $innerClassName = $namedType->getName();
            $shortName = $typeResolver->getShortName($innerClassName);
            $nonNull = !$refType->allowsNull();

            $typeResolver->register($innerClassName, asInput: false);

            return $typeMapper->resolve($shortName . ($nonNull ? '!' : ''));
        }

        if ($fieldAnnotation?->type !== null && $fieldAnnotation->type !== '') {
            $baseName = $this->extractBaseTypeName($fieldAnnotation->type);
            if (!$typeResolver->isScalar($baseName)) {
                $className = $typeResolver->getTypeRegistry()->getClassName($baseName);
                if ($className !== null && $typeResolver->isRegistrable($className)) {
                    $typeResolver->register($className, asInput: false);
                }
            }
            return $typeMapper->mapReturnType($refType, $fieldAnnotation);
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
     * 从 GraphQL 类型字符串中提取基础类型名
     *
     * @param string $typeString GraphQL 类型字符串
     * @return string 基础类型名
     */
    private function extractBaseTypeName(string $typeString): string
    {
        if (preg_match('/^\[([^!\]]+)(!)?\](!)?$/', $typeString, $m)) {
            return $m[1];
        }

        $baseName = $typeString;
        $baseName = str_replace('[]!', '', $baseName);
        $baseName = str_replace('[]', '', $baseName);
        $baseName = rtrim($baseName, '!');

        return $baseName;
    }

    /**
     * 将 getter 方法名转换为 GraphQL 字段名
     *
     * - `getXxx()` → `xxx`（camelCase → snake_case）
     * - `isXxx()` → `is_xxx`
     * - 其他 → null（不是 getter）
     *
     * @param string $methodName 方法名
     * @return string|null 字段名或 null
     */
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
