<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * Getter 驱动的 Output 类型
 * 实现此接口的类，优先通过构造函数参数 + get*  is 方法生成 GraphQL Output 字段
 * 无 getter 的字段默认不暴露，除非显式使用 #[Field] 注解
 */
interface GetterDrivenOutput extends FieldExposable
{
}