<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\LoggerInterface;
use Psr\Log\NullLogger as PsrNullLogger;

class NullLogger extends PsrNullLogger implements LoggerInterface
{
}
