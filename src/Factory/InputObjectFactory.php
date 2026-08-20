<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Factory;

use Maiscraft\GraphQL\Annotation\Rules;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Contract\ValidatorInterface;
use Maiscraft\GraphQL\ReflectionHelper;
use Maiscraft\GraphQL\Support\ValidationHelper;
use Maiscraft\GraphQL\TypeKind;
use Maiscraft\GraphQL\TypeResolver;

/**
 * Input 对象工厂 —— 从 GraphQL 输入数组构造 InputType 对象实例 + 自动 #[Rules] 验证
 *
 * 职责：
 * 1. 将 GraphQL 输入值（数组）转换为 PHP InputType 对象实例
 * 2. 自动处理 Enum 类型（通过 ReflectionEnum）
 * 3. 递归处理嵌套的自定义类型参数
 * 4. 自动执行 #[Rules] 注解验证
 *
 * 架构中的位置：
 * - 位于 Factory 目录，由 InvokeBuilder 在映射参数时调用
 * - 从原 RootFieldConverter::resolveArgValue() + constructFromArgs() + validateRulesIfPresent() 迁移而来
 *
 * 构造策略：
 * - value 为 null/空字符串 → 返回 null
 * - value 已经是 className 实例 → 直接返回
 * - className 是 Enum → 通过 ReflectionEnum 获取实例
 * - 其他 → 通过 constructFromArgs() 反射构造 + 递归嵌套
 *
 * 验证策略：
 * - 构造对象后，检查其属性是否有 #[Rules] 注解
 * - 有则自动调用 ValidationHelper::validateOrFail()
 * - 优先使用容器中的 ValidatorInterface（Hyperf ValidatorFactory），无则 SimpleValidator 兜底
 *

 * @see \Maiscraft\GraphQL\Resolver\InvokeBuilder 调用此工厂的构建器
 * @see \Maiscraft\GraphQL\Support\ValidationHelper 验证辅助工具
 */
class InputObjectFactory
{
    use ReflectionHelper;

    /** DI 容器，用于获取 TypeResolver 和 ValidatorInterface */
    private ContainerInterface $container;

    /**
     * @param ContainerInterface $container DI 容器
     */
    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    /**
     * 通过容器获取 TypeResolver（单例）
     *
     * @return TypeResolver 类型解析器
     */
    private function typeResolver(): TypeResolver
    {
        return $this->container->get(TypeResolver::class);
    }

    /**
     * 从 GraphQL 输入值构造 PHP 对象实例
     *
     * 构造策略：
     * 1. value 为 null/空字符串 → 返回 null
     * 2. value 已经是 className 实例 → 直接返回
     * 3. className 是 Enum → 通过 ReflectionEnum 获取实例
     * 4. 其他 → 通过 constructFromArgs() 构造对象
     *
     * @param string $className 目标 PHP 类名
     * @param mixed $value GraphQL 输入值
     * @return mixed 构造的 PHP 对象实例或 null
     */
    public function create(string $className, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_object($value) && $value instanceof $className) {
            return $value;
        }

        $kind = $this->typeResolver()->resolve($className);

        if ($kind === TypeKind::ENUM) {
            $reflection = new \ReflectionEnum($className);
            if ($reflection->isBacked()) {
                return ($className)::from($value);
            }
            return $reflection->getCase($value)->getValue();
        }

        return $this->constructFromArgs($className, (array) $value);
    }

    /**
     * 用反射从 args 数组构造对象实例
     *
     * 将 GraphQL 输入字段（snake_case）映射到构造函数参数（camelCase）。
     * 递归处理嵌套的自定义类型参数。
     * 构造完成后自动执行 #[Rules] 验证。
     *
     * @param string $className 要构造的类名
     * @param array $args GraphQL 输入字段数组
     * @return object 构造的对象实例
     */
    private function constructFromArgs(string $className, array $args): object
    {
        $reflection = new \ReflectionClass($className);
        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            $instance = $reflection->newInstance();
            $this->populateFields($className, $instance, $args, []);
            $this->validateRulesIfPresent($className, $instance, $reflection);
            return $instance;
        }

        $constructorArgs = [];
        $handledNames = [];
        foreach ($constructor->getParameters() as $param) {
            $handledNames[] = $param->getName();
            $handledNames[] = $this->camelToSnake($param->getName());
            $snakeName = $this->camelToSnake($param->getName());
            $value = $args[$snakeName] ?? $args[$param->getName()] ?? null;

            if ($value === null && $param->isDefaultValueAvailable()) {
                $constructorArgs[] = $param->getDefaultValue();
            } else {
                $paramType = $param->getType();
                $namedType = $paramType !== null ? $this->unwrapToNamedType($paramType) : null;

                if ($namedType !== null && $value !== null && $this->typeResolver()->isRegistrable($namedType->getName())) {
                    $constructorArgs[] = $this->create($namedType->getName(), $value);
                } else {
                    $constructorArgs[] = $value;
                }
            }
        }

        $instance = $reflection->newInstanceArgs($constructorArgs);
        $this->populateFields($className, $instance, $args, $handledNames);
        $this->validateRulesIfPresent($className, $instance, $reflection);

        return $instance;
    }

    /**
     * 构造完成后，将未被构造函数处理的输入字段设置到对象上。
     *
     * 优先用 setter 方法（含 __call 魔术方法），其次用 public 属性。
     */
    private function populateFields(string $className, object $instance, array $args, array $handledNames): void
    {
        $reflection = new \ReflectionClass($className);
        $hasMagicCall = $reflection->hasMethod('__call');

        foreach ($args as $key => $value) {
            if (in_array($key, $handledNames, true)) {
                continue;
            }

            $camelName = $this->snakeToCamel($key);
            $setter = 'set' . ucfirst($camelName);

            if ($reflection->hasMethod($setter)) {
                $instance->$setter($value);
                continue;
            }

            if ($hasMagicCall) {
                $instance->$setter($value);
                continue;
            }

            if ($reflection->hasProperty($key)) {
                $property = $reflection->getProperty($key);
                if ($property->isPublic()) {
                    $property->setValue($instance, $value);
                }
            }
        }

        if ($reflection->hasMethod('setPropAttr')) {
            $method = $reflection->getMethod('setPropAttr');
            if (!$method->isPublic()) {
                $method->setAccessible(true);
            }
            $method->invoke($instance);
        }
    }

    private function validateRulesIfPresent(string $className, object $instance, ?\ReflectionClass $reflection = null): void
    {
        $reflection = $reflection ?? new \ReflectionClass($className);
        $hasRules = false;
        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if (!empty($property->getAttributes(Rules::class))) {
                $hasRules = true;
                break;
            }
        }
        if (!$hasRules) {
            return;
        }

        $validator = $this->container->has(ValidatorInterface::class)
            ? $this->container->get(ValidatorInterface::class)
            : null;

        ValidationHelper::validateOrFail($instance, validator: $validator);
    }
}