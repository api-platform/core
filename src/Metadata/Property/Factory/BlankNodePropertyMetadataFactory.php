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

namespace ApiPlatform\Metadata\Property\Factory;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\Util\ResourceClassInfoTrait;

/**
 * A relation to a blank node is embedded without an id, unless its property says otherwise.
 */
final class BlankNodePropertyMetadataFactory implements PropertyMetadataFactoryInterface
{
    use ResourceClassInfoTrait;

    public const RESOLVE_BLANK_NODE = 'resolve_blank_node';

    /**
     * @var array<string, true>
     */
    private array $resolving = [];

    /**
     * @param \Closure(): ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory lazy, as resource metadata is built from property metadata
     */
    public function __construct(
        private readonly PropertyMetadataFactoryInterface $decorated,
        ResourceClassResolverInterface $resourceClassResolver,
        private readonly \Closure $resourceMetadataCollectionFactory,
    ) {
        $this->resourceClassResolver = $resourceClassResolver;
    }

    public function create(string $resourceClass, string $property, array $options = []): ApiProperty
    {
        $propertyMetadata = $this->decorated->create($resourceClass, $property, $options);

        if (false === ($options[self::RESOLVE_BLANK_NODE] ?? true)) {
            return $propertyMetadata;
        }

        if (null !== $propertyMetadata->isReadableLink() && null !== $propertyMetadata->isWritableLink() && null !== $propertyMetadata->getGenId()) {
            return $propertyMetadata;
        }

        $className = $this->getClassNameFromProperty($propertyMetadata);
        if (null === $className || !$this->isResourceClass($className)) {
            return $propertyMetadata;
        }

        // Building the related resource metadata reads the metadata of its own properties: on a cycle, the nested
        // call for this same property returns the undecorated metadata, which only feeds that build and is overwritten
        // in the property metadata cache by this outer call (keying on anything coarser would leave it cached)
        $key = serialize([$resourceClass, $property, $options]);
        if (isset($this->resolving[$key])) {
            return $propertyMetadata;
        }

        $this->resolving[$key] = true;
        try {
            $blankNode = ($this->resourceMetadataCollectionFactory)()->create($this->resourceClassResolver->getResourceClass(null, $className))->isBlankNode();
        } finally {
            unset($this->resolving[$key]);
        }

        if (!$blankNode) {
            return $propertyMetadata;
        }

        return $propertyMetadata
            ->withReadableLink($propertyMetadata->isReadableLink() ?? true)
            ->withWritableLink($propertyMetadata->isWritableLink() ?? true)
            ->withGenId($propertyMetadata->getGenId() ?? false);
    }
}
