<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Default;

use Maiscraft\GraphQL\Contract\IdCodecInterface;

final class NoopIdCodec implements IdCodecInterface
{
    public function encode(int $id): string
    {
        return (string) $id;
    }

    public function decode(string $encoded): int
    {
        return (int) $encoded;
    }

    public function decodeNullable(?string $encoded): ?int
    {
        if ($encoded === null || $encoded === '') {
            return null;
        }
        return (int) $encoded;
    }
}