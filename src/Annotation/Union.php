<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 标记一个 PHP class 为 GraphQL UnionType
 *
 * 用法：
 * #[Union(name: 'SearchResult', description: '搜索结果联合类型')]
 * class SearchResultUnion { public function types(): array { ... } }
 */
#[Attribute(Attribute::TARGET_CLASS)]
class Union extends Annotation
{
    public function __construct(
        public ?string $name = null,
        public ?string $description = null,
    ) {
    }
}