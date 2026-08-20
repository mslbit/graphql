<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 构造函数驱动的 Input 类型标记接口
 *
 * 实现此接口的类，其 GraphQL Input 字段优先通过构造函数参数生成。
 * 无构造函数参数时回退到 set* 方法。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是 Schema 生成器识别 Input 类型的标记
 * - 继承 FieldExposable，表明字段可暴露到 GraphQL Schema
 * - 引擎扫描实现此接口的类时，读取构造函数参数作为 Input 字段定义
 *
 * 使用示例：
 * ```php
 * class CreateUserInput implements ConstructorDrivenInput {
 *     public function __construct(
 *         public string $name,
 *         public string $email,
 *         public ?int $age = null,
 *     ) {}
 * }
 * // 引擎将生成 Input 类型：
 * // input CreateUserInput { name: String!, email: String!, age: Int }
 * ```
 *
 * @see FieldExposable 父接口，标记字段可暴露
 * @see GetterDrivenOutput 对应的 Output 类型标记接口
 */
interface ConstructorDrivenInput extends FieldExposable
{
}
