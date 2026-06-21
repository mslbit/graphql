<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL;

use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Converter\TypeConverterFactory;
use Maiscraft\GraphQL\Metadata\MetadataInspector;

/**
 * 类型解析器 — 唯一决策点 + 唯一注册入口
 * 分类（SCALAR/ENUM/OBJECT）→ 调度转换（TypeConverterFactory）→ 注册（TypeRegistry）
 * 所有 enum_exists/class_exists/标量判断收敛到这里
 * 外部只调 register()，不再自行判断类型、不再直接调 typeRegistry->set()
 */
class TypeResolver
{
    use ReflectionHelper;

    private const SCALAR_TYPES = [
        'self', 'static', 'parent', 'void', 'null',
        'int', 'string', 'float', 'bool', 'array', 'mixed',
    ];

    private ContainerInterface $container;
    private MetadataInspector $inspector;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
        $this->inspector = new MetadataInspector();
    }

    /**
     * 通过容器获取 TypeRegistry（单例）
     */
    private function typeRegistry(): TypeRegistry
    {
        return $this->container->get(TypeRegistry::class);
    }

    /**
     * 唯一注册入口
     * 自动分类（SCALAR/ENUM/OBJECT），去重，调度转换，注册到 TypeRegistry
     *
     * @param string $className PHP 类名
     * @param bool $asInput 是否注册为 InputObjectType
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
        $shortName = $this->getShortName($className);
        $typeName = $this->resolveTypeName($className, $kind, $asInput);

        // 去重
        if ($this->typeRegistry()->has($typeName)) {
            return;
        }

        // 注册类名映射
        $this->typeRegistry()->mapClassName($className, $typeName);

        // 调度转换 + 注册
        $converterKind = $asInput && $kind !== TypeKind::ENUM
            ? TypeKind::INPUT_OBJECT
            : $kind;

        $typeResolver = $this;
        $this->typeRegistry()->set($typeName, fn() => TypeConverterFactory::create($converterKind, $this->container)->convert($className, $typeResolver));
    }

    /**
     * 根据类名解析 TypeKind
     */
    public function resolve(string $className): TypeKind
    {
        if ($this->isScalar($className)) {
            return TypeKind::SCALAR;
        }

        if (enum_exists($className)) {
            return TypeKind::ENUM;
        }

        return TypeKind::OBJECT;
    }

    /**
     * 解析注册到 TypeRegistry 的类型名
     * 枚举：短名（不分 input/output）
     * 普通对象 Output：短名或注解名
     * 普通对象 Input：短名 + 'Input'
     */
    private function resolveTypeName(string $className, TypeKind $kind, bool $asInput): string
    {
        $shortName = $this->getShortName($className);

        if ($kind === TypeKind::ENUM) {
            return $this->resolveAnnotatedName($className) ?? $shortName;
        }

        if ($asInput) {
            $baseName = $this->resolveAnnotatedName($className) ?? $shortName;
            return $baseName . 'Input';
        }

        return $this->resolveAnnotatedName($className) ?? $shortName;
    }

    /**
     * 从 #[Type(name: '...')] 注解读取自定义类型名
     */
    private function resolveAnnotatedName(string $className): ?string
    {
        $reflection = new \ReflectionClass($className);
        $annotation = $this->inspector->readTypeAnnotation($reflection);
        return $annotation?->name ?: null;
    }

    public function isScalar(string $typeName): bool
    {
        return in_array($typeName, self::SCALAR_TYPES, true);
    }

    public function isRegistrable(string $typeName): bool
    {
        return !$this->isScalar($typeName)
            && (class_exists($typeName) || enum_exists($typeName));
    }

    public function isEnum(string $typeName): bool
    {
        return enum_exists($typeName);
    }

    public function getShortName(string $className): string
    {
        if (class_exists($className) || enum_exists($className)) {
            return (new \ReflectionClass($className))->getShortName();
        }
        return basename(str_replace('\\', '/', $className));
    }

    public function getTypeRegistry(): TypeRegistry
    {
        return $this->typeRegistry();
    }

    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }
}
