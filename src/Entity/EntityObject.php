<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Entity;

use Maiscraft\GraphQL\Annotation\Type;

#[Type]
abstract class EntityObject
{
    public static function fromArray(array $data): static
    {
        $instance = new static();
        $reflection = new \ReflectionClass($instance);

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
            $key = $prop->getName();
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $value = $data[$key];
            if ($value === null) {
                if ($prop->getType()?->allowsNull()) {
                    $prop->setValue($instance, null);
                }
                continue;
            }
            $prop->setValue($instance, self::castValue($prop, $value));
        }

        return $instance;
    }

    public function toArray(): array
    {
        $result = [];
        $reflection = new \ReflectionClass($this);

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
            $key = $prop->getName();
            if (!isset($this->$key)) {
                continue;
            }
            $value = $this->$key;
            $result[$key] = $value instanceof EntityObject
                ? $value->toArray()
                : (is_array($value)
                    ? array_map(fn($v) => $v instanceof EntityObject ? $v->toArray() : $v, $value)
                    : $value);
        }

        return $result;
    }


    private static function castValue(\ReflectionProperty $prop, mixed $value): mixed
    {
        if (!$prop->hasType() || !($type = $prop->getType()) instanceof \ReflectionNamedType) {
            return $value;
        }

        $typeName = $type->getName();

        if (enum_exists($typeName)) {
            return $value instanceof \UnitEnum ? $value : $typeName::from($value);
        }

        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }

        return match ($typeName) {
            'int' => (int) $value,
            'float' => (float) $value,
            'string' => (string) $value,
            'bool' => (bool) $value,
            'array' => (array) $value,
            default => $value,
        };
    }
}
