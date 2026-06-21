<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
class Field
{
    public function __construct(
        public ?string $name = null,
        public ?string $type = null,
        public ?string $description = null,
        public bool $hidden = false,
    ) {}
}
