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

    /** @var array<class-string, array<string, string>> */
    private array $targets = [];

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

    private function find(string $entityClass, string $shapeClass, string $property): ?string
    {
        if (!class_exists(Map::class)) {
            return $property;
        }

        $entityProperty = null;
        foreach ($this->getMaps(new \ReflectionClass($shapeClass), $property) as $map) {
            if (!$this->isFollowable($map)) {
                return null;
            }

            if (null !== $map->source) {
                $entityProperty = $map->source;
                break;
            }
        }

        $entityReflection = new \ReflectionClass($entityClass);
        $entityProperty ??= $this->getTargets($entityClass, $entityReflection)[$property] ?? null;

        $entityProperty ??= $property;
        foreach ($this->getMaps($entityReflection, $entityProperty) as $map) {
            if ((null === $map->target || $property === $map->target) && !$this->isFollowable($map)) {
                return null;
            }
        }

        return $entityProperty;
    }

    /**
     * @param class-string $entityClass
     *
     * @return array<string, string>
     */
    private function getTargets(string $entityClass, \ReflectionClass $entityReflection): array
    {
        if (isset($this->targets[$entityClass])) {
            return $this->targets[$entityClass];
        }

        $targets = [];
        foreach ($this->getAllProperties($entityReflection) as $reflectionProperty) {
            foreach ($reflectionProperty->getAttributes(Map::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $target = $attribute->newInstance()->target;
                if (\is_string($target) && !isset($targets[$target])) {
                    $targets[$target] = $reflectionProperty->getName();
                }
            }
        }

        return $this->targets[$entityClass] = $targets;
    }

    /**
     * @return list<Map>
     */
    private function getMaps(\ReflectionClass $class, string $property): array
    {
        $reflectionProperty = $this->getPropertyFromHierarchy($class, $property);
        if (null === $reflectionProperty) {
            return [];
        }

        $maps = [];
        foreach ($reflectionProperty->getAttributes(Map::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $maps[] = $attribute->newInstance();
        }

        return $maps;
    }

    /**
     * @return list<\ReflectionProperty>
     */
    private function getAllProperties(\ReflectionClass $class): array
    {
        $properties = [];
        $seen = [];

        do {
            foreach ($class->getProperties() as $property) {
                $name = $property->getName();
                if (isset($seen[$name])) {
                    continue;
                }

                $seen[$name] = true;
                $properties[] = $property;
            }
        } while ($class = $class->getParentClass());

        return $properties;
    }

    private function getPropertyFromHierarchy(\ReflectionClass $class, string $property): ?\ReflectionProperty
    {
        do {
            if ($class->hasProperty($property)) {
                return $class->getProperty($property);
            }
        } while ($class = $class->getParentClass());

        return null;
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

        if ([] === $transform) {
            return false;
        }

        foreach ($transform as $callable) {
            if (!$this->isMapCollection($callable)) {
                return false;
            }
        }

        return true;
    }

    private function isMapCollection(mixed $transform): bool
    {
        return $transform instanceof MapCollection || (\is_string($transform) && is_a($transform, MapCollection::class, true));
    }
}
