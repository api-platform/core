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

namespace ApiPlatform\Metadata\Util;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;

/**
 * @internal
 */
final class BlankNodeHelper
{
    private function __construct()
    {
    }

    public static function isBlankNode(string $class, ?ResourceClassResolverInterface $resourceClassResolver, ?ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory): bool
    {
        if (null === $resourceMetadataCollectionFactory || (null !== $resourceClassResolver && !$resourceClassResolver->isResourceClass($class))) {
            return false;
        }

        return $resourceMetadataCollectionFactory->create($class)->isBlankNode();
    }
}
