<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Engine;

use GraphQL\Error\DebugFlag;
use GraphQL\GraphQL;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\QueryDepth;
use GraphQL\Validator\Rules\QueryComplexity;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Default\InMemoryCache;
use Maiscraft\GraphQL\Default\SimpleContainer;
use Maiscraft\GraphQL\Default\SimpleEventDispatcher;
use Maiscraft\GraphQL\Default\SimpleRateLimiter;
use Maiscraft\GraphQL\Default\SimpleValidator;
use Maiscraft\GraphQL\Default\NullLogger;
use Maiscraft\GraphQL\DefaultFieldResolver;
use Maiscraft\GraphQL\Driver\Driver;
use Maiscraft\GraphQL\Error\ErrorHandler;
use Maiscraft\GraphQL\Middleware\MiddlewarePipeline;
use Maiscraft\GraphQL\Middleware\Builtins\CacheMiddleware;
use Maiscraft\GraphQL\Middleware\Builtins\LoggingMiddleware;
use Maiscraft\GraphQL\Middleware\Builtins\RateLimitMiddleware;
use Maiscraft\GraphQL\Middleware\Builtins\SecurityMiddleware;
use Maiscraft\GraphQL\Middleware\Builtins\ValidationMiddleware;

class GraphQLEngine
{
    private EngineConfig $config;
    private Driver $driver;
    private Schema $schema;
    private ContainerInterface $container;
    private MiddlewarePipeline $middlewarePipeline;
    private ErrorHandler $errorHandler;

    public function __construct(EngineConfig $config)
    {
        $this->config = $config;
        $this->container = $config->container ?? new SimpleContainer();

        $cache = $config->cache ?? new InMemoryCache();
        $validator = $config->validator ?? new SimpleValidator();
        $logger = $config->logger ?? new NullLogger();
        $eventDispatcher = $config->eventDispatcher ?? new SimpleEventDispatcher();
        $rateLimiter = $config->rateLimiter ?? new SimpleRateLimiter();

        $this->errorHandler = new ErrorHandler($logger);

        $this->middlewarePipeline = new MiddlewarePipeline();
        $this->middlewarePipeline->add(new LoggingMiddleware($logger));
        $this->middlewarePipeline->add(new RateLimitMiddleware($rateLimiter, $config->rateLimitMaxAttempts, $config->rateLimitDecaySeconds));
        $this->middlewarePipeline->add(new SecurityMiddleware(
            $this->container->has(\Maiscraft\GraphQL\Contract\GuardInterface::class)
                ? $this->container->get(\Maiscraft\GraphQL\Contract\GuardInterface::class)
                : null
        ));
        $this->middlewarePipeline->add(new ValidationMiddleware($validator));
        $this->middlewarePipeline->add(new CacheMiddleware($cache));

        $this->driver = new Driver($this->container);
        $this->schema = $this->driver->buildSchema(
            resolvers: $config->sources,
            types: $config->types,
            scanPaths: $config->scanPaths
        );
    }

    public function execute(string $query, array $variables = [], ?string $operationName = null): array
    {
        $validationRules = DocumentValidator::defaultRules();

        if ($this->config->maxQueryDepth > 0) {
            $validationRules[] = new QueryDepth($this->config->maxQueryDepth);
        }
        if ($this->config->maxQueryComplexity > 0) {
            $validationRules[] = new QueryComplexity($this->config->maxQueryComplexity);
        }

        $result = GraphQL::executeQuery(
            schema: $this->schema,
            source: $query,
            variableValues: $variables,
            operationName: $operationName,
            fieldResolver: new DefaultFieldResolver(),
            validationRules: $validationRules,
        );

        return $result->toArray($this->config->debug ? DebugFlag::INCLUDE_DEBUG_MESSAGE : DebugFlag::NONE);
    }

    public function getSchema(): Schema
    {
        return $this->schema;
    }

    public function getDriver(): Driver
    {
        return $this->driver;
    }

    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }
}
