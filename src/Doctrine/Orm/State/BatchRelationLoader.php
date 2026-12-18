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
                    if ($uow->isUninitializedObject($related)) {
                        $proxies[$em->getClassMetadata($metadata->getAssociationTargetClass($field))->rootEntityName][spl_object_id($related)] = $related;
                    }

                    continue;
                }

                $collection = $metadata->getFieldValue($object, $field);
                if ($collection instanceof PersistentCollection && !$collection->isInitialized()) {
                    if (!$metadata->isIdentifierComposite) {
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
            $identifier = $metadata->getIdentifierFieldNames()[0];
            foreach ($fields as $field => $owners) {
                $query = $em->createQueryBuilder()
                    ->select(\sprintf('PARTIAL o.{%s}', $identifier), 'c')
                    ->from($class, 'o')
                    ->leftJoin('o.'.$field, 'c')
                    ->where('o IN (:owners)')
                    ->getQuery();

                foreach ($this->chunk($em, $owners) as $chunk) {
                    $query->setParameter('owners', $chunk)->getResult();
                }

                if (!$this->getRelations($metadata, $options, $groupsKey)[$field]) {
                    continue;
                }

                foreach ($owners as $owner) {
                    foreach ($metadata->getFieldValue($owner, $field) as $element) {
                        $next[] = $element;
                    }
                }
            }
        }

        foreach ($proxies as $rootClass => $objects) {
            foreach ($this->chunk($em, $objects) as $chunk) {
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
     * @param array<int, object> $objects
     *
     * @return \Generator<int, list<object>>
     */
    private function chunk(EntityManagerInterface $em, array $objects): \Generator
    {
        $size = $em->getConfiguration()->getEagerFetchBatchSize();
        $chunk = [];
        foreach ($objects as $object) {
            $chunk[] = $object;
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
