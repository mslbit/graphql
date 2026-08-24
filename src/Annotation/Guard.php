<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 认证驱动注解（支持标注在类与方法上）
 *
 * 指定当前字段使用哪个认证驱动（guard）进行身份验证。
 *
 * 语义：
 * - #[Guard('admin')] → 使用 admin guard 认证（后台管理）
 * - #[Guard('customer')] → 使用 customer guard 认证（前台客户）
 * - #[Guard] 或 #[Guard()] → 使用默认 guard 认证（等同 'admin'）
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class Guard extends Annotation
{
    public string $driver;

    public function __construct(string $driver = '')
    {
        $this->driver = $driver;
    }
}