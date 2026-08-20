<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 标记一个类为字段级中间件 — 自动注册到字段解析管道
 *
 * 用法：
 * #[FieldMiddleware(priority: 50)]
 * class MyFieldMiddleware implements FieldMiddlewareInterface { ... }
 *
 * 引擎按扫描路径发现此类后，通过容器解析并追加到字段级中间件管道
 * （在引擎内置字段中间件之后执行）
 */
#[Attribute(Attribute::TARGET_CLASS)]
class FieldMiddleware extends Annotation
{
    /**
     * @param int $priority 执行优先级（越小越先执行），同优先级按类名排序
     */
    public function __construct(
        public int $priority = 100,
    ) {}
}