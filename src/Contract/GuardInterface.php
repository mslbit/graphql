<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

interface GuardInterface
{
    public function check(array $abilities): bool;
}
