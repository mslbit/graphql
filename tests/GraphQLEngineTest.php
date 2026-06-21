<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Tests;

use PHPUnit\Framework\TestCase;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Driver\ClassScanner;
use Maiscraft\GraphQL\Driver\Driver;
use Maiscraft\GraphQL\Mapper\PhpTypeMapper;
use Maiscraft\GraphQL\TypeRegistry;
use Maiscraft\GraphQL\TypeResolver;
use Maiscraft\GraphQL\Metadata\MetadataInspector;
use Maiscraft\GraphQL\DefaultFieldResolver;
use Maiscraft\GraphQL\Default\SimpleContainer;
use Maiscraft\GraphQL\Annotation\Type;
use Maiscraft\GraphQL\Annotation\Field;
use Maiscraft\GraphQL\Annotation\Query;
use Maiscraft\GraphQL\Annotation\Mutation;
use Maiscraft\GraphQL\Annotation\Arg;
use Maiscraft\GraphQL\Contract\ResolverInterface;

class GraphQLEngineTest extends TestCase
{
    private ContainerInterface $container;
    private TypeRegistry $typeRegistry;
    private TypeResolver $typeResolver;
    private PhpTypeMapper $typeMapper;
    private MetadataInspector $inspector;

    protected function setUp(): void
    {
        $this->container = new SimpleContainer();
        $this->typeRegistry = new TypeRegistry();
        $this->container->set(TypeRegistry::class, $this->typeRegistry);
        $this->container->set(TypeResolver::class, new TypeResolver($this->container));
        $this->container->set(PhpTypeMapper::class, new PhpTypeMapper($this->container));

        $this->typeResolver = $this->container->get(TypeResolver::class);
        $this->typeMapper = $this->container->get(PhpTypeMapper::class);
        $this->inspector = new MetadataInspector();
    }

    public function testObjectTypeGeneration(): void
    {
        $this->typeResolver->register(StubPage::class);
        $objectType = $this->typeRegistry->get('StubPage');

        $this->assertNotNull($objectType);
        $this->assertEquals('StubPage', $objectType->name);

        $fields = $objectType->getFields();
        $this->assertArrayHasKey('id', $fields);
        $this->assertArrayHasKey('title', $fields);
        $this->assertArrayHasKey('slug', $fields);
        $this->assertArrayHasKey('is_published', $fields);
        $this->assertArrayHasKey('sections', $fields);
    }

    public function testHiddenFieldNotExposed(): void
    {
        $this->typeResolver->register(StubPage::class);
        $objectType = $this->typeRegistry->get('StubPage');

        $fields = $objectType->getFields();
        $this->assertArrayNotHasKey('data', $fields, '#[Field(hidden: true)] 的字段不应出现在 Schema 中');
    }

    public function testHiddenTypeNotExposed(): void
    {
        $this->assertFalse(
            $this->inspector->isGraphqlType(StubHiddenType::class),
            '#[Type(hidden: true)] 的类不应被识别为 GraphQL 类型'
        );

        $this->assertTrue(
            $this->inspector->isHiddenClass(StubHiddenType::class),
            '#[Type(hidden: true)] 的类应被识别为 hidden'
        );
    }

    public function testInputTypeGeneration(): void
    {
        $this->typeResolver->register(StubCreatePageInput::class, asInput: true);
        $inputType = $this->typeRegistry->get('StubCreatePageInputInput');

        $this->assertNotNull($inputType);
        $this->assertEquals('StubCreatePageInputInput', $inputType->name);

        $fields = $inputType->getFields();
        $this->assertArrayHasKey('title', $fields);
        $this->assertArrayHasKey('slug', $fields);
        $this->assertArrayHasKey('description', $fields);
    }

    public function testIsFieldMapping(): void
    {
        $this->typeResolver->register(StubPage::class);
        $objectType = $this->typeRegistry->get('StubPage');

        $fields = $objectType->getFields();
        $this->assertArrayHasKey('is_published', $fields, 'is* 方法应映射为 is_fieldname');
    }

    public function testDefaultFieldResolverWithIsField(): void
    {
        $resolver = new DefaultFieldResolver();
        $page = new StubPage([
            'id' => 1,
            'title' => 'Test',
            'status' => 'published',
        ]);

        $info = $this->createMock(\GraphQL\Type\Definition\ResolveInfo::class);
        $info->fieldName = 'is_published';

        $result = $resolver($page, [], null, $info);
        $this->assertTrue($result, 'is_published 应该返回 true');
    }

    public function testDefaultFieldResolverWithGetter(): void
    {
        $resolver = new DefaultFieldResolver();
        $page = new StubPage([
            'id' => 1,
            'title' => 'Test Page',
        ]);

        $info = $this->createMock(\GraphQL\Type\Definition\ResolveInfo::class);
        $info->fieldName = 'title';

        $result = $resolver($page, [], null, $info);
        $this->assertEquals('Test Page', $result);
    }

    public function testClassScannerParsesNamespaceFromFile(): void
    {
        $scanner = new ClassScanner();
        $testDir = sys_get_temp_dir() . '/graphql_test_' . uniqid();
        mkdir($testDir, 0777, true);

        file_put_contents($testDir . '/ScannerTestType.php', <<<'PHP'
<?php
namespace Maiscraft\GraphQL\Tests\Scanner;
use Maiscraft\GraphQL\Annotation\Type;
#[Type(description: '扫描测试')]
class ScannerTestType { public function getName(): string { return 'test'; } }
PHP
        );

        $result = $scanner->scanPath($testDir);

        require_once $testDir . '/ScannerTestType.php';
        $result2 = $scanner->scanPath($testDir);

        $this->assertNotEmpty($result2['types'], '应能扫描到 #[Type] 标注的类');

        array_map('unlink', glob($testDir . '/*'));
        rmdir($testDir);
    }

    public function testMetadataInspectorReadsTypeAnnotation(): void
    {
        $reflection = new \ReflectionClass(StubPage::class);
        $annotation = $this->inspector->readTypeAnnotation($reflection);

        $this->assertNotNull($annotation);
        $this->assertEquals('页面', $annotation->description);
    }

    public function testMetadataInspectorReadsFieldAnnotation(): void
    {
        $reflection = new \ReflectionClass(StubPage::class);
        $method = $reflection->getMethod('getId');
        $annotation = $this->inspector->readFieldAnnotation($method);

        $this->assertNotNull($annotation);
        $this->assertEquals('ID', $annotation->type);
    }

    public function testStubResolverImplementsInterface(): void
    {
        $this->assertTrue(
            $this->inspector->isHiddenClass(StubResolver::class) === false,
            'Resolver 不应该是 hidden 的'
        );

        $reflection = new \ReflectionClass(StubResolver::class);
        $this->assertTrue(
            $reflection->implementsInterface(ResolverInterface::class),
            'Resolver 应实现 ResolverInterface'
        );
    }
}

// ========== 测试桩类 ==========

#[Type(description: '页面')]
class StubPage extends \App\Domain\DataObject
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';

    #[Field(type: 'ID')]
    public function getId(): ?int
    {
        return $this->data['id'] ?? null;
    }

    public function getTitle(): string
    {
        return $this->data['title'] ?? '';
    }

    public function getSlug(): string
    {
        return $this->data['slug'] ?? '';
    }

    public function isPublished(): bool
    {
        return ($this->data['status'] ?? null) === self::STATUS_PUBLISHED;
    }

    #[Field(type: 'StubSection[]')]
    public function getSections(): array
    {
        return $this->data['sections'] ?? [];
    }

    #[Field(hidden: true)]
    public function getData(?string $key = null): mixed
    {
        return $key === null ? $this->data : ($this->data[$key] ?? null);
    }
}

#[Type(description: '区块')]
class StubSection extends \App\Domain\DataObject
{
    public function getId(): string
    {
        return $this->data['id'] ?? '';
    }

    public function getType(): string
    {
        return $this->data['type'] ?? '';
    }

    #[Field(type: 'String')]
    public function getProps(): array
    {
        return $this->data['props'] ?? [];
    }

    #[Field(type: 'StubSection[]')]
    public function getChildren(): array
    {
        return $this->data['children'] ?? [];
    }
}

class StubCreatePageInput extends \App\Domain\DataObject
{
    public function __construct(
        public readonly string $title,
        public readonly string $slug,
        public readonly ?string $description = null,
    ) {
        parent::__construct([
            'title' => $title,
            'slug' => $slug,
            'description' => $description,
        ]);
    }
}

#[Type(hidden: true)]
class StubHiddenType extends \App\Domain\DataObject
{
    public function getSecret(): string
    {
        return $this->data['secret'] ?? '';
    }
}

class StubResolver implements ResolverInterface
{
    #[Query(description: 'Get a page')]
    public function page(#[Arg(type: 'ID!')] string $id): ?StubPage
    {
        return null;
    }

    #[Mutation(description: 'Create page')]
    public function createPage(StubCreatePageInput $input): ?StubPage
    {
        return null;
    }
}
