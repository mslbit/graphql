<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class Type
{
    public function __construct(
        public string $name = '',
        public string $description = '',
        public string $as = '',
        public bool $hidden = false,
    ) {}
}
