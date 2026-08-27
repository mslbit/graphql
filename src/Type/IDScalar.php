<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Type;

use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\CustomScalarType;
use Maiscraft\GraphQL\Contract\IdCodecInterface;

class IDScalar extends CustomScalarType
{
    private IdCodecInterface $codec;

    public function __construct(IdCodecInterface $codec)
    {
        $this->codec = $codec;
        parent::__construct([
            'name' => 'ID',
            'description' => '自动加解密的 ID 标量（serialize=encode, parseValue=decode）',
            'serialize' => fn($value) => $this->serialize($value),
            'parseValue' => fn($value) => $this->parseValue($value),
            'parseLiteral' => fn($node) => $this->parseLiteral($node),
        ]);
    }

    public function serialize($value): mixed
    {
        if ($value === null) {
            return null;
        }
        return $this->codec->encode((int) $value);
    }


    public function parseValue($value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        return $this->codec->decode((string) $value);
    }

    public function parseLiteral($node, ?array $variables = null): mixed
    {
        if ($node instanceof StringValueNode) {
            if ($node->value === '') {
                return null;
            }
            return $this->codec->decode($node->value);
        }
        if ($node instanceof IntValueNode) {
            return $this->codec->decode((string) $node->value);
        }
        return null;
    }
}
