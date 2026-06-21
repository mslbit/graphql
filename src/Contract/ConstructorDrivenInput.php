<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

/**
 * 构造函数驱动的 Input 类型
 * 实现此接口的类，优先通过构造函数参数生成 GraphQL Input 字段
 * 无构造函数参数时回退到 set* 方法
 */
interface ConstructorDrivenInput extends FieldExposable
{
}