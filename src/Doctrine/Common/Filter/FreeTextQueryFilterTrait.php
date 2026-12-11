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

namespace ApiPlatform\Doctrine\Common\Filter;

use ApiPlatform\Metadata\Parameter;

/**
 * The code shared by the ORM and ODM free text query filters.
 *
 * @internal
 */
trait FreeTextQueryFilterTrait
{
    /**
     * Yields the filter of each property, with the parameter narrowed to that property.
     *
     * @template T of object
     *
     * @param T|array<string, T> $filter
     *
     * @return iterable<array{0: T, 1: Parameter}>
     */
    private function getPropertyFilters(object|array $filter, Parameter $parameter): iterable
    {
        $filterMap = \is_array($filter) ? $filter : null;

        if (null === $filterMap) {
            $this->passDependenciesTo($filter);
        }

        $properties = $this->properties ?? (null !== $filterMap ? array_keys($filterMap) : $parameter->getProperties()) ?? [];

        foreach ($properties as $property) {
            $propertyFilter = null !== $filterMap ? ($filterMap[$property] ?? null) : $filter;

            if (null === $propertyFilter) {
                continue;
            }

            if (null !== $filterMap) {
                $this->passDependenciesTo($propertyFilter);
            }

            $subParameter = $parameter->withProperty($property);

            $nestedPropertiesInfo = $parameter->getExtraProperties()['nested_properties_info'] ?? [];
            $subParameter = $subParameter->withExtraProperties([
                ...$subParameter->getExtraProperties(),
                'nested_properties_info' => isset($nestedPropertiesInfo[$property])
                    ? [$property => $nestedPropertiesInfo[$property]]
                    : [],
            ]);

            yield [$propertyFilter, $subParameter];
        }
    }
}
