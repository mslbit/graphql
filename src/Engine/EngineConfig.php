<?php

declare(strict_types=1);

namespace Maiscraft\GraphQL\Engine;

use Maiscraft\GraphQL\Contract\CacheInterface;
use Maiscraft\GraphQL\Contract\ValidatorInterface;
use Maiscraft\GraphQL\Contract\LoggerInterface;
use Maiscraft\GraphQL\Contract\ContainerInterface;
use Maiscraft\GraphQL\Contract\EventDispatcherInterface;
use Maiscraft\GraphQL\Contract\RateLimiterInterface;

class EngineConfig
{
    public array $sources = [];
    public array $types = [];
    public array $scanPaths = [];
    public bool $debug = false;
    public int $maxQueryDepth = 15;
    public int $maxQueryComplexity = 1000;
    public int $rateLimitMaxAttempts = 100;
    public int $rateLimitDecaySeconds = 60;

    public ?ContainerInterface $container = null;
    public ?CacheInterface $cache = null;
    public ?ValidatorInterface $validator = null;
    public ?LoggerInterface $logger = null;
    public ?EventDispatcherInterface $eventDispatcher = null;
    public ?RateLimiterInterface $rateLimiter = null;

    public static function create(): self
    {
        return new self();
    }

    public function addSource(string $source): self
    {
        $this->sources[] = $source;
        return $this;
    }

    public function setSources(array $sources): self
    {
        $this->sources = $sources;
        return $this;
    }

    public function addType(string $type): self
    {
        $this->types[] = $type;
        return $this;
    }

    public function setTypes(array $types): self
    {
        $this->types = $types;
        return $this;
    }

    public function addScanPath(string $path): self
    {
        $this->scanPaths[] = $path;
        return $this;
    }

    public function setScanPaths(array $paths): self
    {
        $this->scanPaths = $paths;
        return $this;
    }

    public function setDebug(bool $debug): self
    {
        $this->debug = $debug;
        return $this;
    }

    public function setMaxQueryDepth(int $depth): self
    {
        $this->maxQueryDepth = $depth;
        return $this;
    }

    public function setMaxQueryComplexity(int $complexity): self
    {
        $this->maxQueryComplexity = $complexity;
        return $this;
    }

    public function setContainer(ContainerInterface $container): self
    {
        $this->container = $container;
        return $this;
    }

    public function setCache(CacheInterface $cache): self
    {
        $this->cache = $cache;
        return $this;
    }

    public function setValidator(ValidatorInterface $validator): self
    {
        $this->validator = $validator;
        return $this;
    }

    public function setLogger(LoggerInterface $logger): self
    {
        $this->logger = $logger;
        return $this;
    }

    public function setEventDispatcher(EventDispatcherInterface $eventDispatcher): self
    {
        $this->eventDispatcher = $eventDispatcher;
        return $this;
    }

    public function setRateLimiter(RateLimiterInterface $rateLimiter): self
    {
        $this->rateLimiter = $rateLimiter;
        return $this;
    }

    public function setRateLimit(int $maxAttempts, int $decaySeconds): self
    {
        $this->rateLimitMaxAttempts = $maxAttempts;
        $this->rateLimitDecaySeconds = $decaySeconds;
        return $this;
    }
}
