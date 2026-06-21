<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Error;

use GraphQL\Error\Error;

interface ErrorHandlerInterface
{
    public function handle(\Throwable $error): Error;
}
