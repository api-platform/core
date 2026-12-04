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
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Util\CamelCaseToSnakeCaseNameConverter;
use Psr\Log\NullLogger;

/**
 * Gives a blank node resource to the input and output classes collected by the
 * {@see InputOutputResourceNameCollectionFactory}.
 *
 * @internal
 */
final class CollectedResourceMetadataCollectionFactory implements ResourceMetadataCollectionFactoryInterface
{
    use OperationDefaultsTrait;

    public function __construct(
        private readonly ResourceNameCollectionFactoryInterface $resourceNameCollectionFactory,
        private readonly ?ResourceMetadataCollectionFactoryInterface $decorated = null,
        array $defaults = [],
    ) {
        $this->defaults = $defaults;
        $this->logger = new NullLogger();
        $this->camelCaseToSnakeCaseNameConverter = new CamelCaseToSnakeCaseNameConverter();
    }

    public function create(string $resourceClass): ResourceMetadataCollection
    {
        $resourceMetadataCollection = $this->decorated?->create($resourceClass) ?? new ResourceMetadataCollection($resourceClass);

        if ($resourceMetadataCollection->count()) {
            return $resourceMetadataCollection;
        }

        $resourceNameCollection = $this->resourceNameCollectionFactory->create();
        if (!$resourceNameCollection->isCollected($resourceClass)) {
            return $resourceMetadataCollection;
        }

        $resource = $this->getResourceWithDefaults($resourceClass, $resourceNameCollection->getCollectedShortName($resourceClass), new ApiResource(class: $resourceClass, extraProperties: ['collected' => true]));
        $operation = (new NotExposed())
            ->withUriTemplate(NotExposedOperationResourceMetadataCollectionFactory::$skolemUriTemplate)
            ->withUriVariables([]);
        [$key, $operation] = $this->getOperationWithDefaults($resource, $operation, true, ['uriTemplate', 'uriVariables']);

        $resourceMetadataCollection[] = $resource->withOperations(new Operations([$key => $operation]));

        return $resourceMetadataCollection;
    }
}
