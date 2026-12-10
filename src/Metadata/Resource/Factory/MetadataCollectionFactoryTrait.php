<?php

/*
 * This file is part of the API Platform project.
 *
 * (c) Kévin Dunglas <dunglas@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ApiPlatform\Metadata\Resource\Factory;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\GraphQl\Operation as GraphQlOperation;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\McpResource;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\Metadata\Metadata;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\Metadata\Parameters;
use ApiPlatform\Metadata\Util\CamelCaseToSnakeCaseNameConverter;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorResolverInterface;

/**
 * @internal
 *
 * This trait shares the common logic between attributes and Laravel concerns factories
 *
 * @author Antoine Bluchet <soyuka@gmail.com>
 * @author Kévin Dunglas <kevin@dunglas.dev>
 */
trait MetadataCollectionFactoryTrait
{
    use OperationDefaultsTrait;

    public function __construct(private readonly ?ResourceMetadataCollectionFactoryInterface $decorated = null, ?LoggerInterface $logger = null, array $defaults = [], private readonly bool $graphQlEnabled = false, private readonly ?ClassDiscriminatorResolverInterface $classDiscriminatorResolver = null)
    {
        $this->logger = $logger ?? new NullLogger();
        $this->defaults = $defaults;
        $this->camelCaseToSnakeCaseNameConverter = new CamelCaseToSnakeCaseNameConverter();
    }

    private function isResourceMetadata(string $name): bool
    {
        return is_a($name, ApiResource::class, true) || is_subclass_of($name, HttpOperation::class) || is_subclass_of($name, GraphQlOperation::class) || is_a($name, Parameter::class, true) || is_a($name, McpTool::class, true) || is_a($name, McpResource::class, true);
    }

    /**
     * Builds resource operations to support:
     * Resource
     * Get
     * Post
     * Resource
     * Get
     * In the future, we will be able to use nested attributes (https://wiki.php.net/rfc/new_in_initializers).
     *
     * @param array<Metadata|Parameter> $metadataCollection
     *
     * @return ApiResource[]
     */
    private function buildResourceOperations(array $metadataCollection, string $resourceClass, array $resources = []): array
    {
        $shortName = (false !== $pos = strrpos($resourceClass, '\\')) ? substr($resourceClass, $pos + 1) : $resourceClass;
        $index = -1;
        $operationPriority = 0;
        $hasApiResource = false;
        $globalParameters = new Parameters();

        foreach ($metadataCollection as $metadata) {
            if ($metadata instanceof Parameter) {
                if (!$k = $metadata->getKey()) {
                    throw new RuntimeException('Parameter "key" is mandatory when used on a class.');
                }
                $globalParameters = $globalParameters->with($k, $metadata);
                continue;
            }

            if ($metadata instanceof ApiResource) {
                $hasApiResource = true;
                $resource = $this->getResourceWithDefaults($resourceClass, $shortName, $metadata);
                $operations = [];
                foreach ($resource->getOperations() ?? new Operations() as $operation) {
                    [$key, $operation] = $this->getOperationWithDefaults($resource, $operation);
                    $this->assertOperationNameIsUnique($operations, $key, $resourceClass);
                    $operations[$key] = $operation;
                }
                if ($operations) {
                    $resource = $resource->withOperations(new Operations($operations));
                }

                if ($mcp = $resource->getMcp()) {
                    $processedMcp = [];
                    foreach ($mcp as $key => $mcpOperation) {
                        if (null === $mcpOperation->getName()) {
                            $mcpOperation = $mcpOperation->withName($key);
                        }

                        [, $mcpOperation] = $this->getOperationWithDefaults($resource, $mcpOperation);
                        $processedMcp[$key] = $mcpOperation;
                    }
                    $resource = $resource->withMcp($processedMcp);
                }

                $resources[++$index] = $resource;
                continue;
            }

            if ($metadata instanceof GraphQlOperation) {
                if (-1 === $index) {
                    $resources[++$index] = $this->getResourceWithDefaults($resourceClass, $metadata->getShortName() ?? $shortName, new ApiResource());
                }
                [$key, $operation] = $this->getOperationWithDefaults($resources[$index], $metadata);
                $graphQlOperations = $resources[$index]->getGraphQlOperations();
                $this->assertGraphQlOperationNameIsUnique($graphQlOperations ?? [], $key, $resourceClass);
                $graphQlOperations[$key] = $operation;
                $resources[$index] = $resources[$index]->withGraphQlOperations($graphQlOperations);
                continue;
            }

            if ($metadata instanceof McpTool || $metadata instanceof McpResource) {
                if (-1 === $index) {
                    $resources[++$index] = $this->getResourceWithDefaults($resourceClass, $metadata->getShortName() ?? $shortName, new ApiResource())->withOperations(new Operations());
                }
                [$key, $operation] = $this->getOperationWithDefaults($resources[$index], $metadata);
                $mcp = $resources[$index]->getMcp() ?? [];
                $mcp[$key] = $operation;
                $resources[$index] = $resources[$index]->withMcp($mcp);
                continue;
            }

            if (!is_subclass_of($metadata, HttpOperation::class) && !is_subclass_of($metadata, GraphQlOperation::class)) {
                continue;
            }

            if (
                -1 === $index
                || $this->hasSameOperation($resources[$index], $metadata::class, $metadata)
                || (!$hasApiResource && null !== $metadata->getShortName() && $metadata->getShortName() !== $resources[$index]->getShortName())
            ) {
                $resources[++$index] = $this->getResourceWithDefaults($resourceClass, $metadata->getShortName() ?? $shortName, new ApiResource());
            }

            [$key, $operation] = $this->getOperationWithDefaults($resources[$index], $metadata);
            if (null === $operation->getPriority()) {
                $operation = $operation->withPriority(++$operationPriority);
            }
            $operations = $resources[$index]->getOperations() ?? new Operations();
            $this->assertOperationNameIsUnique(iterator_to_array($operations), $key, $resourceClass);
            $resources[$index] = $resources[$index]->withOperations($operations->add($key, $operation));
        }

        // Loop again and set default operations if none where found
        foreach ($resources as $index => $resource) {
            if (\count($globalParameters) > 0) {
                $resources[$index] = $resource = $this->mergeOperationParameters($resource, $globalParameters);
            }

            if (null === $resource->getOperations()) {
                $operations = [];
                foreach ($this->getDefaultHttpOperations($resource) as $operation) {
                    [$key, $operation] = $this->getOperationWithDefaults($resource, $operation, true);
                    $operations[$key] = $operation;
                }
                $resources[$index] = $resource = $resource->withOperations(new Operations($operations));
            }

            if ($parameters = $resource->getParameters()) {
                $operations = [];
                foreach ($resource->getOperations() ?? [] as $i => $operation) {
                    $operations[$i] = $this->mergeOperationParameters($operation, $parameters);
                }
                $resources[$index] = $resource = $resource->withOperations(new Operations($operations)); // @phpstan-ignore-line
            }

            if (!$this->graphQlEnabled) {
                continue;
            }

            $graphQlOperations = $resource->getGraphQlOperations();
            if (null === $graphQlOperations) {
                if (!$hasApiResource) {
                    $resources[$index] = $resources[$index]->withGraphQlOperations([]);
                    continue;
                }

                if (0 !== $index) {
                    continue;
                }

                if (!$this->isPolymorphicResource($resourceClass, $this->classDiscriminatorResolver)) {
                    // Add default GraphQL operations on the first resource
                    $resources[$index] = $this->addDefaultGraphQlOperations($resources[$index]);
                    continue;
                }

                $resources[$index] = $resources[$index]->withGraphQlOperations([]);
            } elseif ($this->isPolymorphicResource($resourceClass, $this->classDiscriminatorResolver)) {
                $this->assertPolymorphicGraphQlOperations($graphQlOperations, $resourceClass);
            }

            $resources[$index] = $this->completeGraphQlOperations($resources[$index]);
            $graphQlOperations = $resources[$index]->getGraphQlOperations();

            $graphQlOperationsWithDefaults = [];
            foreach ($graphQlOperations as $operation) {
                [$key, $operation] = $this->getOperationWithDefaults($resource, $operation);
                if ($parameters) {
                    $operation = $this->mergeOperationParameters($operation, $parameters);
                }

                $this->assertGraphQlOperationNameIsUnique($graphQlOperationsWithDefaults, $key, $resourceClass);
                $graphQlOperationsWithDefaults[$key] = $operation;
            }

            $resources[$index] = $resources[$index]->withGraphQlOperations($graphQlOperationsWithDefaults);
        }

        return $this->deduplicateShortNames($resources);
    }

    /**
     * Does the resource already have an operation of the $operationClass type?
     * Useful to determine if we need to create a new ApiResource when the class has only operation attributes, for example:.
     *
     * #[Get]
     * #[Get(uriTemplate: '/alternate')]
     * class Example {}
     */
    private function hasSameOperation(ApiResource $resource, string $operationClass, HttpOperation $operation): bool
    {
        foreach ($resource->getOperations() ?? [] as $o) {
            if ($o instanceof $operationClass && $operation->getUriTemplate() === $o->getUriTemplate() && $operation->getName() === $o->getName() && $operation->getRouteName() === $o->getRouteName()) {
                return true;
            }
        }

        return false;
    }

    /**
     * When multiple ApiResource declarations on the same class share the same shortName,
     * suffix duplicates with an incrementing number (e.g. Book, Book2, Book3).
     *
     * @param ApiResource[] $resources
     *
     * @return ApiResource[]
     */
    private function deduplicateShortNames(array $resources): array
    {
        $shortNameCounts = [];

        foreach ($resources as $index => $resource) {
            $shortName = $resource->getShortName();
            if (!isset($shortNameCounts[$shortName])) {
                $shortNameCounts[$shortName] = 1;
                continue;
            }

            $newShortName = $shortName.(++$shortNameCounts[$shortName]);
            $resource = $resource->withShortName($newShortName);

            // Update operations to reflect the new shortName
            if ($operations = $resource->getOperations()) {
                $updatedOperations = [];
                foreach ($operations as $key => $operation) {
                    $updatedOperations[$key] = $operation->withShortName($newShortName);
                }
                $resource = $resource->withOperations(new Operations($updatedOperations));
            }

            $resources[$index] = $resource;
        }

        return $resources;
    }

    /**
     * @param array<string, mixed> $operations
     */
    private function assertGraphQlOperationNameIsUnique(array $operations, string $key, string $resourceClass): void
    {
        if (!\array_key_exists($key, $operations)) {
            return;
        }

        throw new RuntimeException(\sprintf('GraphQL operation name "%s" is declared twice on resource "%s". GraphQL operation names must be unique, set distinct names.', $key, $resourceClass));
    }

    /**
     * Two operations sharing an explicit name silently overwrite each other because
     * the operation name is the unique key (and the Symfony route name).
     * Detect and reject upfront so users get a clear, actionable error.
     *
     * @param array<string, mixed> $operations
     */
    private function assertOperationNameIsUnique(array $operations, string $key, string $resourceClass): void
    {
        if (!\array_key_exists($key, $operations)) {
            return;
        }

        throw new RuntimeException(\sprintf('Operation name "%s" is declared twice on resource "%s". Operation names must be unique because they are also used as Symfony route names. Remove the duplicate "name" so the framework can disambiguate by method, or set distinct names.', $key, $resourceClass));
    }

    /**
     * @template T of Metadata
     *
     * @param T $resource
     *
     * @return T
     */
    private function mergeOperationParameters(Metadata $resource, Parameters $globalParameters): Metadata
    {
        $parameters = $resource->getParameters() ?? new Parameters();
        foreach ($globalParameters as $parameterName => $parameter) {
            if ($key = $parameter->getKey()) {
                $parameterName = $key;
            }

            // `:property` is a template expanded per-property later; multiple templates must coexist.
            if (str_contains((string) $parameterName, ':property') || !$parameters->has($parameterName, $parameter::class)) {
                $parameters = $parameters->with($parameterName, $parameter);
            }
        }

        return $resource->withParameters($parameters);
    }
}
