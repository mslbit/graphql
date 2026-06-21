<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Error;

use GraphQL\Error\Error;

class GraphQLError extends Error
{
    public function __construct(
        string $message,
        string $code = 'INTERNAL_ERROR',
        array $extensions = [],
        ?array $locations = null,
        ?array $path = null
    ) {
        $extensions['code'] = $code;
        parent::__construct($message, null, null, $locations, $path, null, $extensions);
    }

    public function getErrorCode(): string
    {
        return $this->getExtensions()['code'] ?? 'INTERNAL_ERROR';
    }

    public function getExtensions(): array
    {
        return parent::getExtensions() ?? [];
    }

    public function toArray(): array
    {
        return $this->jsonSerialize();
    }

    public static function validation(string $message, ?string $field = null): self
    {
        return new self(
            $message,
            'VALIDATION_ERROR',
            ['field' => $field]
        );
    }

    public static function unauthorized(string $message = 'Unauthorized'): self
    {
        return new self(
            $message,
            'UNAUTHORIZED'
        );
    }

    public static function rateLimited(string $message = 'Too many requests'): self
    {
        return new self(
            $message,
            'RATE_LIMITED'
        );
    }
}
