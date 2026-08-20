<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL;

/**
 * PHP 类型分类枚举
 * 通过 ReflectionClass 一次判断，收敛所有 enum_exists/class_exists/interface_exists 逻辑
 */
enum TypeKind: string
{
    /** PHP 标量类型（int/string/float/bool/array） */
    case SCALAR = 'scalar';
    /** PHP 8.1+ enum */
    case ENUM = 'enum';
    /** 普通 PHP class → GraphQL ObjectType */
    case OBJECT = 'object';
    /** 普通 PHP class → GraphQL InputObjectType */
    case INPUT_OBJECT = 'input_object';
    /** PHP interface → GraphQL InterfaceType */
    case INTERFACE = 'interface';
    /** PHP class → GraphQL UnionType */
    case UNION = 'union';
}
