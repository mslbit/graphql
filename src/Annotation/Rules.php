<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 属性级验证规则 — 标注在 InputType 的属性上
 *
 * 验证规则通过 ValidatorInterface（Hyperf ValidatorFactory）执行，
 * 支持 Laravel 风格的全部规则（required|unique:table,col|exists:... 等）。
 *
 * 用法：
 * #[Type(input: true)]
 * class ProductInput {
 *     #[Rules(['required', 'string', 'max:255'])]
 *     public string $title;
 *
 *     #[Rules(['required', 'numeric', 'min:0'])]
 *     public float $price;
 *
 *     #[Rules('required|email')]
 *     public string $email;
 * }
 *
 * 规则格式（两种都支持）：
 * - 数组格式（推荐）：['required', 'string', 'max:255'] — 支持 Rule 对象、闭包规则
 * - 管道格式：'required|string|max:255' — 简写，ValidatorFactory 内部会拆分
 *
 * 嵌套验证：当属性是另一个 InputType 时，递归验证其 #[Rules] 注解
 *
 * @see \Maiscraft\GraphQL\Support\ValidationHelper 读取此注解执行验证
 * @see \Maiscraft\GraphQL\Contract\ValidatorInterface 验证器接口（Hyperf ValidatorFactory 适配）
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
class Rules extends Annotation
{
    /**
     * @param array<string>|string|null $rules 验证规则（数组或管道分隔字符串）
     */
    public function __construct(
        public array|string|null $rules = null,
    ) {}
}
