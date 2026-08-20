<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 标记一个 PHP interface 为 GraphQL InterfaceType
 *
 * 用法：
 * #[GraphqlInterface(name: 'Node', description: '节点接口')]
 * interface NodeInterface { ... }
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_INTERFACE)]
class GraphqlInterface extends Annotation
{
    public function __construct(
        public ?string $name = null,
        public ?string $description = null,
    ) {
    }
}