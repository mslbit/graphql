<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Resolver;

use GraphQL\Type\Definition\Type;
use Maiscraft\GraphQL\Annotation\Arg;
use Maiscraft\GraphQL\Annotation\Mutation;
use Maiscraft\GraphQL\Annotation\Query;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\Pagination\PaginationConstants;
use Maiscraft\GraphQL\ReflectionHelper;
use Maiscraft\GraphQL\Service\TypeRegistrationService;
use Maiscraft\GraphQL\TypeKind;

use Maiscraft\GraphQL\TypeResolver;
use ReflectionMethod;

/**
 * 参数解析器 —— 从方法参数构建 GraphQL args 配置
 *
 * 职责：
 * 遍历 Resolver 方法的参数，根据注解 → 反射 → 默认的优先级，
 * 为每个参数生成 GraphQL args 配置项（type + description + defaultValue）。
 *
 * 架构中的位置：
 * - 位于 Resolver 目录，由 RootFieldCollector 在构建字段配置时调用
 * - 从原 RootFieldConverter::buildArgs() 迁移而来，逻辑保持一致
 *
 * @see \Maiscraft\GraphQL\Collector\RootFieldCollector 调用此解析器的收集器
 * @see \Maiscraft\GraphQL\Resolver\ReturnTypeResolver 返回类型解析器（提供分页判断）
 */
class ArgResolver
{
    use ReflectionHelper;

    /** DI 容器，用于获取 PhpTypeMapper / TypeResolver 单例 */
    private ContainerInterface $container;

    /** 返回类型解析器，用于判断是否需要自动追加分页参数 */
    private ReturnTypeResolver $returnTypeResolver;

    /** 元数据检查器，用于判断隐藏类型 */
    private MetadataInspector $inspector;

    /** 类型注册服务，用于 ensureRegisteredByTypeName */
    private TypeRegistrationService $typeRegistrationService;

    /**
     * @param ContainerInterface $container DI 容器
     * @param ReturnTypeResolver $returnTypeResolver 返回类型解析器
     */
    public function __construct(ContainerInterface $container, ReturnTypeResolver $returnTypeResolver)
    {
        $this->container = $container;
        $this->returnTypeResolver = $returnTypeResolver;
        $this->inspector = $container->has(MetadataInspector::class)
            ? $container->get(MetadataInspector::class)
            : new MetadataInspector();
        $this->typeRegistrationService = new TypeRegistrationService($container, $this->inspector);
    }

    /**
     * 通过容器获取 PhpTypeMapper（单例）
     *
     * @return PhpTypeMapper PHP→GraphQL 类型映射器
     */
    private function typeMapper(): PhpTypeMapper
    {
        return $this->container->get(PhpTypeMapper::class);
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

     * 从方法参数构建 GraphQL args 配置
     *
     * 对每个参数：
     * 1. 读取 `#[Arg]` 注解（覆盖参数名、类型、描述）
     * 2. 确定参数的 GraphQL 类型：
     *    - `#[Arg(type:)]` 显式声明 → 用声明的类型
     *    - 参数类型是可注册的自定义类型 → 用对应的 Input/Enum 类型
     *    - 其他 → PhpTypeMapper 自动映射
     * 3. 保留默认值（如有）
     * 4. 如果返回类型以 "Pagination" 结尾且方法未声明分页参数，自动追加
     *
     * @param ReflectionMethod $method 方法反射
     * @return array<string, array> 参数名 => 参数配置
     */
    public function resolve(ReflectionMethod $method): array
    {
        $args = [];

        foreach ($method->getParameters() as $parameter) {
            $argAnnotation = null;
            foreach ($parameter->getAttributes(Arg::class) as $attr) {
                $argAnnotation = $attr->newInstance();
                break;
            }

            $argName = $argAnnotation?->name ?: $parameter->getName();
            $paramType = $parameter->getType();
            $namedType = $paramType !== null ? $this->unwrapToNamedType($paramType) : null;

            if ($argAnnotation?->type !== null && $argAnnotation->type !== '') {
                $this->typeRegistrationService->ensureRegisteredByTypeName($argAnnotation->type, asInput: true);
                $typeStr = $argAnnotation->type;
                if (!($paramType?->allowsNull() ?? true) && !str_ends_with($typeStr, '!')) {
                    $typeStr .= '!';
                }
                $gqlType = $this->typeMapper()->resolve($typeStr);
            } elseif ($namedType !== null && $this->typeResolver()->isRegistrable($namedType->getName())) {
                $className = $namedType->getName();
                $kind = $this->typeResolver()->resolve($className);
                $shortName = $this->typeResolver()->getShortName($className);
                $typeName = $kind === TypeKind::ENUM ? $shortName : $shortName . 'Input';
                $gqlType = $this->typeMapper()->resolve(
                    $typeName . (!$paramType->allowsNull() ? '!' : '')
                );
            } elseif ($this->isIdParameter($argName, $namedType)) {
                $nonNull = $paramType !== null && !$paramType->allowsNull();
                $gqlType = $this->typeMapper()->resolve('ID' . ($nonNull ? '!' : ''));
            } else {
                $gqlType = $this->typeMapper()->mapParameterType($paramType, $argAnnotation);
            }

            $args[$argName] = [
                'type' => $gqlType,
                'description' => $argAnnotation?->description ?? null,
            ];

            if ($parameter->isDefaultValueAvailable()) {
                $default = $parameter->getDefaultValue();
                if (is_array($default) && empty($default)) {
                    $args[$argName]['type'] = $this->makeNullable($args[$argName]['type']);
                } else {
                    $args[$argName]['defaultValue'] = $default;
                }
            }
        }

        $this->appendPaginationArgsIfNeeded($method, $args);

        return $args;
    }

    /**
     * 如果返回类型以 "Pagination" 结尾，自动追加分页参数
     *
     * 仅当方法签名中未声明 page/perPage 参数时才追加。
     * 默认值：page = 1, perPage = 15。
     *
     * @param ReflectionMethod $method 方法反射
     * @param array<string, array> $args 当前参数配置（引用传递）
     */
    private function appendPaginationArgsIfNeeded(ReflectionMethod $method, array &$args): void
    {
        $annotation = $this->inspector->readMethodAnnotation($method, Query::class)
            ?? $this->inspector->readMethodAnnotation($method, Mutation::class);
        if ($annotation === null) {
            return;
        }

        $returnTypeName = $this->returnTypeResolver->getReturnTypeName($method, $annotation);

        if (str_starts_with($returnTypeName, 'CursorPagination<')) {
            if (!isset($args['first'])) {
                $args['first'] = ['type' => Type::int(), 'defaultValue' => PaginationConstants::DEFAULT_PER_PAGE];
            }
            if (!isset($args['after'])) {
                $args['after'] = ['type' => Type::string(), 'defaultValue' => null];
            }
            return;
        }

        $isSimplePagination = str_starts_with($returnTypeName, 'SimplePagination<');
        $isPagination = str_ends_with($returnTypeName, PaginationConstants::SUFFIX);
        if (!$isSimplePagination && !$isPagination) {
            return;
        }

        if (!isset($args['page'])) {
            $args['page'] = ['type' => Type::int(), 'defaultValue' => PaginationConstants::DEFAULT_PAGE];
        }
        if (!isset($args['perPage']) && !isset($args['first'])) {
            $args['perPage'] = ['type' => Type::int(), 'defaultValue' => PaginationConstants::DEFAULT_PER_PAGE];
        }
    }

    private function makeNullable($type)
    {
        if ($type instanceof Type && $type instanceof \GraphQL\Type\Definition\NonNull) {
            return $type->getWrappedType();
        }
        return $type;
    }

    private function isIdParameter(string $argName, ?\ReflectionNamedType $namedType): bool
    {
        if ($namedType === null || $namedType->getName() !== 'int') {
            return false;
        }
        return $argName === 'id';
    }
}
