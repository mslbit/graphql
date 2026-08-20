<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Converter\TypeConverterFactory;
use Maiscraft\GraphQL\Metadata\MetadataInspector;

/**
 * 类型解析器 —— 唯一决策点 + 唯一注册入口
 *
 * 职责：
 * 1. 分类：通过 `resolve()` 将 PHP 类名映射到 TypeKind（SCALAR/ENUM/OBJECT/INTERFACE/UNION）
 * 2. 注册：通过 `register()` 自动分类 → 去重 → 调度转换器 → 注册到 TypeRegistry
 * 3. 查询：`isScalar()` / `isRegistrable()` / `isEnum()` / `getShortName()` 等辅助方法
 *
 * 所有 `enum_exists` / `class_exists` / `interface_exists` / 标量判断收敛到这里。
 * 外部只调 `register()`，不再自行判断类型、不再直接调 `typeRegistry->set()`。
 *
 * @see \Maiscraft\GraphQL\TypeRegistry 类型注册表
 * @see \Maiscraft\GraphQL\Converter\TypeConverterFactory 转换器工厂
 * @see TypeKind 类型种类枚举
 */
class TypeResolver
{
    use ReflectionHelper;

    /** PHP 标量类型列表（不注册为 GraphQL 自定义类型） */
    private const SCALAR_TYPES = [
        'self', 'static', 'parent', 'void', 'null',
        'int', 'string', 'float', 'bool', 'array', 'mixed',
    ];

    /** DI 容器 */
    private ContainerInterface $container;

    /** 元数据检查器 */
    private MetadataInspector $inspector;

    /**
     * @param ContainerInterface $container DI 容器
     */
    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
        $this->inspector = $container->has(MetadataInspector::class)
            ? $container->get(MetadataInspector::class)
            : new MetadataInspector();
    }

    /** 通过容器获取 TypeRegistry 单例 */
    private function typeRegistry(): TypeRegistry
    {
        return $this->container->get(TypeRegistry::class);
    }

    /**
     * 唯一注册入口 —— 自动分类，去重，调度转换，注册到 TypeRegistry
     *
     * 工作流程：
     * 1. 标量类型 → 跳过
     * 2. 不可注册类型（不存在）→ 跳过
     * 3. `resolve()` 分类得到 TypeKind
     * 4. `resolveTypeName()` 确定 GraphQL 类型名
     * 5. 已注册 → 跳过（去重）
     * 6. `mapClassName()` 建立类名映射
     * 7. 根据 TypeKind + asInput 选择转换器
     * 8. 注册 lazy 工厂闭包到 TypeRegistry
     *
     * @param string $className PHP 类名
     * @param bool $asInput 是否作为 InputObject 注册（OBJECT → INPUT_OBJECT）
     */
    public function register(string $className, bool $asInput = false): void
    {
        if ($this->isScalar($className)) {
            return;
        }

        if (!$this->isRegistrable($className)) {
            return;
        }

        $kind = $this->resolve($className);
        $typeName = $this->resolveTypeName($className, $kind, $asInput);

        if ($this->typeRegistry()->has($typeName)) {
            return;
        }

        $this->typeRegistry()->mapClassName($className, $typeName);

        // OBJECT 类型根据 asInput 标志决定用 ObjectType 还是 InputObjectType 转换器
        $converterKind = match ($kind) {
            TypeKind::ENUM => TypeKind::ENUM,
            TypeKind::INTERFACE => TypeKind::INTERFACE,
            TypeKind::UNION => TypeKind::UNION,
            TypeKind::OBJECT => $asInput ? TypeKind::INPUT_OBJECT : TypeKind::OBJECT,
        };

        // 注册 lazy 工厂闭包（延迟到首次 get() 时才构建）
        $typeResolver = $this;
        $this->typeRegistry()->set($typeName, fn() => TypeConverterFactory::create($converterKind, $this->container)->convert($className, $typeResolver));
    }

    /**
     * 根据类名解析 TypeKind —— 唯一分类方法
     *
     * 分类优先级：
     * 1. 标量 → SCALAR
     * 2. PHP enum → ENUM
     * 3. PHP interface（有 `#[Interface]` 注解）→ INTERFACE
     * 4. PHP class（有 `#[Union]` 注解）→ UNION
     * 5. 其他 → OBJECT
     *
     * @param string $className PHP 类名
     * @return TypeKind 类型种类
     */
    public function resolve(string $className): TypeKind
    {
        if ($this->isScalar($className)) {
            return TypeKind::SCALAR;
        }

        if (enum_exists($className)) {
            return TypeKind::ENUM;
        }

        if (interface_exists($className) && $this->isGraphqlInterface($className)) {
            return TypeKind::INTERFACE;
        }

        if (class_exists($className) && $this->isGraphqlUnion($className)) {
            return TypeKind::UNION;
        }

        return TypeKind::OBJECT;
    }

    /**
     * 确定 GraphQL 类型名 —— 根据注解或类短名推导
     *
     * - ENUM/INTERFACE/UNION → 注解 name 或类短名
     * - OBJECT + asInput → 注解 name 或类短名 + `Input` 后缀
     * - OBJECT → 注解 name 或类短名
     *
     * @param string $className PHP 类名
     * @param TypeKind $kind 类型种类
     * @param bool $asInput 是否作为 InputObject
     * @return string GraphQL 类型名
     */
    private function resolveTypeName(string $className, TypeKind $kind, bool $asInput): string
    {
        $shortName = $this->getShortName($className);

        if ($kind === TypeKind::ENUM || $kind === TypeKind::INTERFACE || $kind === TypeKind::UNION) {
            return $this->resolveAnnotatedName($className, $kind) ?? $shortName;
        }

        if ($asInput) {
            $baseName = $this->resolveAnnotatedName($className, $kind) ?? $shortName;
            return $baseName . 'Input';
        }

        return $this->resolveAnnotatedName($className, $kind) ?? $shortName;
    }

    /**
     * 从注解中读取类型名 —— 根据 TypeKind 读取对应的注解
     *
     * @param string $className PHP 类名
     * @param TypeKind $kind 类型种类
     * @return string|null 注解中的 name 或 null
     */
    private function resolveAnnotatedName(string $className, TypeKind $kind): ?string
    {
        $reflection = new \ReflectionClass($className);

        return match ($kind) {
            TypeKind::INTERFACE => $this->readAnnotationName($reflection, \Maiscraft\GraphQL\Annotation\GraphqlInterface::class),
            TypeKind::UNION => $this->readAnnotationName($reflection, \Maiscraft\GraphQL\Annotation\Union::class),
            default => $this->inspector->readTypeAnnotation($reflection)?->name ?: null,
        };
    }

    /** 读取注解的 name 属性 */
    private function readAnnotationName(\ReflectionClass $reflection, string $annotationClass): ?string
    {
        foreach ($reflection->getAttributes($annotationClass) as $attr) {
            $instance = $attr->newInstance();
            return $instance->name ?: null;
        }
        return null;
    }

    /** 检查是否为 GraphQL Interface（有 `#[GraphqlInterface]` 注解） */
    private function isGraphqlInterface(string $className): bool
    {
        return $this->inspector->isGraphqlInterface($className);
    }

    /** 检查是否为 GraphQL Union（有 `#[Union]` 注解） */
    private function isGraphqlUnion(string $className): bool
    {
        return $this->inspector->isGraphqlUnion($className);
    }

    /**
     * 检查是否为 PHP 标量类型
     *
     * @param string $typeName 类型名
     * @return bool true 表示是标量
     */
    public function isScalar(string $typeName): bool
    {
        return in_array($typeName, self::SCALAR_TYPES, true);
    }

    /**
     * 检查类型是否可注册 —— 非标量且类/enum/interface 存在
     *
     * @param string $typeName 类型名
     * @return bool true 表示可注册
     */
    public function isRegistrable(string $typeName): bool
    {
        return !$this->isScalar($typeName)
            && (class_exists($typeName) || enum_exists($typeName) || interface_exists($typeName));
    }

    /**
     * 检查是否为 PHP enum
     *
     * @param string $typeName 类型名
     * @return bool true 表示是 enum
     */
    public function isEnum(string $typeName): bool
    {
        return enum_exists($typeName);
    }

    /**
     * 获取类短名 —— ReflectionClass::getShortName() 或路径推导
     *
     * @param string $className 完整类名
     * @return string 类短名
     */
    public function getShortName(string $className): string
    {
        if (class_exists($className) || enum_exists($className) || interface_exists($className)) {
            return (new \ReflectionClass($className))->getShortName();
        }
        return basename(str_replace('\\', '/', $className));
    }

    /** 获取 TypeRegistry 单例 */
    public function getTypeRegistry(): TypeRegistry
    {
        return $this->typeRegistry();
    }

    /** 获取 DI 容器 */
    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }
}
