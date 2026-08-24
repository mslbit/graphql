<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 认证管理器注解（仅类级）
 *
 * 指定当前 Resolver 使用哪个 AuthManager 实现类。
 * 未标注时用容器默认的 AuthManagerInterface::class。
 *
 * 用法：
 * #[AuthManager(class: CustomAuthManager::class)]
 */
#[Attribute(Attribute::TARGET_CLASS)]
class AuthManager extends Annotation
{
    public function __construct(
        public string $class
    ) {}
}