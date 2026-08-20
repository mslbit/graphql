<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * GraphQL 解析器标记接口
 *
 * 实现此接口的类被引擎识别为 GraphQL 解析器（Resolver）入口。
 * 扫描时仅收集实现了此接口的类作为 Resolver，忽略无关类。
 *
 * 架构中的位置：
 * - 位于 Contract 层，是引擎扫描 Resolver 的标记
 * - 引擎启动时扫描实现此接口的类，提取 #[Query]、#[Mutation]、#[Field] 注解
 * - 业务方通过实现此接口声明 Resolver 类
 *
 * 使用示例：
 * ```php
 * class UserResolver implements ResolverInterface {
 *     #[Query]
 *     public function user(int $id): UserOutput {
 *         return User::find($id)->toOutput();
 *     }
 *
 *     #[Mutation]
 *     public function createUser(CreateUserInput $input): UserOutput {
 *         return User::create($input->toArray())->toOutput();
 *     }
 * }
 * ```
 *
 * @see \Maiscraft\GraphQL\Annotation\Query 查询注解
 * @see \Maiscraft\GraphQL\Annotation\Mutation 变更注解
 * @see \Maiscraft\GraphQL\Annotation\Field 字段注解
 */
interface ResolverInterface
{
}
