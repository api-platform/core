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
 * Finds the entity property read by a property of the mapped shape.
 *
 * @internal
 */
final class MappedAssociationResolver
{
    /** @var array<string, string|null> */
    private array $properties = [];

    /** @var array<string, bool> */
    private array $transformedClasses = [];

    /**
     * @param class-string $entityClass
     * @param class-string $shapeClass
     *
     * @return string|null the entity property name, null when the value is computed by a transform or a condition
     */
    public function resolve(string $entityClass, string $shapeClass, string $property): ?string
    {
        $key = $entityClass."\0".$shapeClass."\0".$property;

        if (\array_key_exists($key, $this->properties)) {
            return $this->properties[$key];
        }

        return $this->properties[$key] = $this->find($entityClass, $shapeClass, $property);
    }

    /**
     * @param class-string $entityClass
     * @param class-string $shapeClass
     */
    public function isTransformed(string $entityClass, string $shapeClass): bool
    {
        $key = $entityClass."\0".$shapeClass;

        return $this->transformedClasses[$key] ??= $this->findClassTransform($entityClass, $shapeClass);
    }

    private function find(string $entityClass, string $shapeClass, string $property): ?string
    {
        if (!class_exists(Map::class)) {
            return $property;
        }

        $entityProperty = null;
        foreach ($this->getMaps($shapeClass, $property) as $map) {
            if (!$this->isFollowable($map)) {
                return null;
            }

            if (null !== $map->source) {
                $entityProperty = $map->source;
                break;
            }
        }

        $entityReflection = new \ReflectionClass($entityClass);
        if (null === $entityProperty) {
            foreach ($entityReflection->getProperties() as $reflectionProperty) {
                foreach ($reflectionProperty->getAttributes(Map::class) as $attribute) {
                    if ($attribute->newInstance()->target === $property) {
                        $entityProperty = $reflectionProperty->getName();
                        break 2;
                    }
                }
            }
        }

        $entityProperty ??= $property;
        if (!$entityReflection->hasProperty($entityProperty)) {
            return $entityProperty;
        }

        foreach ($entityReflection->getProperty($entityProperty)->getAttributes(Map::class) as $attribute) {
            $map = $attribute->newInstance();
            if ((null === $map->target || $property === $map->target) && !$this->isFollowable($map)) {
                return null;
            }
        }

        return $entityProperty;
    }

    private function findClassTransform(string $entityClass, string $shapeClass): bool
    {
        if (!class_exists(Map::class)) {
            return false;
        }

        foreach ((new \ReflectionClass($entityClass))->getAttributes(Map::class) as $attribute) {
            $map = $attribute->newInstance();
            if ((null === $map->target || is_a($shapeClass, $map->target, true)) && null !== $map->transform) {
                return true;
            }
        }

        foreach ((new \ReflectionClass($shapeClass))->getAttributes(Map::class) as $attribute) {
            $map = $attribute->newInstance();
            if ((null === $map->source || is_a($entityClass, $map->source, true)) && null !== $map->transform) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<Map>
     */
    private function getMaps(string $class, string $property): array
    {
        try {
            $attributes = (new \ReflectionProperty($class, $property))->getAttributes(Map::class);
        } catch (\ReflectionException) {
            return [];
        }

        $maps = [];
        foreach ($attributes as $attribute) {
            $maps[] = $attribute->newInstance();
        }

        return $maps;
    }

    private function isFollowable(Map $map): bool
    {
        if (null !== $map->if) {
            return false;
        }

        $transform = $map->transform;
        if (null === $transform || $this->isMapCollection($transform)) {
            return true;
        }

        if (!\is_array($transform) || \is_callable($transform)) {
            return false;
        }

        foreach ($transform as $callable) {
            if ($this->isMapCollection($callable)) {
                return true;
            }
        }

        return false;
    }

    private function isMapCollection(mixed $transform): bool
    {
        return $transform instanceof MapCollection || (\is_string($transform) && is_a($transform, MapCollection::class, true));
    }
}
