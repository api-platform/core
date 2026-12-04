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

namespace ApiPlatform\Doctrine\Orm\Extension;

use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\ObjectMapper\Transform\MapCollection;

/**
 * Finds the entity association read by a property of the mapped shape.
 *
 * @internal
 */
final class MappedAssociationResolver
{
    /** @var array<string, string|null> */
    private array $associations = [];

    /**
     * @param class-string $entityClass
     * @param class-string $shapeClass
     *
     * @return string|null the entity property name, null when the value is computed by a transform or a condition
     */
    public function resolve(string $entityClass, string $shapeClass, string $property): ?string
    {
        $key = $entityClass."\0".$shapeClass."\0".$property;

        if (\array_key_exists($key, $this->associations)) {
            return $this->associations[$key];
        }

        return $this->associations[$key] = $this->find($entityClass, $shapeClass, $property);
    }

    private function find(string $entityClass, string $shapeClass, string $property): ?string
    {
        if (!class_exists(Map::class)) {
            return $property;
        }

        try {
            $attributes = (new \ReflectionProperty($shapeClass, $property))->getAttributes(Map::class);
        } catch (\ReflectionException) {
            $attributes = [];
        }

        foreach ($attributes as $attribute) {
            $map = $attribute->newInstance();

            if (null !== $map->if || (null !== $map->transform && !$map->transform instanceof MapCollection)) {
                return null;
            }

            if (null !== $map->source) {
                return $map->source;
            }
        }

        foreach ((new \ReflectionClass($entityClass))->getProperties() as $entityProperty) {
            foreach ($entityProperty->getAttributes(Map::class) as $attribute) {
                if ($attribute->newInstance()->target === $property) {
                    return $entityProperty->getName();
                }
            }
        }

        return $property;
    }
}
