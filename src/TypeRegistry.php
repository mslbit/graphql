<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL;

use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Contract\IdCodecInterface;
use Maiscraft\GraphQL\Type\IDScalar;
use Maiscraft\GraphQL\Type\JsonScalar;
use Maiscraft\GraphQL\Type\UploadScalar;

/**
 * 类型注册表 —— 纯管理已构建的 GraphQL Type 实例
 *
 * 只做 get/set/has/all，不做任何类型判断。
 * 注册逻辑由 TypeResolver 负责。
 *
 * 内部维护两个映射：
 * - `$factories`：类型名 => 工厂闭包（lazy 构建）
 * - `$instances`：类型名 => 已构建的 Type 实例（缓存）
 * - `$classNameMap`：GraphQL 类型名/短名 => PHP 类名（反向查找）
 *
 * 构造时自动注册内置标量：String、Int、Float、Boolean、ID、JSON、Upload
 *
 * @see \Maiscraft\GraphQL\TypeResolver 负责注册的解析器
 */
class TypeRegistry
{
    /** @var array<string, callable> 类型名 => 工厂闭包 */
    private array $factories = [];

    /** @var array<string, Type> 类型名 => 已构建实例（缓存） */
    private array $instances = [];

    /** @var array<string, string> GraphQL 类型名/短名 => PHP 类名 */
    private array $classNameMap = [];

    private ?ContainerInterface $container = null;

    public function __construct(?ContainerInterface $container = null)
    {
        $this->container = $container;

        $json = new JsonScalar();
        $this->instances['JSON'] = $json;
        $this->factories['JSON'] = fn() => $json;

        $upload = new UploadScalar();
        $this->instances['Upload'] = $upload;
        $this->factories['Upload'] = fn() => $upload;

        $this->registerBuiltInScalars();
        $this->registerFilterInput();
    }

    /**
     * 注册内置标量类型（String、Int、Float、Boolean、ID）
     */
    private function registerBuiltInScalars(): void
    {
        $scalars = [
            'String' => fn() => Type::string(),
            'Int' => fn() => Type::int(),
            'Float' => fn() => Type::float(),
            'Boolean' => fn() => Type::boolean(),
            'ID' => fn() => $this->resolveIDScalar(),
        ];

        foreach ($scalars as $name => $factory) {
            if (!isset($this->factories[$name])) {
                $this->factories[$name] = $factory;
            }
        }
    }

    private function resolveIDScalar(): Type
    {
        if ($this->container !== null && $this->container->has(IdCodecInterface::class)) {
            return new IDScalar($this->container->get(IdCodecInterface::class));
        }
        return Type::id();
    }

    /**
     * 注册内置过滤器输入类型 FilterInput
     *
     * 用于列表查询的 filters 参数，替代 JSON 类型。
     * 格式：[{field: "sku", value: "test", cond: "like"}, ...]
     */
    private function registerFilterInput(): void
    {
        $this->factories['FilterInput'] = fn() => new InputObjectType([
            'name' => 'FilterInput',
            'description' => '通用过滤器，field=字段名，value=比较值，cond=条件(eq/neq/gt/gte/lt/lte/like/llike/rlike/in/not_in/is_null/is_not_null/between/json_contains)',
            'fields' => [
                'field' => [
                    'type' => Type::nonNull(Type::string()),
                    'description' => '过滤字段名',
                ],
                'value' => [
                    'type' => Type::string(),
                    'description' => '比较值（标量字符串；in/not_in/between 用逗号分隔，如 "1,2,3"）',
                ],
                'cond' => [
                    'type' => Type::string(),
                    'description' => '条件类型，默认 eq',
                    'defaultValue' => 'eq',
                ],
            ],
        ]);
    }

    /**
     * 注册类名映射 —— 建立 GraphQL 类型名 ↔ PHP 类名的双向映射
     *
     * 由 TypeResolver::register() 调用。同时映射注解指定的名称和类短名。
     *
     * @param string $className PHP 类名
     * @param string|null $typeName GraphQL 类型名（null 时从注解或类短名推导）
     */
    public function mapClassName(string $className, ?string $typeName = null): void
    {
        $reflection = new \ReflectionClass($className);
        $shortName = $reflection->getShortName();

        $typeAnnotation = null;
        foreach ($reflection->getAttributes(\Maiscraft\GraphQL\Annotation\Type::class) as $attr) {
            $typeAnnotation = $attr->newInstance();
            break;
        }

        $resolvedTypeName = $typeName ?? (($typeAnnotation?->name) ?: $shortName);

        $this->classNameMap[$resolvedTypeName] = $className;
        if ($resolvedTypeName !== $shortName) {
            $this->classNameMap[$shortName] = $className;
        }
    }


    /**
     * 注册类型工厂 —— 设置 lazy 构建闭包
     *
     * @param string $name GraphQL 类型名
     * @param callable $factory 工厂闭包（返回 Type 实例）
     */
    public function set(string $name, callable $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->instances[$name]);
    }

    /**
     * 获取类型实例 —— lazy 构建 + 缓存
     *
     * 首次调用时执行工厂闭包构建实例并缓存，后续直接返回缓存。
     *
     * @param string $name GraphQL 类型名
     * @return Type|null Type 实例或 null（未注册时）
     */
    public function get(string $name): ?Type
    {
        if (isset($this->instances[$name])) {
            return $this->instances[$name];
        }

        if (!isset($this->factories[$name])) {
            return null;
        }

        $this->instances[$name] = $this->factories[$name]();
        return $this->instances[$name];
    }

    /**
     * 检查类型是否已注册
     *
     * @param string $name GraphQL 类型名
     * @return bool true 表示已注册
     */
    public function has(string $name): bool
    {
        return isset($this->factories[$name]);
    }

    /**
     * 通过 GraphQL 类型名/短名查找 PHP 类名
     *
     * @param string $shortName GraphQL 类型名或类短名
     * @return string|null PHP 类名或 null
     */
    public function getClassName(string $shortName): ?string
    {
        return $this->classNameMap[$shortName] ?? null;
    }

    /**
     * 获取所有已注册的类型实例
     *
     * @return Type[] Type 实例数组
     */
    public function all(): array
    {
        $result = [];
        foreach ($this->factories as $name => $_) {
            $type = $this->get($name);
            if ($type !== null) {
                $result[$name] = $type;
            }
        }
        return array_values($result);
    }
}
