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

namespace ApiPlatform\Doctrine\Orm\State;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Exception\PropertyNotFoundException;
use ApiPlatform\Metadata\Exception\ResourceClassNotFoundException;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @internal
 */
final class BatchRelationLoader
{
    private const MAX_DEPTH = 5;
    private const MAX_JOIN_DEPTH = 2;
    private const MAX_TABLES = 55;

    /**
     * @var array<string, list<string>>
     */
    private array $batchRelations = [];

    public function __construct(
        private readonly ManagerRegistry $managerRegistry,
        private readonly PropertyMetadataFactoryInterface $propertyMetadataFactory,
    ) {
    }

    public function load(mixed $result, Operation $operation, string $entityClass): void
    {
        if ($operation instanceof DeleteOperationInterface || false === $operation->canSerialize()) {
            return;
        }

        $groups = $operation->getNormalizationContext()['groups'] ?? null;
        $options = null === $groups ? [] : ['serializer_groups' => (array) $groups, 'normalization_groups' => (array) $groups];

        $optionsKey = json_encode($options, \JSON_THROW_ON_ERROR);

        $em = $this->getEntityManager($entityClass);
        if (null === $em || [] === $this->getBatchRelations($em->getClassMetadata($entityClass), $options, $optionsKey)) {
            return;
        }

        $objects = $this->collectObjects($result);
        if ([] === $objects) {
            return;
        }

        $visited = [];
        for ($depth = 0; $depth < self::MAX_DEPTH && [] !== $objects; ++$depth) {
            $objects = $this->loadLevel($objects, $options, $optionsKey, $visited);
        }
    }

    /**
     * @param list<object>         $objects
     * @param array<string, mixed> $options
     * @param array<int, true>     $visited
     *
     * @return list<object>
     */
    private function loadLevel(array $objects, array $options, string $optionsKey, array &$visited): array
    {
        $classes = [];
        $collections = [];
        $proxies = [];
        $next = [];

        foreach ($objects as $object) {
            $id = spl_object_id($object);
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;

            if (!\array_key_exists($object::class, $classes)) {
                $em = $this->getEntityManager($object::class);
                if (null === $em) {
                    $classes[$object::class] = null;
                } else {
                    $metadata = $em->getClassMetadata($object::class);
                    $classes[$object::class] = [$em, $metadata, $this->getBatchRelations($metadata, $options, $optionsKey)];
                }
            }

            if (null === $classes[$object::class]) {
                continue;
            }

            [$em, $metadata, $batchRelations] = $classes[$object::class];
            if ([] === $batchRelations || $this->isUninitialized($em, $object)) {
                continue;
            }

            foreach ($batchRelations as $association) {
                $value = $metadata->getFieldValue($object, $association);

                if ($value instanceof PersistentCollection && !$value->isInitialized()) {
                    $mapping = $metadata->associationMappings[$association];
                    $key = $mapping['sourceEntity']."\0".$mapping['fieldName'];
                    $collections[$key] ??= ['em' => $em, 'mapping' => $mapping, 'owners' => []];
                    $collections[$key]['owners'][$id] = $object;

                    continue;
                }

                $related = $value instanceof Collection ? $value->toArray() : (\is_object($value) ? [$value] : []);
                foreach ($related as $relatedObject) {
                    if (!\is_object($relatedObject)) {
                        continue;
                    }

                    $next[] = $relatedObject;
                    if ($this->isUninitialized($em, $relatedObject)) {
                        $rootClass = $em->getClassMetadata($relatedObject::class)->rootEntityName;
                        $proxies[$rootClass] ??= ['em' => $em, 'objects' => []];
                        $proxies[$rootClass]['objects'][spl_object_id($relatedObject)] = $relatedObject;
                    }
                }
            }
        }

        foreach ($collections as $group) {
            $em = $group['em'];
            foreach (array_chunk(array_values($group['owners']), $em->getConfiguration()->getEagerFetchBatchSize()) as $owners) {
                foreach ($this->loadCollection($em, $group['mapping'], $owners) as $loaded) {
                    $next[] = $loaded;
                }
            }
        }

        foreach ($proxies as $rootClass => $group) {
            $em = $group['em'];
            foreach (array_chunk(array_values($group['objects']), $em->getConfiguration()->getEagerFetchBatchSize()) as $chunk) {
                $em->createQueryBuilder()
                    ->select('o')
                    ->from($rootClass, 'o')
                    ->where('o IN (:objects)')
                    ->setParameter('objects', $chunk)
                    ->getQuery()
                    ->getResult();
            }
        }

        return $next;
    }

    /**
     * @param array<string, mixed>|\ArrayAccess<string, mixed> $mapping
     * @param list<object>                                     $owners
     *
     * @return list<object>
     */
    private function loadCollection(EntityManagerInterface $em, array|\ArrayAccess $mapping, array $owners): array
    {
        $sourceMetadata = $em->getClassMetadata($mapping['sourceEntity']);
        if (1 !== \count($sourceMetadata->getIdentifierFieldNames())) {
            return [];
        }

        $targetMetadata = $em->getClassMetadata($mapping['targetEntity']);
        $tables = $this->countTables($sourceMetadata) + $this->countTables($targetMetadata);
        $aliasIndex = 0;

        $queryBuilder = $em->createQueryBuilder()
            ->select('o', 'c')
            ->from($mapping['sourceEntity'], 'o')
            ->leftJoin('o.'.$mapping['fieldName'], 'c');

        $joined = $this->joinInheritedToOne($queryBuilder, $em, $targetMetadata, 'c', $mapping['mappedBy'] ?? null, 1, $tables, $aliasIndex);

        $queryBuilder
            ->where('o IN (:owners)')
            ->setParameter('owners', $owners)
            ->getQuery()
            ->getResult();

        $loaded = [];
        foreach ($owners as $owner) {
            $collection = $em->getClassMetadata($owner::class)->getFieldValue($owner, $mapping['fieldName']);
            if (!$collection instanceof Collection || ($collection instanceof PersistentCollection && !$collection->isInitialized())) {
                continue;
            }

            foreach ($collection as $element) {
                $loaded[] = $element;
                $this->collectJoined($em, $element, $joined, $loaded);
            }
        }

        return $loaded;
    }

    /**
     * @param array<string, mixed> $joined
     * @param list<object>         $loaded
     */
    private function collectJoined(EntityManagerInterface $em, object $object, array $joined, array &$loaded): void
    {
        $metadata = $em->getClassMetadata($object::class);
        foreach ($joined as $field => $children) {
            $value = $metadata->getFieldValue($object, $field);
            if (!\is_object($value) || $this->isUninitialized($em, $value)) {
                continue;
            }

            $loaded[] = $value;
            $this->collectJoined($em, $value, $children, $loaded);
        }
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return array<string, array<string, mixed>> the joined to-one associations, recursively
     */
    private function joinInheritedToOne(QueryBuilder $queryBuilder, EntityManagerInterface $em, ClassMetadata $metadata, string $alias, ?string $excludedField, int $depth, int &$tables, int &$aliasIndex): array
    {
        if ($depth > self::MAX_JOIN_DEPTH) {
            return [];
        }

        $joined = [];
        foreach ($metadata->associationMappings as $field => $mapping) {
            if (!($mapping['type'] & ClassMetadata::TO_ONE) || $field === $excludedField) {
                continue;
            }

            $targetMetadata = $em->getClassMetadata($mapping['targetEntity']);
            if ([] === $targetMetadata->subClasses) {
                continue;
            }

            $cost = $this->countTables($targetMetadata);
            if ($tables + $cost > self::MAX_TABLES) {
                continue;
            }
            $tables += $cost;

            $joinAlias = 'j'.$aliasIndex++;
            $queryBuilder->leftJoin($alias.'.'.$field, $joinAlias)->addSelect($joinAlias);
            $joined[$field] = $this->joinInheritedToOne($queryBuilder, $em, $targetMetadata, $joinAlias, null, $depth + 1, $tables, $aliasIndex);
        }

        return $joined;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function countTables(ClassMetadata $metadata): int
    {
        if (ClassMetadata::INHERITANCE_TYPE_JOINED !== $metadata->inheritanceType) {
            return 1;
        }

        return 1 + \count($metadata->parentClasses) + \count($metadata->subClasses);
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @param array<string, mixed>  $options
     *
     * @return list<string>
     */
    private function getBatchRelations(ClassMetadata $metadata, array $options, string $optionsKey): array
    {
        $key = $metadata->getName()."\0".$optionsKey;
        if (isset($this->batchRelations[$key])) {
            return $this->batchRelations[$key];
        }

        $relations = [];
        foreach (array_keys($metadata->associationMappings) as $association) {
            try {
                $propertyMetadata = $this->propertyMetadataFactory->create($metadata->getName(), $association, $options);
            } catch (PropertyNotFoundException) {
                continue;
            } catch (ResourceClassNotFoundException) {
                continue;
            }

            if ('batch' === $propertyMetadata->getFetchMode() && false !== $propertyMetadata->isReadable()) {
                $relations[] = $association;
            }
        }

        return $this->batchRelations[$key] = $relations;
    }

    /**
     * @return list<object>
     */
    private function collectObjects(mixed $result): array
    {
        if (\is_object($result) && !$result instanceof \Traversable) {
            return [$result];
        }

        if (!\is_array($result) && !$result instanceof \Traversable) {
            return [];
        }

        $objects = [];
        foreach ($result as $object) {
            if (\is_object($object)) {
                $objects[] = $object;
            }
        }

        return $objects;
    }

    private function getEntityManager(string $class): ?EntityManagerInterface
    {
        $manager = $this->managerRegistry->getManagerForClass($class);

        return $manager instanceof EntityManagerInterface ? $manager : null;
    }

    private function isUninitialized(EntityManagerInterface $em, object $object): bool
    {
        return $em->getUnitOfWork()->isUninitializedObject($object);
    }
}
