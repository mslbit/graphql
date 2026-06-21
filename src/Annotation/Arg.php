<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

#[Attribute(Attribute::TARGET_PARAMETER)]
class Arg
{
    public function __construct(
        public string $name = '',
        public ?string $type = null,
        public ?string $description = null,
    ) {}
}
