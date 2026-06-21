<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Driver;

use Maiscraft\GraphQL\Annotation\Query;
use Maiscraft\GraphQL\Annotation\Mutation;
use Maiscraft\GraphQL\Contract\ResolverInterface;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use ReflectionClass;
use ReflectionMethod;

/**
 * 类扫描器
 * 从目录路径中发现 GraphQL 类型和解析器
 * 通过 PHP 文件内容解析 namespace 获取类名
 */
class ClassScanner
{
    private MetadataInspector $inspector;

    public function __construct()
    {
        $this->inspector = new MetadataInspector();
    }
    /**
     * 通过目录路径扫描类
     * 从 PHP 文件内容中解析 namespace 和 class 声明获取完整类名
     *
     * @param string $path 目录路径
     * @return array{types: string[], resolvers: string[]}
     */
    public function scanPath(string $path): array
    {
        if (!is_dir($path)) {
            return ['types' => [], 'resolvers' => []];
        }

        $types = [];
        $resolvers = [];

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

            $result = $this->inspectClass($className);
            if ($result->isType) {
                $types[$className] = true;
            }
            if ($result->isResolver) {
                $resolvers[$className] = true;
            }
        }

        return ['types' => $types, 'resolvers' => $resolvers];
    }

    /**
     * 批量扫描多个路径
     *
     * @param array<string> $paths 目录路径列表
     * @return array{types: string[], resolvers: string[]}
     */
    public function scanPaths(array $paths): array
    {
        $types = [];
        $resolvers = [];

        foreach ($paths as $path) {
            $result = $this->scanPath($path);
            $types = array_merge($types, $result['types']);
            $resolvers = array_merge($resolvers, $result['resolvers']);
        }

        return [
            'types' => array_keys($types),
            'resolvers' => array_keys($resolvers),
        ];
    }

    /**
     * 从 PHP 文件内容中解析完整类名
     * 读取 namespace 声明和 class/interface/trait/enum 声明拼接为 FQCN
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

    /**
     * 检查类是否为 GraphQL 类型或解析器
     */
    private function inspectClass(string $className): object
    {
        try {
            $reflection = new ReflectionClass($className);
        } catch (\Throwable) {
            return (object)['isType' => false, 'isResolver' => false];
        }

        if ($this->inspector->isHiddenClass($className)) {
            return (object)['isType' => false, 'isResolver' => false];
        }

        $isType = $this->inspector->isGraphqlType($className);

        $isResolver = $reflection->implementsInterface(ResolverInterface::class);

        if (!$isResolver) {
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (!empty($method->getAttributes(Query::class)) || !empty($method->getAttributes(Mutation::class))) {
                    $isResolver = true;
                    break;
                }
            }
        }

        return (object)['isType' => $isType, 'isResolver' => $isResolver];
    }
}
