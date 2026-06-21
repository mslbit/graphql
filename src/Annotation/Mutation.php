<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
class Mutation
{
    public function __construct(
        public string $name = '',
        public string $description = '',
        public ?string $type = null,
    ) {}
}
