<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * Field 注解 —— 标记类成员为 GraphQL 字段
 *
 * 可标注在方法、属性、构造函数参数上。用于覆盖默认的字段名、类型、描述，或隐藏字段。
 *
 * 字段方向控制：
 * - 默认：Input + Output 都有
 * - `readonly: true` → 仅 Output（系统生成字段，如 slug、created_at）
 * - `writeonly: true` → 仅 Input（写入字段，如 password、category_ids）
 * - `view: ['list']` → 仅在指定视图中输出（如 ProductList、ProductDetail）
 *
 * 用法：
 * ```php
 * #[Type]
 * class Product extends EntityObject {
 *     #[Field]
 *     public string $name;
 *
 *     #[Field(readonly: true)]
 *     public string $slug;
 *
 *     #[Field(readonly: true, view: ['detail'])]
 *     public ?string $description;
 *
 *     #[Field(writeonly: true, type: '[ID!]')]
 *     public array $category_ids = [];
 * }
 * ```
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
class Field extends Annotation
{
    /**
     * @param string|null $name 覆盖字段名（默认由 class 成员名推导）
     * @param string|null $type 覆盖字段 GraphQL 类型（默认由 PHP 类型推导）
     * @param string|null $description 字段描述
     * @param bool $hidden 是否从 Schema 隐藏该字段
     * @param bool $readonly 仅 Output（排除 Input）
     * @param bool $writeonly 仅 Input（排除 Output）
     * @param array<string> $view 视图限定（空=所有视图，非空=仅指定视图的 Output 类型）
     */
    public function __construct(
        public ?string $name = null,
        public ?string $type = null,
        public ?string $description = null,
        public bool $hidden = false,
        public bool $readonly = false,
        public bool $writeonly = false,
        public array $view = [],
    ) {}
}
