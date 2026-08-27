<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Mapper;

use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\TypeRegistry;
use Maiscraft\GraphQL\TypeResolver;

/**
 * PHP → GraphQL 类型映射器
 *
 * 将 PHP 反射类型（ReflectionType）映射为 GraphQL 类型（Type）。
 * 注册全走 TypeResolver，确保类型全局唯一。
 *
 * 架构中的位置：
 * - 位于 Mapper 目录，是引擎内 PHP 类型到 GraphQL 类型的映射器
 * - 由 Converter 调用，将 Resolver 方法的返回类型、参数类型映射为 GraphQL 类型
 * - 依赖 ContainerInterface 获取 TypeResolver 与 TypeRegistry 单例
 *
 * 映射规则：
 * - PHP 标量 → GraphQL 标量：int→Int, string→String, float→Float, bool→Boolean
 * - PHP 数组 → GraphQL 列表：array→[String]（默认元素类型 String）
 * - PHP 类 → GraphQL 对象类型：通过 TypeResolver 注册并返回
 * - 注解类型优先：#[Field(type: '...')] 覆盖反射类型推断
 * - nullable 处理：PHP `?T` 对应 GraphQL `T`（无非空）
 *
 * 类型字符串语法：
 * - `String`：标量
 * - `String!`：非空标量
 * - `String[]`：标量列表
 * - `String[]!`：非空标量列表
 * - `String![]`：非空标量的列表
 * - `String![]!`：非空标量的非空列表
 * - `[String!]`：等价于 `String![]`
 *
 * 使用示例：
 * ```php
 * $mapper = new PhpTypeMapper($container);
 *
 * // 映射方法返回类型
 * $reflection = new ReflectionMethod($resolver, 'getUser');
 * $type = $mapper->mapReturnType($reflection->getReturnType());
 * // 返回 GraphQL User 类型实例
 *
 * // 通过注解指定类型
 * $type = $mapper->mapReturnType($reflection->getReturnType(), $fieldAnnotation);
 * ```
 *
 * @see TypeRegistry 类型注册表
 * @see TypeResolver 类型解析器
 * @see \Maiscraft\GraphQL\ReflectionHelper 反射工具 trait
 */
class PhpTypeMapper
{
    use \Maiscraft\GraphQL\ReflectionHelper;

    /** @var ContainerInterface DI 容器，用于获取 TypeResolver 与 TypeRegistry */
    private ContainerInterface $container;

    /**
     * 构造类型映射器
     *
     * @param ContainerInterface $container DI 容器
     */
    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    /**
     * 通过容器获取 TypeResolver（单例）
     *
     * @return TypeResolver 类型解析器
     */
    private function typeResolver(): TypeResolver
    {
        return $this->container->get(TypeResolver::class);
    }

    /**
     * 通过容器获取 TypeRegistry（单例）
     *
     * @return TypeRegistry 类型注册表
     */
    private function typeRegistry(): TypeRegistry
    {
        return $this->container->get(TypeRegistry::class);
    }

    /**
     * 映射方法返回类型为 GraphQL 类型
     *
     * 映射优先级：
     * 1. 注解类型（#[Field(type: '...')]）优先
     * 2. 反射类型为 null 且无注解 → String
     * 3. PHP 数组 → [String] 或 [String!]（根据 nullable）
     * 4. PHP 标量 → 对应 GraphQL 标量
     * 5. PHP 类 → 通过 TypeResolver 注册并返回
     *
     * @param \ReflectionType|null $reflectionType 反射类型
     * @param object|null $fieldAnnotation 字段注解（含 type 属性）
     * @return Type GraphQL 类型实例
     */
    public function mapReturnType(?\ReflectionType $reflectionType, ?object $fieldAnnotation = null): Type
    {
        $annotationType = $fieldAnnotation->type ?? null;

        // 反射类型为 null 时的处理
        if ($reflectionType === null) {
            // 注解指定了类型，使用注解类型
            if ($annotationType !== null && $annotationType !== '') {
                return $this->resolve($annotationType);
            }
            // 无任何类型信息，默认 String
            return Type::string();
        }

        // 解包联合类型为命名类型
        $namedType = $this->unwrapToNamedType($reflectionType);
        if ($namedType === null) {
            return Type::string();
        }

        $phpType = $namedType->getName();
        // PHP nullable（?T 或 T|null）对应 GraphQL 非非空类型
        $phpNonNull = !$reflectionType->allowsNull();

        // 注解类型优先
        if ($annotationType !== null && $annotationType !== '') {
            return $this->resolveWithAnnotation($phpType, $phpNonNull, $annotationType);
        }

        // PHP 数组 → 列表类型（默认元素为 String）
        if ($phpType === 'array') {
            return $this->resolve($phpNonNull ? 'String[]!' : 'String[]');
        }

        // PHP 标量 → GraphQL 标量
        $mapped = $this->phpScalarToGraphQL($phpType);
        if ($mapped !== null) {
            return $this->resolve($mapped . ($phpNonNull ? '!' : ''));
        }

        // PHP 类 → 注册并返回对象类型
        $shortName = $this->typeResolver()->getShortName($phpType);
        $this->typeResolver()->register($phpType);
        return $this->resolve($shortName . ($phpNonNull ? '!' : ''));
    }

    /**
     * 映射方法参数类型为 GraphQL 类型
     *
     * 当前实现与 mapReturnType 一致。
     *
     * @param \ReflectionType|null $reflectionType 反射类型
     * @param object|null $argAnnotation 参数注解
     * @return Type GraphQL 类型实例
     */
    public function mapParameterType(?\ReflectionType $reflectionType, ?object $argAnnotation = null): Type
    {
        return $this->mapReturnType($reflectionType, $argAnnotation);
    }

    /**
     * 解析类型字符串为 GraphQL 类型实例
     *
     * 解析类型字符串语法（如 `String![]!`）并构建对应的 GraphQL 类型。
     *
     * @param string $typeString 类型字符串（如 `String`、`User!`、`String[]!`）
     * @return Type GraphQL 类型实例
     */
    public function resolve(string $typeString): Type
    {
        // 解析类型字符串为结构化数据
        $parsed = $this->parseTypeString($typeString);
        // 解析基础类型（标量或注册的对象类型）
        $type = $this->resolveBaseType($parsed['baseName']);

        // 构建列表类型
        if ($parsed['isList']) {
            // 元素非空：[T!]
            if ($parsed['elementNonNull']) {
                $type = Type::nonNull($type);
            }
            $type = Type::listOf($type);
            // 列表非空：[T]!
            if ($parsed['listNonNull']) {
                $type = Type::nonNull($type);
            }
        } elseif ($parsed['elementNonNull']) {
            // 非列表但元素非空：T!
            $type = Type::nonNull($type);
        }

        return $type;
    }

    /**
     * 结合 PHP 类型与注解类型解析
     *
     * 注解类型指定基础类型与列表结构，PHP nullable 决定是否非空。
     *
     * @param string $phpType PHP 类型名
     * @param bool $phpNonNull PHP 是否非空
     * @param string $annotationType 注解类型字符串
     * @return Type GraphQL 类型实例
     */
    private function resolveWithAnnotation(string $phpType, bool $phpNonNull, string $annotationType): Type
    {
        $parsed = $this->parseTypeString($annotationType);

        // 列表类型：注解指定列表结构，PHP nullable 决定列表是否非空
        if ($parsed['isList']) {
            $this->ensureRegistered($parsed['baseName']);
            // 列表非空 = PHP 非空 OR 注解指定列表非空
            $listNonNull = $phpNonNull || $parsed['listNonNull'];
            return $this->resolve(
                $parsed['baseName']
                . ($parsed['elementNonNull'] ? '!' : '')
                . '[]'
                . ($listNonNull ? '!' : '')
            );
        }

        // 非列表类型：注解指定基础类型，PHP nullable 决定是否非空
        $this->ensureRegistered($parsed['baseName']);
        // 元素非空 = PHP 非空 OR 注解指定元素非空
        $elementNonNull = $phpNonNull || $parsed['elementNonNull'];
        return $this->resolve(
            $parsed['baseName'] . ($elementNonNull ? '!' : '')
        );
    }

    /**
     * 确保类型已注册
     *
     * 标量类型跳过；对象类型通过 TypeResolver 注册。
     *
     * @param string $typeNameOrClass 类型名或类名
     */
    private function ensureRegistered(string $typeNameOrClass): void
    {
        // 标量无需注册
        if ($this->typeResolver()->isScalar($typeNameOrClass)) {
            return;
        }

        $shortName = $this->typeResolver()->getShortName($typeNameOrClass);
        // 已注册则跳过
        if ($this->typeRegistry()->has($shortName)) {
            return;
        }

        // 尝试通过 TypeRegistry 获取已映射的类名
        $mappedClass = $this->typeRegistry()->getClassName($typeNameOrClass);
        if ($mappedClass !== null) {
            $this->typeResolver()->register($mappedClass);
            return;
        }

        // 直接注册（若可注册）
        if ($this->typeResolver()->isRegistrable($typeNameOrClass)) {
            $this->typeResolver()->register($typeNameOrClass);
        }
    }

    /**
     * 解析类型字符串为结构化数据
     *
     * 支持两种语法：
     * - 后缀语法：`String![]!`（元素非空 + 列表非空）
     * - GraphQL SDL 语法：`[String!]!`
     *
     * @param string $typeString 类型字符串
     * @return array{baseName: string, elementNonNull: bool, isList: bool, listNonNull: bool} 解析结果
     */
    private function parseTypeString(string $typeString): array
    {
        $result = [
            'baseName' => $typeString,
            'elementNonNull' => false,
            'isList' => false,
            'listNonNull' => false,
        ];

        // 后缀语法：包含 []
        if (str_contains($typeString, '[]')) {
            $result['isList'] = true;
            // []! 后缀表示列表非空
            $result['listNonNull'] = str_ends_with($typeString, '[]!');
            // ![] 中缀表示元素非空
            $result['elementNonNull'] = str_contains($typeString, '![]');

            // 提取基础类型名：去除 []!、[]、尾部 !
            $baseName = $typeString;
            $baseName = str_replace('[]!', '', $baseName);
            $baseName = str_replace('[]', '', $baseName);
            $baseName = rtrim($baseName, '!');
            $result['baseName'] = $baseName;
        } elseif (preg_match('/^\[([^!\]]+)(!)?\](!)?$/', $typeString, $m)) {
            // GraphQL SDL 语法：[String!]!
            $result['isList'] = true;
            $result['baseName'] = $m[1];
            $result['elementNonNull'] = !empty($m[2]);
            $result['listNonNull'] = !empty($m[3]);
        } elseif (str_ends_with($typeString, '!')) {
            // 非列表，仅元素非空：String!
            $result['elementNonNull'] = true;
            $result['baseName'] = rtrim($typeString, '!');
        }

        return $result;
    }

    /**
     * 解析基础类型名为 GraphQL 类型实例
     *
     * 解析顺序：
     * 1. 内置标量（string、int、float、boolean、id、json）
     * 2. TypeRegistry 中已注册的类型
     * 3. 通过 TypeRegistry 映射的类名
     * 4. 直接注册（若可注册）
     * 5. 兜底返回 String
     *
     * @param string $typeName 类型名
     * @return Type GraphQL 类型实例
     */
    private function resolveBaseType(string $typeName): Type
    {
        $lowerName = strtolower($typeName);
        // 1. 内置标量
        $scalar = match ($lowerName) {
            'string' => Type::string(),
            'int' => Type::int(),
            'float' => Type::float(),
            'boolean' => Type::boolean(),
            'id' => $this->typeRegistry()->get('ID') ?? Type::id(),
            'json' => $this->typeRegistry()->get('JSON') ?? Type::string(),
            default => null,
        };

        if ($scalar !== null) {
            return $scalar;
        }

        // 2. TypeRegistry 中已注册的类型
        $fromRegistry = $this->typeRegistry()->get($typeName);
        if ($fromRegistry !== null) {
            return $fromRegistry;
        }

        // 3. 通过 TypeRegistry 映射的类名
        $className = $this->typeRegistry()->getClassName($typeName);
        if ($className !== null && $this->typeResolver()->isRegistrable($className)) {
            $this->typeResolver()->register($className);
            $fromRegistry = $this->typeRegistry()->get($typeName);
            if ($fromRegistry !== null) {
                return $fromRegistry;
            }
        }

        // 4. 直接注册（若可注册）
        if ($this->typeResolver()->isRegistrable($typeName)) {
            $this->typeResolver()->register($typeName);
            $fromRegistry = $this->typeRegistry()->get($typeName);
            if ($fromRegistry !== null) {
                return $fromRegistry;
            }
        }

        // 5. 兜底返回 String
        return Type::string();
    }

    /**
     * PHP 标量类型名映射为 GraphQL 标量类型名
     *
     * @param string $phpType PHP 类型名
     * @return string|null GraphQL 标量类型名；非标量返回 null
     */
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
