<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL;

/**
 * 反射工具 trait
 *
 * 消除 Converter/Mapper 间的重复代码，提供反射操作的通用工具方法。
 *
 * 架构中的位置：
 * - 位于引擎根命名空间，是 Converter/Mapper 共享的工具 trait
 * - 提供 camelCase↔snake_case 转换、构造函数参数提取、类型解包等工具方法
 * - 框架无关，纯反射操作，无副作用
 *
 * 提供的方法：
 * - camelToSnake()：camelCase 转 snake_case（如 userName → user_name）
 * - getConstructorParams()：获取类构造函数的参数列表
 * - unwrapToNamedType()：从 ReflectionType 解包为 ReflectionNamedType（处理联合类型）
 *
 * 使用示例：
 * ```php
 * class MyMapper {
 *     use ReflectionHelper;
 *
 *     public function process(string $className): void {
 *         $reflection = new \ReflectionClass($className);
 *         $params = $this->getConstructorParams($reflection);
 *         // ...
 *     }
 * }
 * ```
 *
 * @see \Maiscraft\GraphQL\Mapper\PhpTypeMapper 使用此 trait 的类型映射器
 */
trait ReflectionHelper
{
    /**
     * camelCase 字符串转 snake_case
     *
     * 如 `userName` → `user_name`，`isActive` → `is_active`。
     *
     * @param string $input camelCase 字符串
     * @return string snake_case 字符串
     */
    private function camelToSnake(string $input): string
    {
        return strtolower(preg_replace('/[A-Z]/', '_$0', lcfirst($input)));
    }

    /**
     * snake_case 字符串转 camelCase
     *
     * 如 `user_name` → `userName`，`is_active` → `isActive`。
     */
    private function snakeToCamel(string $input): string
    {
        return lcfirst(str_replace('_', '', ucwords($input, '_')));
    }

    /**
     * 获取类构造函数的参数列表
     *
     * 无构造函数时返回空数组。
     *
     * @param \ReflectionClass $reflection 反射类
     * @return array<int, \ReflectionParameter> 构造函数参数列表
     */
    private function getConstructorParams(\ReflectionClass $reflection): array
    {
        // 使用 null 安全运算符：无构造函数时 getConstructor() 返回 null
        $constructor = $reflection->getConstructor();
        return $constructor?->getParameters() ?? [];
    }

    /**
     * 从 ReflectionType 解包为 ReflectionNamedType
     *
     * 处理联合类型（如 `string|null`）：返回第一个非 null 的命名类型。
     * 已是命名类型则直接返回。
     * 无法解包（如交集类型）返回 null。
     *
     * @param \ReflectionType $type 反射类型
     * @return \ReflectionNamedType|null 命名类型；无法解包返回 null
     */
    private function unwrapToNamedType(\ReflectionType $type): ?\ReflectionNamedType
    {
        if ($type instanceof \ReflectionNamedType) {
            return $type;
        }
        if ($type instanceof \ReflectionUnionType) {
            foreach ($type->getTypes() as $t) {
                if ($t instanceof \ReflectionNamedType && $t->getName() !== 'null') {
                    return $t;
                }
            }
        }
        return null;
    }

    /**
     * 从 GraphQL 类型字符串中提取基础类型名
     *
     * 去除列表标记（`[]`）、非空标记（`!`）和 GraphQL SDL 列表语法（`[Type!]!`），
     * 返回纯类型名。
     *
     * 示例：
     * - `"[User!]!"` → `"User"`
     * - `"User!"` → `"User"`
     * - `"UserInput"` → `"UserInput"`
     * - `"String[]!"` → `"String"`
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
}
