<?php

namespace App\Infrastructure\Auth\Ownership;

use Illuminate\Contracts\Container\Container;
use LogicException;

/** Maps each OwnedResource to the resolver class its module registered. */
final class OwnershipRegistry
{
    /** @var array<string, class-string<OwnershipResolver>> */
    private array $resolvers = [];

    public function __construct(private readonly Container $container) {}

    /** @param class-string<OwnershipResolver> $resolver */
    public function register(OwnedResource $resource, string $resolver): void
    {
        $this->resolvers[$resource->value] = $resolver;
    }

    public function resolverFor(OwnedResource $resource): OwnershipResolver
    {
        $class = $this->resolvers[$resource->value]
            ?? throw new LogicException('No ownership resolver registered for '.$resource->value);

        return $this->container->make($class);
    }
}
