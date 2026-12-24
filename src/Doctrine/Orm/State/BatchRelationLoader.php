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
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;

/**
 * Loads the relations flagged with `fetchMode: 'batch'` with one query per relation and level
 * instead of one query per object, without changing the shape of the root query.
 *
 * @internal
 */
final class BatchRelationLoader
{
    private const MAX_DEPTH = 5;
    private const MAX_JOIN_DEPTH = 2;
    private const MAX_TABLES = 55;
    private const NO_GROUPS = "\0";

    /**
     * @var array<string, array<string, bool>>
     */
    private array $relations = [];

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

        $em = $this->managerRegistry->getManagerForClass($entityClass);
        if (!$em instanceof EntityManagerInterface) {
            return;
        }

        $groups = $operation->getNormalizationContext()[AbstractNormalizer::GROUPS] ?? null;
        if (null !== $groups) {
            $groups = (array) $groups;
        }
        $options = null === $groups ? [] : ['serializer_groups' => $groups, 'normalization_groups' => $groups];
        $groupsKey = null === $groups ? self::NO_GROUPS : implode(',', $groups);

        if ([] === $this->getRelations($em->getClassMetadata($entityClass), $options, $groupsKey)) {
            return;
        }

        $level = [];
        if (\is_object($result) && !$result instanceof \Traversable) {
            $level[] = $result;
        } elseif (is_iterable($result)) {
            foreach ($result as $object) {
                if (\is_object($object)) {
                    $level[] = $object;
                }
            }
        }

        $visited = [];
        for ($depth = 0; $depth < self::MAX_DEPTH && [] !== $level; ++$depth) {
            $level = $this->loadLevel($em, $level, $options, $groupsKey, $visited);
        }
    }

    /**
     * @param list<object>         $objects
     * @param array<string, mixed> $options
     * @param array<int, true>     $visited
     *
     * @return list<object> the objects to process at the next level
     */
    private function loadLevel(EntityManagerInterface $em, array $objects, array $options, string $groupsKey, array &$visited): array
    {
        $uow = $em->getUnitOfWork();
        $next = [];
        $pending = [];
        $proxies = [];

        foreach ($objects as $object) {
            $oid = spl_object_id($object);
            if (isset($visited[$oid]) || $uow->isUninitializedObject($object)) {
                continue;
            }
            $visited[$oid] = true;

            $metadata = $em->getClassMetadata($object::class);
            foreach ($this->getRelations($metadata, $options, $groupsKey) as $field => $embedded) {
                if ($metadata->isSingleValuedAssociation($field)) {
                    $related = $embedded ? $metadata->getFieldValue($object, $field) : null;
                    if (null === $related) {
                        continue;
                    }

                    $next[] = $related;
                    $target = $em->getClassMetadata($metadata->getAssociationTargetClass($field));
                    if ($this->hasScalarIdentifier($target) && $uow->isUninitializedObject($related)) {
                        $proxies[$target->rootEntityName][spl_object_id($related)] = $related;
                    }

                    continue;
                }

                $collection = $metadata->getFieldValue($object, $field);
                if ($collection instanceof PersistentCollection && !$collection->isInitialized()) {
                    if ($this->hasScalarIdentifier($metadata)) {
                        $pending[$metadata->getName()][$field][$oid] = $object;
                    }

                    continue;
                }

                if ($embedded && is_iterable($collection)) {
                    foreach ($collection as $element) {
                        $next[] = $element;
                    }
                }
            }
        }

        foreach ($pending as $class => $fields) {
            $metadata = $em->getClassMetadata($class);
            $relations = $this->getRelations($metadata, $options, $groupsKey);
            $identifier = $metadata->getIdentifierFieldNames()[0];
            foreach ($fields as $field => $owners) {
                $target = $em->getClassMetadata($metadata->getAssociationTargetClass($field));
                $inverse = $metadata->isAssociationInverseSide($field) ? $metadata->getAssociationMappedByTargetField($field) : null;

                $queryBuilder = $em->createQueryBuilder()
                    ->select(\sprintf('PARTIAL o.{%s}', $identifier), 'c')
                    ->from($class, 'o')
                    ->leftJoin('o.'.$field, 'c');

                $tables = $this->countTables($metadata) + $this->countTables($target);
                $aliasIndex = 0;
                $joined = $this->joinToOneRelations($queryBuilder, $em, $target, 'c', $inverse, 1, $tables, $aliasIndex);

                $query = $queryBuilder->where('o IN (:owners)')->getQuery();
                foreach ($this->chunk($em, $metadata, $owners) as $chunk) {
                    $query->setParameter('owners', $chunk)->getResult();
                }

                if (!$relations[$field]) {
                    continue;
                }

                foreach ($owners as $owner) {
                    foreach ($metadata->getFieldValue($owner, $field) as $element) {
                        $next[] = $element;
                        $this->collectJoined($em, $element, $joined, $next);
                    }
                }
            }
        }

        foreach ($proxies as $rootClass => $objects) {
            foreach ($this->chunk($em, $em->getClassMetadata($rootClass), $objects) as $chunk) {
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
     * @param array<string, mixed> $joined
     * @param list<object>         $next
     */
    private function collectJoined(EntityManagerInterface $em, object $object, array $joined, array &$next): void
    {
        $metadata = $em->getClassMetadata($object::class);
        foreach ($joined as $field => $children) {
            $related = $metadata->getFieldValue($object, $field);
            if (!\is_object($related)) {
                continue;
            }

            $next[] = $related;
            $this->collectJoined($em, $related, $children, $next);
        }
    }

    /**
     * Doctrine cannot proxy a to-one relation targeting the root of an inheritance tree and loads
     * each target on hydration, so these relations are fetch joined.
     *
     * @param ClassMetadata<object> $metadata
     *
     * @return array<string, array<string, mixed>> the joined fields, recursively
     */
    private function joinToOneRelations(QueryBuilder $queryBuilder, EntityManagerInterface $em, ClassMetadata $metadata, string $alias, ?string $excludedField, int $depth, int &$tables, int &$aliasIndex): array
    {
        $joined = [];
        foreach ($metadata->getAssociationNames() as $field) {
            if ($field === $excludedField || !$metadata->isSingleValuedAssociation($field)) {
                continue;
            }

            $target = $em->getClassMetadata($metadata->getAssociationTargetClass($field));
            if ([] === $target->subClasses) {
                continue;
            }

            $cost = $this->countTables($target);
            if ($tables + $cost > self::MAX_TABLES) {
                continue;
            }
            $tables += $cost;

            $joinAlias = 'j'.$aliasIndex++;
            $queryBuilder->leftJoin($alias.'.'.$field, $joinAlias)->addSelect($joinAlias);
            $joined[$field] = $depth < self::MAX_JOIN_DEPTH ? $this->joinToOneRelations($queryBuilder, $em, $target, $joinAlias, null, $depth + 1, $tables, $aliasIndex) : [];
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
     * Relations of (or to) an entity with another identifier are left to the lazy loading.
     *
     * @param ClassMetadata<object> $metadata
     */
    private function hasScalarIdentifier(ClassMetadata $metadata): bool
    {
        return !$metadata->isIdentifierComposite && !$metadata->containsForeignIdentifier;
    }

    /**
     * Splits the identifiers, converted as the type of a parameter does not apply to the values of an array.
     *
     * @param ClassMetadata<object> $metadata
     * @param array<int, object>    $objects
     *
     * @return \Generator<int, list<mixed>>
     */
    private function chunk(EntityManagerInterface $em, ClassMetadata $metadata, array $objects): \Generator
    {
        $size = $em->getConfiguration()->getEagerFetchBatchSize();
        $type = $metadata->getTypeOfField($metadata->getIdentifierFieldNames()[0]);
        $chunk = [];
        foreach ($objects as $object) {
            $chunk[] = $em->getConnection()->convertToDatabaseValue($em->getUnitOfWork()->getSingleIdentifierValue($object), $type);
            if (\count($chunk) === $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ([] !== $chunk) {
            yield $chunk;
        }
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @param array<string, mixed>  $options
     *
     * @return array<string, bool> association name => whether the related objects are embedded in the output
     */
    private function getRelations(ClassMetadata $metadata, array $options, string $groupsKey): array
    {
        $class = $metadata->getName();
        $key = $class."\0".$groupsKey;
        if (isset($this->relations[$key])) {
            return $this->relations[$key];
        }

        $relations = [];
        foreach ($metadata->getAssociationNames() as $field) {
            try {
                $property = $this->propertyMetadataFactory->create($class, $field, $options);
            } catch (PropertyNotFoundException) {
                continue;
            }

            if ('batch' === $property->getFetchMode() && false !== $property->isReadable()) {
                $relations[$field] = false !== $property->isReadableLink();
            }
        }

        return $this->relations[$key] = $relations;
    }
}
