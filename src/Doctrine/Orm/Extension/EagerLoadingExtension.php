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

use ApiPlatform\Doctrine\Orm\State\Options;
use ApiPlatform\Doctrine\Orm\Util\QueryBuilderHelper;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Exception\PropertyNotFoundException;
use ApiPlatform\Metadata\Exception\ResourceClassNotFoundException;
use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\Util\TypeHelper;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\Query\Expr\Select;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Serializer\Mapping\AttributeMetadataInterface;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactoryInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;

/**
 * Eager loads relations.
 *
 * @author Charles Sarrazin <charles@sarraz.in>
 * @author Kévin Dunglas <dunglas@gmail.com>
 * @author Antoine Bluchet <soyuka@gmail.com>
 * @author Baptiste Meyer <baptiste.meyer@gmail.com>
 */
final class EagerLoadingExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    private readonly MappedAssociationResolver $mappedAssociationResolver;

    public function __construct(private readonly PropertyNameCollectionFactoryInterface $propertyNameCollectionFactory, private readonly PropertyMetadataFactoryInterface $propertyMetadataFactory, private readonly int $maxJoins = 30, private readonly bool $forceEager = true, private readonly bool $fetchPartial = false, private readonly ?ClassMetadataFactoryInterface $classMetadataFactory = null, private readonly ?ResourceClassResolverInterface $resourceClassResolver = null, private readonly ?ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory = null)
    {
        $this->mappedAssociationResolver = new MappedAssociationResolver();
    }

    /**
     * {@inheritdoc}
     */
    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, ?string $resourceClass = null, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass, $operation, $context);
    }

    /**
     * The context may contain serialization groups which helps defining joined entities that are readable.
     */
    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass, $operation, $context);
    }

    private function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, ?string $resourceClass, ?Operation $operation, array $context): void
    {
        if (null === $resourceClass) {
            throw new InvalidArgumentException('The "$resourceClass" parameter must not be null');
        }

        $options = [];

        $forceEager = $operation?->getForceEager() ?? $this->forceEager;
        $fetchPartial = $operation?->getFetchPartial() ?? $this->fetchPartial;

        if (!isset($context['groups']) && !isset($context['attributes'])) {
            $contextType = isset($context['api_denormalize']) ? 'denormalization_context' : 'normalization_context';
            if ($operation) {
                $context += 'denormalization_context' === $contextType ? ($operation->getDenormalizationContext() ?? []) : ($operation->getNormalizationContext() ?? []);
            }
        }

        $shapeClass = isset($context['api_denormalize']) ? null : $this->getShapeClass($resourceClass, $operation);

        if (null === $shapeClass && empty($context[AbstractNormalizer::GROUPS]) && !isset($context[AbstractNormalizer::ATTRIBUTES])) {
            return;
        }

        if (!empty($context[AbstractNormalizer::GROUPS])) {
            $options['serializer_groups'] = (array) $context[AbstractNormalizer::GROUPS];
        }

        if ($operation && $normalizationGroups = $operation->getNormalizationContext()['groups'] ?? null) {
            $options['normalization_groups'] = $normalizationGroups;
        }

        if ($operation && $denormalizationGroups = $operation->getDenormalizationContext()['groups'] ?? null) {
            $options['denormalization_groups'] = $denormalizationGroups;
        }

        $selects = $this->joinRelations($queryBuilder, $queryNameGenerator, $resourceClass, $forceEager, $fetchPartial, $queryBuilder->getRootAliases()[0], $options, $context, shapeClass: $shapeClass);
        $selectsByClass = [];
        foreach ($selects as [$entity, $alias, $fields]) {
            if ($entity === $resourceClass) {
                // We don't perform partial select the root entity
                $fields = null;
            }

            if (!isset($selectsByClass[$entity])) {
                $selectsByClass[$entity] = [
                    'aliases' => [$alias => true],
                    'fields' => null === $fields ? null : array_flip($fields),
                ];
            } else {
                $selectsByClass[$entity]['aliases'][$alias] = true;
                if (null === $selectsByClass[$entity]['fields']) {
                    continue;
                }

                if (null === $fields) {
                    $selectsByClass[$entity]['fields'] = null;
                    continue;
                }

                // Merge fields
                foreach ($fields as $field) {
                    $selectsByClass[$entity]['fields'][$field] = true;
                }
            }
        }

        $existingSelects = [];
        foreach ($queryBuilder->getDQLPart('select') ?? [] as $dqlSelect) {
            if (!$dqlSelect instanceof Select) {
                continue;
            }
            foreach ($dqlSelect->getParts() as $part) {
                $existingSelects[(string) $part] = true;
            }
        }

        foreach ($selectsByClass as $data) {
            $fields = null === $data['fields'] ? null : array_keys($data['fields']);
            foreach (array_keys($data['aliases']) as $alias) {
                if (isset($existingSelects[$alias])) {
                    continue;
                }

                if (null === $fields) {
                    $queryBuilder->addSelect($alias);
                } else {
                    $queryBuilder->addSelect(\sprintf('partial %s.{%s}', $alias, implode(',', $fields)));
                }
            }
        }
    }

    /**
     * Joins relations to eager load.
     *
     * @param bool                $wasLeftJoin  if the relation containing the new one had a left join, we have to force the new one to left join too
     * @param int                 $joinCount    the number of joins
     * @param int                 $currentDepth the current max depth
     * @param array<string, true> $visited
     *
     * @throws RuntimeException when the max number of joins has been reached
     */
    private function joinRelations(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, bool $forceEager, bool $fetchPartial, string $parentAlias, array $options = [], array $normalizationContext = [], bool $wasLeftJoin = false, int &$joinCount = 0, ?int $currentDepth = null, ?string $parentAssociation = null, ?string $shapeClass = null, array $visited = []): iterable
    {
        if ($joinCount > $this->maxJoins) {
            throw new RuntimeException('The total number of joined relations has exceeded the specified maximum. Raise the limit if necessary with the "api_platform.eager_loading.max_joins" configuration key (https://api-platform.com/docs/core/performance/#eager-loading), or limit the maximum serialization depth using the "enable_max_depth" option of the Symfony serializer (https://symfony.com/doc/current/components/serializer.html#handling-serialization-depth).');
        }

        $currentDepth = $currentDepth > 0 ? $currentDepth - 1 : $currentDepth;
        $entityManager = $queryBuilder->getEntityManager();
        $classMetadata = $entityManager->getClassMetadata($resourceClass);
        $attributesMetadata = $this->classMetadataFactory?->getMetadataFor($shapeClass ?? $resourceClass)->getAttributesMetadata();
        if (null !== $shapeClass) {
            $visited[$resourceClass."\0".$shapeClass] = true;
        }

        foreach ($this->getRelations($classMetadata, $resourceClass, $shapeClass, $options) as $property => [$association, $propertyMetadata, $childShapeClass, $recurse]) {
            // Don't join if max depth is enabled and the current depth limit is reached
            if (0 === $currentDepth && ($normalizationContext[AbstractObjectNormalizer::ENABLE_MAX_DEPTH] ?? false)) {
                continue;
            }

            $mapping = $classMetadata->associationMappings[$association];

            if (
                // Always skip extra lazy associations
                ClassMetadata::FETCH_EXTRA_LAZY === $mapping['fetch']
                // We don't want to interfere with doctrine on this association
                || (false === $forceEager && ClassMetadata::FETCH_EAGER !== $mapping['fetch'])
            ) {
                continue;
            }

            // prepare the child context
            $childNormalizationContext = $normalizationContext;
            if (isset($normalizationContext[AbstractNormalizer::ATTRIBUTES])) {
                if ($inAttributes = isset($normalizationContext[AbstractNormalizer::ATTRIBUTES][$property])) {
                    $childNormalizationContext[AbstractNormalizer::ATTRIBUTES] = $normalizationContext[AbstractNormalizer::ATTRIBUTES][$property];
                }
            } else {
                $inAttributes = null;
            }

            $fetchEager = $propertyMetadata->getFetchEager();
            $uriTemplate = $propertyMetadata->getUriTemplate();

            if (false === $fetchEager || null !== $uriTemplate) {
                continue;
            }

            if (true !== $fetchEager && (false === $propertyMetadata->isReadable() || false === $inAttributes)) {
                continue;
            }

            // Avoid joining back to the parent that we just came from, but only on *ToOne relations
            if (
                null !== $parentAssociation
                && isset($mapping['inversedBy'])
                && $mapping['sourceEntity'] === $mapping['targetEntity']
                && $mapping['inversedBy'] === $parentAssociation
                && $mapping['type'] & ClassMetadata::TO_ONE
            ) {
                continue;
            }

            $existingJoin = QueryBuilderHelper::getExistingJoin($queryBuilder, $parentAlias, $association);

            if (null !== $existingJoin) {
                $associationAlias = $existingJoin->getAlias();
                $isLeftJoin = Join::LEFT_JOIN === $existingJoin->getJoinType();
            } else {
                $joinColumn = $mapping['joinColumns'][0] ?? ['nullable' => true];
                if (\is_array($joinColumn)) {
                    $isNullable = $joinColumn['nullable'] ?? true;
                } else {
                    $isNullable = $joinColumn->nullable ?? true;
                }

                $isLeftJoin = false !== $wasLeftJoin || true === $isNullable;
                $method = $isLeftJoin ? 'leftJoin' : 'innerJoin';

                $associationAlias = $queryNameGenerator->generateJoinAlias($association);
                $queryBuilder->{$method}(\sprintf('%s.%s', $parentAlias, $association), $associationAlias);
                ++$joinCount;
            }

            if (true === $fetchPartial && null !== $shapeClass) {
                $propertyOptions = null;
                yield [$mapping['targetEntity'], $associationAlias, null === $childShapeClass ? null : $this->getShapeFields($entityManager->getClassMetadata($mapping['targetEntity']), $childShapeClass, $options)];
            } elseif (true === $fetchPartial) {
                try {
                    $propertyOptions = $this->getPropertyContext($attributesMetadata[$property] ?? null, $options);
                    yield from $this->addSelect($queryBuilder, $mapping['targetEntity'], $associationAlias, $propertyOptions);
                } catch (ResourceClassNotFoundException) {
                    continue;
                }
            } else {
                $propertyOptions = null;
                yield [$resourceClass, $associationAlias, null];
            }

            // Avoid recursive joins for self-referencing relations
            if ($mapping['targetEntity'] === $resourceClass) {
                continue;
            }

            if (null !== $childShapeClass && isset($visited[$mapping['targetEntity']."\0".$childShapeClass])) {
                continue;
            }

            if (!$recurse) {
                continue;
            }

            if (isset($attributesMetadata[$property])) {
                $maxDepth = $attributesMetadata[$property]->getMaxDepth();

                // The current depth is the lowest max depth available in the ancestor tree.
                if (null !== $maxDepth && (null === $currentDepth || $maxDepth < $currentDepth)) {
                    $currentDepth = $maxDepth;
                }
            }

            $propertyOptions ??= $this->getPropertyContext($attributesMetadata[$property] ?? null, $options);
            yield from $this->joinRelations($queryBuilder, $queryNameGenerator, $mapping['targetEntity'], $forceEager, $fetchPartial, $associationAlias, $propertyOptions, $childNormalizationContext, $isLeftJoin, $joinCount, $currentDepth, $association, $childShapeClass, $visited);
        }
    }

    /**
     * @param ClassMetadata<object> $classMetadata
     *
     * @return iterable<string, array{0: string, 1: ApiProperty, 2: class-string|null, 3: bool}> the entity association, its property metadata, the shape class of the relation and whether to join its own relations
     */
    private function getRelations(ClassMetadata $classMetadata, string $entityClass, ?string $shapeClass, array $options): iterable
    {
        if (null === $shapeClass) {
            foreach ($classMetadata->associationMappings as $association => $mapping) {
                try {
                    $propertyMetadata = $this->propertyMetadataFactory->create($entityClass, $association, $options);
                } catch (PropertyNotFoundException) {
                    // skip properties not found
                    continue;
                    // @phpstan-ignore-next-line indeed this can be thrown by the SerializerPropertyMetadataFactory
                } catch (ResourceClassNotFoundException) {
                    // skip associations that are not resource classes
                    continue;
                }

                // Only join the relation's relations recursively if it's a readableLink
                yield $association => [$association, $propertyMetadata, null, true === $propertyMetadata->getFetchEager() || true === $propertyMetadata->isReadableLink()];
            }

            return;
        }

        foreach ($this->propertyNameCollectionFactory->create($shapeClass, $options) as $property) {
            try {
                $propertyMetadata = $this->propertyMetadataFactory->create($shapeClass, $property, $options);
            } catch (PropertyNotFoundException) {
                continue;
            }

            $type = $propertyMetadata->getNativeType();
            $shapeTargetClass = null === $type ? null : TypeHelper::getClassName(TypeHelper::getCollectionValueType($type) ?? $type);
            if (null === $shapeTargetClass) {
                continue;
            }

            $association = $this->mappedAssociationResolver->resolve($entityClass, $shapeClass, $property);
            if (null === $association || !isset($classMetadata->associationMappings[$association])) {
                continue;
            }

            if (true !== $propertyMetadata->getFetchEager() && true !== $propertyMetadata->isReadableLink() && $this->isLinkedResource($shapeTargetClass)) {
                // a collection of IRIs is still initialized to render each IRI
                if ($classMetadata->associationMappings[$association]['type'] & ClassMetadata::TO_MANY) {
                    yield $property => [$association, $propertyMetadata, null, false];
                }

                continue;
            }

            yield $property => [$association, $propertyMetadata, $shapeTargetClass, true];
        }
    }

    private function getShapeClass(string $entityClass, ?Operation $operation): ?string
    {
        if (null === $operation) {
            return null;
        }

        $output = $operation->getOutput();
        $outputClass = \is_array($output) ? ($output['class'] ?? null) : null;
        $shapeClass = $outputClass ?? $operation->getClass();
        if (null === $shapeClass || $shapeClass === $entityClass) {
            return null;
        }

        if ($operation->canMap()) {
            return $shapeClass;
        }

        $stateOptions = $operation->getStateOptions();
        if (null === $outputClass && $stateOptions instanceof Options && $stateOptions->getEntityClass() === $entityClass) {
            return $shapeClass;
        }

        return null;
    }

    /**
     * @param ClassMetadata<object> $targetClassMetadata
     *
     * @return list<string>|null null when the shape may read any field of the entity
     */
    private function getShapeFields(ClassMetadata $targetClassMetadata, string $shapeClass, array $options): ?array
    {
        $entityClass = $targetClassMetadata->getName();
        if (!empty($targetClassMetadata->subClasses) || $this->mappedAssociationResolver->isTransformed($entityClass, $shapeClass)) {
            return null;
        }

        $fields = [];
        foreach ($targetClassMetadata->getIdentifierFieldNames() as $identifier) {
            $fields[$identifier] = true;
        }

        foreach ($this->propertyNameCollectionFactory->create($shapeClass, $options) as $property) {
            $entityProperty = $this->mappedAssociationResolver->resolve($entityClass, $shapeClass, $property);
            if (null === $entityProperty) {
                return null;
            }

            if ($targetClassMetadata->hasField($entityProperty)) {
                $fields[$entityProperty] = true;
                continue;
            }

            if ($targetClassMetadata->hasAssociation($entityProperty)) {
                continue;
            }

            if (!isset($targetClassMetadata->embeddedClasses[$entityProperty])) {
                return null;
            }

            foreach ($targetClassMetadata->getFieldNames() as $field) {
                if (str_starts_with($field, $entityProperty.'.')) {
                    $fields[$field] = true;
                }
            }
        }

        return array_keys($fields);
    }

    private function isLinkedResource(string $class): bool
    {
        if (!$this->resourceClassResolver?->isResourceClass($class)) {
            return false;
        }

        return !$this->resourceMetadataCollectionFactory?->create($class)->isBlankNode();
    }

    private function getPropertyContext(?AttributeMetadataInterface $attributeMetadata, array $options): array
    {
        if (null === $attributeMetadata) {
            return $options;
        }

        $hasNormalizationContext = (isset($options['normalization_groups']) || isset($options['serializer_groups'])) && [] !== $attributeMetadata->getNormalizationContexts();
        $hasDenormalizationContext = (isset($options['denormalization_groups']) || isset($options['serializer_groups'])) && [] !== $attributeMetadata->getDenormalizationContexts();

        if (!$hasNormalizationContext && !$hasDenormalizationContext) {
            return $options;
        }

        $propertyOptions = $options;
        $propertyOptions['normalization_groups'] ??= $options['serializer_groups'];
        $propertyOptions['denormalization_groups'] ??= $options['serializer_groups'];
        // we don't rely on 'serializer_groups' anymore because `context` changes normalization and/or denormalization
        // but does not have options for both at the same time
        unset($propertyOptions['serializer_groups']);

        if ($hasNormalizationContext) {
            $originalGroups = $options['normalization_groups'] ?? $options['serializer_groups'];
            $propertyContext = $attributeMetadata->getNormalizationContextForGroups((array) $originalGroups);
            $propertyOptions['normalization_groups'] = $propertyContext[AbstractNormalizer::GROUPS] ?? $originalGroups;
        }
        if ($hasDenormalizationContext) {
            $originalGroups = $options['denormalization_groups'] ?? $options['serializer_groups'];
            $propertyContext = $attributeMetadata->getDenormalizationContextForGroups((array) $originalGroups);
            $propertyOptions['denormalization_groups'] = $propertyContext[AbstractNormalizer::GROUPS] ?? $originalGroups;
        }

        return $propertyOptions;
    }

    private function addSelect(QueryBuilder $queryBuilder, string $entity, string $associationAlias, array $propertyMetadataOptions): iterable
    {
        $select = [];
        $entityManager = $queryBuilder->getEntityManager();
        $targetClassMetadata = $entityManager->getClassMetadata($entity);
        if (!empty($targetClassMetadata->subClasses)) {
            yield [$entity, $associationAlias, null];

            return;
        }

        foreach ($this->propertyNameCollectionFactory->create($entity) as $property) {
            $propertyMetadata = $this->propertyMetadataFactory->create($entity, $property, $propertyMetadataOptions);

            if (true === $propertyMetadata->isIdentifier()) {
                $select[] = $property;
                continue;
            }

            // If it's an embedded property see below
            if (!\array_key_exists($property, $targetClassMetadata->embeddedClasses)) {
                $isFetchable = $propertyMetadata->isFetchable();
                // the field test allows to add methods to a Resource which do not reflect real database fields
                if ($targetClassMetadata->hasField($property) && (true === $isFetchable || $propertyMetadata->isReadable())) {
                    $select[] = $property;
                }

                continue;
            }

            // It's an embedded property, select relevant subfields
            foreach ($this->propertyNameCollectionFactory->create($targetClassMetadata->embeddedClasses[$property]['class']) as $embeddedProperty) {
                $isFetchable = $propertyMetadata->isFetchable();
                $propertyMetadata = $this->propertyMetadataFactory->create($entity, $property, $propertyMetadataOptions);
                $propertyName = "$property.$embeddedProperty";
                if ($targetClassMetadata->hasField($propertyName) && (true === $isFetchable || $propertyMetadata->isReadable())) {
                    $select[] = $propertyName;
                }
            }
        }

        yield [$entity, $associationAlias, $select];
    }
}
