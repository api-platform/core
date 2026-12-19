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

namespace ApiPlatform\Serializer;

use ApiPlatform\Metadata\DynamicResource;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceAwareInterface;

/**
 * @experimental
 */
final class DynamicResourceInstantiator implements ResourceInstantiatorInterface
{
    public function __construct(private readonly PropertyNameCollectionFactoryInterface $propertyNameCollectionFactory)
    {
    }

    public function instantiate(string $resource, array $context = []): ResourceAwareInterface
    {
        /** @var class-string $resource */
        $data = [];
        foreach ($this->propertyNameCollectionFactory->create($resource) as $name) {
            $data[$name] = null;
        }

        return new DynamicResource($resource, $data);
    }
}
