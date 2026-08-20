<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Annotation;

use Attribute;

/**
 * 标记一个类为查询级中间件 — 自动注册到引擎管道
 *
 * 用法：
 * #[QueryMiddleware]
 * class BodyHashMiddleware implements MiddlewareInterface { ... }
 *
 * 引擎按扫描路径发现此类后，通过容器解析并追加到查询级中间件管道
 * （在引擎内置中间件之后执行）
 */
#[Attribute(Attribute::TARGET_CLASS)]
class QueryMiddleware extends Annotation
{
    /**
     * @param int $priority 执行优先级（越小越先执行），同优先级按类名排序
     */
    public function __construct(
        public int $priority = 100,
    ) {}
}