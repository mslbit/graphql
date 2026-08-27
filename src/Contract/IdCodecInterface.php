<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Contract;

interface IdCodecInterface
{
    public function encode(int $id): string;

    public function decode(string $encoded): int;

    public function decodeNullable(?string $encoded): ?int;
}