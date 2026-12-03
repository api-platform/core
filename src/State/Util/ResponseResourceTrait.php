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

namespace ApiPlatform\State\Util;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation\Factory\OperationMetadataFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ViewResolverFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\Util\ClassInfoTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Resolves the resource a response describes.
 *
 * @internal
 */
trait ResponseResourceTrait
{
    use ClassInfoTrait;
    private ?OperationMetadataFactoryInterface $operationMetadataFactory;
    private ?ResourceClassResolverInterface $resourceClassResolver;
    private ?ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory;
    private ?ViewResolverFactoryInterface $viewResolverFactory = null;

    /**
     * @param array<string, mixed> $context
     *
     * @return array{object, array<string, mixed>}|null the object to give to the IRI converter and the IRI converter context
     */
    private function getResponseResource(Request $request, HttpOperation $operation, array $context): ?array
    {
        $originalData = $context['original_data'] ?? null;
        $resourceClass = $operation->getClass();
        $output = $operation->getOutput();
        if (!\is_object($originalData) || !$resourceClass || (\is_array($output) && \array_key_exists('class', $output) && null === $output['class'])) {
            return null;
        }

        if ($originalData instanceof $resourceClass) {
            return [$originalData, []];
        }

        if (($viewResolver = $this->viewResolverFactory?->create()) && null !== $viewResolver->getViewOf($operation)) {
            return [$originalData, ['item_uri_template' => $viewResolver->getItemUriTemplate($operation)]];
        }

        $originalDataClass = $this->getObjectClass($originalData);
        if ($this->resourceMetadataCollectionFactory && $this->resourceClassResolver?->isResourceClass($originalDataClass) && !$this->resourceMetadataCollectionFactory->create($originalDataClass)->isBlankNode()) {
            return [$originalData, []];
        }

        if (\is_object($persistedData = $request->attributes->get('persisted_data'))) {
            return [$persistedData, ['force_resource_class' => $resourceClass]];
        }

        return null;
    }
}
