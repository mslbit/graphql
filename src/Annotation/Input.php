<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * Input 注解 —— 控制字段在 Input 类型中的行为
 *
 * 可标注在属性、方法、构造函数参数上。
 *
 * 用法：
 * ```php
 * // 从 Input 类型中排除该字段（只读/计算字段）
 * #[Input(exclude: true)]
 * public array $available_locales = [];
 *
 * // 标记为可选（即使 PHP 类型非空）
 * #[Input(required: false)]
 * public ?PriceInfo $price = null;
 * ```
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::TARGET_PARAMETER)]
class Input extends Annotation
{
    /**
     * @param bool $exclude 是否从 Input 类型中排除该字段
     * @param bool|null $required 是否必填（null=自动推断，true=必填，false=可选）
     */
    public function __construct(
        public bool $exclude = false,
        public ?bool $required = null,
    ) {}
}
