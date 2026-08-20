<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 字段可暴露标记接口
 *
 * 实现此接口的类，其字段可通过 getter/setter/构造函数自动暴露到 GraphQL Schema。
 * 这是引擎识别「可暴露类型」的基础标记，所有 Input/Output 类型标记接口均继承自此。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是 Schema 生成器识别可暴露类型的根标记
 * - 引擎扫描实现此接口的类时，自动生成对应的 GraphQL 类型定义
 * - 子接口：ConstructorDrivenInput（Input 类型）、GetterDrivenOutput（Output 类型）
 *
 * 使用示例：
 * ```php
 * class UserDTO implements FieldExposable {
 *     public function __construct(
 *         private string $id,
 *         private string $name,
 *     ) {}
 *
 *     public function getId(): string { return $this->id; }
 *     public function getName(): string { return $this->name; }
 * }
 * // 引擎将自动生成 type UserDTO { id: String!, name: String! }
 * ```
 *
 * @see ConstructorDrivenInput 子接口，构造函数驱动的 Input 类型
 * @see GetterDrivenOutput 子接口，Getter 驱动的 Output 类型
 */
interface FieldExposable
{
}
