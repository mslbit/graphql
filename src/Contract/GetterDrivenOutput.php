<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * Getter 驱动的 Output 类型标记接口
 *
 * 实现此接口的类，优先通过构造函数参数 + get* / is* 方法生成 GraphQL Output 字段。
 * 无 getter 的字段默认不暴露，除非显式使用 #[Field] 注解。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是 Schema 生成器识别 Output 类型的标记
 * - 继承 FieldExposable，表明字段可暴露到 GraphQL Schema
 * - 引擎扫描实现此接口的类时，读取 get* / is* 方法作为 Output 字段定义
 *
 * 使用示例：
 * ```php
 * class UserOutput implements GetterDrivenOutput {
 *     public function __construct(
 *         private string $id,
 *         private string $name,
 *         private bool $active,
 *     ) {}
 *
 *     // 暴露为字段 id: String!
 *     public function getId(): string { return $this->id; }
 *
 *     // 暴露为字段 name: String!
 *     public function getName(): string { return $this->name; }
 *
 *     // 暴露为字段 active: Boolean!（is* 方法映射为布尔字段）
 *     public function isActive(): bool { return $this->active; }
 * }
 * ```
 *
 * @see FieldExposable 父接口，标记字段可暴露
 * @see ConstructorDrivenInput 对应的 Input 类型标记接口
 * @see \Maiscraft\GraphQL\Annotation\Field 字段注解，用于显式控制暴露
 */
interface GetterDrivenOutput extends FieldExposable
{
}
