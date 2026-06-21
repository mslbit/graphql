<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL;

use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Type\JsonType;

/**
 * 类型注册表 — 纯管理
 * 只做 get/set/has/all，不做任何类型判断
 * 注册逻辑由 TypeResolver 负责
 */
class TypeRegistry
{
    private array $factories = [];
    private array $instances = [];
    private array $classNameMap = [];

    public function __construct()
    {
        $json = new JsonType();
        $this->instances['JSON'] = $json;
        $this->factories['JSON'] = fn() => $json;

        $this->registerBuiltInScalars();
    }

    private function registerBuiltInScalars(): void
    {
        $scalars = [
            'String' => fn() => Type::string(),
            'Int' => fn() => Type::int(),
            'Float' => fn() => Type::float(),
            'Boolean' => fn() => Type::boolean(),
            'ID' => fn() => Type::id(),
        ];

        foreach ($scalars as $name => $factory) {
            if (!isset($this->factories[$name])) {
                $this->factories[$name] = $factory;
            }
        }
    }

    /**
     * 注册类名映射（由 TypeResolver 调用）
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

    public function set(string $name, callable $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->instances[$name]);
    }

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

    public function has(string $name): bool
    {
        return isset($this->factories[$name]);
    }

    public function getClassName(string $shortName): ?string
    {
        return $this->classNameMap[$shortName] ?? null;
    }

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
