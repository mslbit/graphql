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
 *
 * 认证与授权分离：
 * - #[Guard] 只负责「认证」：验证用户身份（用哪个 guard 检查登录态）
 * - #[Permission] 负责「授权」：检查已认证用户是否拥有特定权限
 *
 * 标注在 Resolver 类上时：作为该类所有字段的默认认证驱动。
 * 标注在 Resolver 方法上时：覆盖类级驱动。
 * 方法级优先于类级。
 *
 * @example
 * #[Guard('admin')]
 * class OrderResolver implements AuthResolverInterface {
 *     #[Query]
 *     public function orders(): array { ... }        // 使用 admin guard
 *
 *     #[Guard('customer')]
 *     #[Query]
 *     public function myOrders(): array { ... }      // 使用 customer guard
 * }
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class Guard extends Annotation
{
    /**
     * 认证驱动名称
     * 例如 'admin'、'customer'
     * 空字符串表示使用默认驱动（等同 'admin'）
     *
     * @var string
     */
    public string $driver;

    /**
     * @param string $driver 认证驱动名称
     */
    public function __construct(string $driver = '')
    {
        $this->driver = $driver;
    }
}
