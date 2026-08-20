<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Driver;

use Maiscraft\GraphQL\Annotation\Query;
use Maiscraft\GraphQL\Annotation\Mutation;
use Maiscraft\GraphQL\Annotation\QueryMiddleware;
use Maiscraft\GraphQL\Annotation\FieldMiddleware;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Contract\ResolverInterface;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use ReflectionClass;
use ReflectionMethod;

/**
 * 类扫描器 —— 从目录路径中发现 GraphQL 类型、解析器和中间件
 *
 * 通过 PHP `token_get_all` 解析文件内容获取 namespace 和 class 声明，
 * 拼接为完整类名（FQCN），然后用反射检查注解。
 *
 * 四种扫描方法：
 * 1. `scanTypes()` — 发现 Type（`#[Type]`/`#[Interface]`/`#[Union]`）
 * 2. `scanResolvers()` — 发现 Resolver（实现 ResolverInterface 或含 `#[Query]`/`#[Mutation]` 方法）
 * 3. `scanQueryMiddlewares()` — 发现查询级中间件（`#[QueryMiddleware]`）
 * 4. `scanFieldMiddlewares()` — 发现字段级中间件（`#[FieldMiddleware]`）
 *
 * @see \Maiscraft\GraphQL\Engine\GraphQLEngine 引擎中调用扫描器
 * @see \Maiscraft\GraphQL\Driver\Driver 驱动中调用扫描器
 */
class ClassScanner
{
    private MetadataInspector $inspector;
    private ?ContainerInterface $container;

    public function __construct(?ContainerInterface $container = null)
    {
        $this->container = $container;
        $this->inspector = ($container !== null && $container->has(MetadataInspector::class))
            ? $container->get(MetadataInspector::class)
            : new MetadataInspector();
    }

    /**
     * 扫描 GraphQL 类型类
     *
     * 遍历路径下所有 PHP 文件，发现带 `#[Type]`/`#[Interface]`/`#[Union]` 注解的类。
     * 抽象类和 hidden 类自动跳过。
     *
     * @param array<string> $paths 目录路径列表
     * @return string[] 类型类名数组
     */
    public function scanTypes(array $paths): array
    {
        $types = [];

        foreach ($paths as $path) {
            if (!is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $className = $this->parseClassNameFromFile($file->getPathname());
                if ($className === null || !class_exists($className)) {
                    continue;
                }

                if ($this->isTypeClass($className)) {
                    $types[$className] = true;
                }
            }
        }

        return array_keys($types);
    }

    /**
     * 扫描 GraphQL Resolver 类
     *
     * 遍历路径下所有 PHP 文件，发现实现 ResolverInterface 或含 `#[Query]`/`#[Mutation]` 方法的类。
     * 抽象类和 hidden 类自动跳过。
     *
     * @param array<string> $paths 目录路径列表
     * @return string[] Resolver 类名数组
     */
    public function scanResolvers(array $paths): array
    {
        $resolvers = [];

        foreach ($paths as $path) {
            if (!is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $className = $this->parseClassNameFromFile($file->getPathname());
                if ($className === null || !class_exists($className)) {
                    continue;
                }

                if ($this->isResolverClass($className)) {
                    $resolvers[$className] = true;
                }
            }
        }

        return array_keys($resolvers);
    }

    /**
     * 从 PHP 文件内容中解析完整类名
     *
     * 使用 `token_get_all` 词法分析，读取 namespace 声明和
     * class/interface/trait/enum 声明拼接为 FQ?CN。
     *
     * @param string $filePath 文件路径
     * @return string|null 完整类名或 null（无法解析时）
     */
    private function parseClassNameFromFile(string $filePath): ?string
    {
        $content = file_get_contents($filePath);
        if ($content === false) {
            return null;
        }

        $namespace = null;
        $className = null;

        $tokens = token_get_all($content);

        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (!is_array($token)) {
                continue;
            }

            if ($token[0] === T_NAMESPACE) {
                $namespace = '';
                for ($j = $i + 1; $j < $count; $j++) {
                    $t = $tokens[$j];
                    if (is_array($t) && in_array($t[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                        $namespace .= $t[1];
                    } elseif ($t === ';' || $t === '{') {
                        break;
                    }
                }
            }

            if (in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $t = $tokens[$j];
                    if (is_array($t) && $t[0] === T_STRING) {
                        $className = $t[1];
                        break 2;
                    }
                }
            }
        }

        if ($className === null) {
            return null;
        }

        return $namespace !== null ? $namespace . '\\' . $className : $className;
    }

    private function isTypeClass(string $className): bool
    {
        try {
            $reflection = new ReflectionClass($className);
        } catch (\Throwable) {
            return false;
        }

        if ($reflection->isAbstract() || $this->inspector->isHiddenClass($className)) {
            return false;
        }

        return $this->inspector->isGraphqlType($className)
            || $this->inspector->isGraphqlInterface($className)
            || $this->inspector->isGraphqlUnion($className);
    }

    private function isResolverClass(string $className): bool
    {
        try {
            $reflection = new ReflectionClass($className);
        } catch (\Throwable) {
            return false;
        }

        if ($reflection->isAbstract() || $this->inspector->isHiddenClass($className)) {
            return false;
        }

        if ($reflection->implementsInterface(ResolverInterface::class)) {
            return true;
        }

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!empty($method->getAttributes(Query::class)) || !empty($method->getAttributes(Mutation::class))) {
                return true;
            }
        }

        return false;
    }

    /**
     * 扫描查询级中间件 —— 发现带 `#[QueryMiddleware]` 注解的类
     *
     * 遍历所有路径下的 PHP 文件，解析类名，检查是否有 `#[QueryMiddleware]` 注解。
     * 结果按优先级排序（asort），优先级越小越先执行。
     *
     * @param array<string> $paths 目录路径列表
     * @return array<string, int> 类名 => 优先级（已按优先级升序排序）
     */
    public function scanQueryMiddlewares(array $paths): array
    {
        $middlewares = [];

        foreach ($paths as $path) {
            if (!is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $className = $this->parseClassNameFromFile($file->getPathname());
                if ($className === null || !class_exists($className)) {
                    continue;
                }

                $reflection = new ReflectionClass($className);
                if ($reflection->isAbstract()) {
                    continue;
                }

                foreach ($reflection->getAttributes(QueryMiddleware::class) as $attr) {
                    $instance = $attr->newInstance();
                    $middlewares[$className] = $instance->priority;
                    break;
                }
            }
        }

        asort($middlewares);
        return $middlewares;
    }

    /**
     * 扫描字段级中间件 —— 发现带 `#[FieldMiddleware]` 注解的类
     *
     * 逻辑与 `scanQueryMiddlewares()` 相同，只是扫描 `#[FieldMiddleware]` 注解。
     *
     * @param array<string> $paths 目录路径列表
     * @return array<string, int> 类名 => 优先级（已按优先级升序排序）
     */
    public function scanFieldMiddlewares(array $paths): array
    {
        $middlewares = [];

        foreach ($paths as $path) {
            if (!is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $className = $this->parseClassNameFromFile($file->getPathname());
                if ($className === null || !class_exists($className)) {
                    continue;
                }

                $reflection = new ReflectionClass($className);
                if ($reflection->isAbstract()) {
                    continue;
                }

                foreach ($reflection->getAttributes(FieldMiddleware::class) as $attr) {
                    $instance = $attr->newInstance();
                    $middlewares[$className] = $instance->priority;
                    break;
                }
            }
        }

        asort($middlewares);
        return $middlewares;
    }
}
