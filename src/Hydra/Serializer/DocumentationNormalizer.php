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

namespace ApiPlatform\Hydra\Serializer;

use ApiPlatform\Documentation\Documentation;
use ApiPlatform\JsonLd\ContextBuilder;
use ApiPlatform\JsonLd\ContextBuilderInterface;
use ApiPlatform\JsonLd\Serializer\HydraPrefixTrait;
use ApiPlatform\JsonLd\SubtypePropertyScopeTrait;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\ErrorResource;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ViewResolverFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\SubtypeResolverInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\Metadata\Util\TypeHelper;
use ApiPlatform\Metadata\Util\UriTemplateHelper;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\TypeIdentifier;

use const ApiPlatform\JsonLd\HYDRA_CONTEXT;

/**
 * Creates a machine readable Hydra API documentation.
 *
 * @author Kévin Dunglas <dunglas@gmail.com>
 */
final class DocumentationNormalizer implements NormalizerInterface
{
    use HydraPrefixTrait;
    use SubtypePropertyScopeTrait;
    public const FORMAT = 'jsonld';

    public function __construct(
        private readonly ResourceMetadataCollectionFactoryInterface $resourceMetadataFactory,
        private readonly PropertyNameCollectionFactoryInterface $propertyNameCollectionFactory,
        private readonly PropertyMetadataFactoryInterface $propertyMetadataFactory,
        private readonly ResourceClassResolverInterface $resourceClassResolver,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ?NameConverterInterface $nameConverter = null,
        private readonly ?array $defaultContext = [],
        private readonly ?bool $entrypointEnabled = true,
        private readonly ?SubtypeResolverInterface $subtypeResolver = null,
        private readonly ?ViewResolverFactoryInterface $viewResolverFactory = null,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        $classes = [];
        $classIndexes = [];
        $subtypeClasses = [];
        $resourceParents = [];
        $entrypointProperties = [];
        $hydraPrefix = $this->getHydraPrefix($context + $this->defaultContext);
        $resourceClasses = array_fill_keys(iterator_to_array($data->getResourceNameCollection(), false), true);

        $resourceMetadataCollections = [];
        foreach ($data->getResourceNameCollection() as $resourceClass) {
            $resourceMetadataCollections[$resourceClass] = $this->resourceMetadataFactory->create($resourceClass);
        }

        $documentedCollectedClasses = [];
        foreach ($resourceMetadataCollections as $resourceMetadataCollection) {
            foreach ($resourceMetadataCollection as $resourceMetadata) {
                foreach ($resourceMetadata->getOperations() ?? [] as $operation) {
                    if (null !== $this->getOutputShortName($operation)) {
                        $documentedCollectedClasses[$operation->getOutput()['class']] = true;
                    }
                }
            }
        }

        $viewResolver = $this->viewResolverFactory?->create();
        $attachedOperations = [];
        foreach ($resourceMetadataCollections as $resourceClass => $resourceMetadataCollection) {
            if ($resourceMetadataCollection->isCollected() && !isset($documentedCollectedClasses[$resourceClass])) {
                continue;
            }

            foreach ($resourceMetadataCollection as $resourceMetadata) {
                if (true === $resourceMetadata->getHideHydraOperation()) {
                    continue;
                }

                $shortName = $resourceMetadata->getShortName();
                $prefixedShortName = "#$shortName";

                $classes[] = $this->getClass($resourceClass, $resourceMetadata, $shortName, $prefixedShortName, $context, $hydraPrefix, $attachedOperations, $viewResolver?->getViews($shortName) ?? []);
                $classIndexes[$resourceClass][] = array_key_last($classes);

                if (!$this->subtypeResolver?->getDirectSubtypes($resourceClass)) {
                    continue;
                }

                [$propertyNameContext, $propertyContext] = $this->getPropertyMetadataFactoryContext($resourceMetadata);
                $propertyNames = iterator_to_array($this->propertyNameCollectionFactory->create($resourceClass, $propertyNameContext), false);
                $mapping = $this->subtypeResolver->getMapping($resourceClass);
                if (null !== $mapping && !\in_array($mapping->getTypeProperty(), $propertyNames, true)) {
                    $classes[array_key_last($classes)][$hydraPrefix.'supportedProperty'][] = $this->getTypeProperty($resourceClass, $prefixedShortName, $shortName, $context, $hydraPrefix);
                }

                $scopes = $this->getSubtypePropertyScopes($this->subtypeResolver, $this->propertyMetadataFactory, $this->propertyNameCollectionFactory, $resourceClass, $propertyNames, $propertyNameContext, $propertyContext);
                $this->addSubtypeClasses($subtypeClasses, $resourceParents, $resourceClasses, $resourceClass, $prefixedShortName, $scopes, $propertyContext, $context, $hydraPrefix);
            }
        }

        foreach ($resourceMetadataCollections as $resourceMetadataCollection) {
            foreach ($resourceMetadataCollection as $resourceMetadata) {
                if (true === $resourceMetadata->getHideHydraOperation()) {
                    continue;
                }

                $shortName = $resourceMetadata->getShortName();
                $this->populateEntrypointProperties($resourceMetadata, $shortName, "#$shortName", $entrypointProperties, $hydraPrefix, $attachedOperations);
            }
        }

        foreach ($resourceParents as $resourceClass => $parents) {
            foreach ($classIndexes[$resourceClass] ?? [] as $index) {
                $subClassOfKeys = [];
                foreach ((array) ($classes[$index]['subClassOf'] ?? []) as $existing) {
                    $subClassOfKeys[$existing] = true;
                }
                $subClassOf = array_keys($subClassOfKeys + $parents);
                $classes[$index]['subClassOf'] = 1 === \count($subClassOf) ? $subClassOf[0] : $subClassOf;
            }
        }

        return $this->computeDoc($data, $this->getClasses($entrypointProperties, [...$classes, ...array_values($subtypeClasses)], $hydraPrefix), $hydraPrefix);
    }

    /**
     * Documents the subtypes of a discriminator map as subclasses of their parent, supporting the properties they declare.
     *
     * @param array<string, array<string, mixed>>                                                                                                                            $subtypeClasses
     * @param array<string, array<string, true>>                                                                                                                             $resourceParents
     * @param array<string, true>                                                                                                                                            $resourceClasses
     * @param array{array<class-string, array<string, array{class-string, ApiProperty|null}>>, array<string, string|list<string>>, array<class-string, array<string, true>>} $scopes
     */
    private function addSubtypeClasses(array &$subtypeClasses, array &$resourceParents, array $resourceClasses, string $class, string $classId, array $scopes, array $propertyContext, array $context, string $hydraPrefix): void
    {
        [$propertyScopes, $iris, $typeProperties] = $scopes;
        foreach ($this->subtypeResolver?->getDirectSubtypes($class) ?? [] as $subtype) {
            if (isset($resourceClasses[$subtype])) {
                $resourceParents[$subtype][$classId] = true;

                continue;
            }

            $subtypeId = $this->getClassId($subtype);
            if (isset($subtypeClasses[$subtypeId])) {
                continue;
            }

            $properties = [];
            foreach ($propertyScopes[$subtype] ?? [] as $propertyName => [$scope, $propertyMetadata]) {
                $scopeId = $this->getClassId($scope);
                $scopeName = $this->subtypeResolver->getTypeName($scope);
                if (isset($typeProperties[$subtype][$propertyName])) {
                    $properties[] = $this->getTypeProperty($subtype, $scopeId, $scopeName, $context, $hydraPrefix);

                    continue;
                }

                if ((true === $propertyMetadata->isIdentifier() && false === $propertyMetadata->isWritable()) || false === $propertyMetadata->getHydra()) {
                    continue;
                }

                if (isset($iris[$propertyName])) {
                    $propertyMetadata = $propertyMetadata->withIris($iris[$propertyName]);
                }

                $normalizedPropertyName = $this->nameConverter ? $this->nameConverter->normalize($propertyName, $subtype, self::FORMAT, $context) : $propertyName;
                $properties[] = $this->getProperty($propertyMetadata, $normalizedPropertyName, $scopeId, $scopeName, $hydraPrefix);
            }

            $subtypeClasses[$subtypeId] = [
                '@id' => $subtypeId,
                '@type' => $hydraPrefix.'Class',
                $hydraPrefix.'title' => $this->subtypeResolver->getTypeName($subtype),
                'subClassOf' => $classId,
                $hydraPrefix.'supportedProperty' => $properties,
                $hydraPrefix.'supportedOperation' => [],
            ];

            $this->addSubtypeClasses($subtypeClasses, $resourceParents, $resourceClasses, $subtype, $subtypeId, $scopes, $propertyContext, $context, $hydraPrefix);
        }
    }

    private function getClassId(string $class): string
    {
        return '#'.$this->subtypeResolver?->getTypeName($class);
    }

    /**
     * The type property of a discriminator map is not a property of the class, it is documented as one.
     */
    private function getTypeProperty(string $class, string $classId, string $shortName, array $context, string $hydraPrefix): array
    {
        $mapping = $this->subtypeResolver?->getMapping($class);
        $typeProperty = $mapping?->getTypeProperty() ?? '';
        $propertyMetadata = (new ApiProperty())->withNativeType(Type::string())->withReadable(true)->withWritable(true)->withRequired(null === $mapping?->getDefaultType());

        return $this->getProperty($propertyMetadata, $this->nameConverter?->normalize($typeProperty, $class, self::FORMAT, $context) ?? $typeProperty, $classId, $shortName, $hydraPrefix);
    }

    /**
     * Populates entrypoint properties.
     */
    private function populateEntrypointProperties(ApiResource $resourceMetadata, string $shortName, string $prefixedShortName, array &$entrypointProperties, string $hydraPrefix, array $attachedOperations): void
    {
        $hydraCollectionOperations = $this->getHydraOperations(true, $resourceMetadata, $hydraPrefix, $attachedOperations);
        if (empty($hydraCollectionOperations)) {
            return;
        }

        $entrypointProperty = [
            '@type' => $hydraPrefix.'SupportedProperty',
            $hydraPrefix.'property' => [
                '@id' => \sprintf('#Entrypoint/%s', lcfirst($shortName)),
                '@type' => $hydraPrefix.'Link',
                'domain' => '#Entrypoint',
                'owl:maxCardinality' => 1,
                'range' => 'hydra:Collection',
                $hydraPrefix.'memberAssertion' => [
                    $hydraPrefix.'property' => ['@id' => 'rdf:type'],
                    $hydraPrefix.'object' => ['@id' => $prefixedShortName],
                ],
                $hydraPrefix.'supportedOperation' => $hydraCollectionOperations,
            ],
            $hydraPrefix.'title' => "get{$shortName}Collection",
            $hydraPrefix.'description' => "The collection of $shortName resources",
            $hydraPrefix.'readable' => true,
            $hydraPrefix.'writeable' => false,
        ];

        if ($resourceMetadata->getDeprecationReason()) {
            $entrypointProperty['owl:deprecated'] = true;
        }

        $entrypointProperties[] = $entrypointProperty;
    }

    /**
     * Gets a Hydra class.
     */
    /**
     * @param list<HttpOperation> $views
     */
    private function getClass(string $resourceClass, ApiResource $resourceMetadata, string $shortName, string $prefixedShortName, array $context, string $hydraPrefix, array &$attachedOperations = [], array $views = []): array
    {
        $description = $resourceMetadata->getDescription();
        $isDeprecated = $resourceMetadata->getDeprecationReason();

        $class = [
            '@id' => $prefixedShortName,
            '@type' => $hydraPrefix.'Class',
            $hydraPrefix.'title' => $shortName,
            $hydraPrefix.'supportedProperty' => $this->getHydraProperties($resourceClass, $resourceMetadata, $shortName, $prefixedShortName, $context, $hydraPrefix, $attachedOperations, $views),
            $hydraPrefix.'supportedOperation' => $this->getHydraOperations(false, $resourceMetadata, $hydraPrefix),
        ];

        if (null !== $description) {
            $class[$hydraPrefix.'description'] = $description;
        }

        if ($resourceMetadata instanceof ErrorResource) {
            $class['subClassOf'] = 'Error';
        }

        $types = array_values(array_filter($resourceMetadata->getTypes() ?? [], static fn (string $type) => $type !== $prefixedShortName));
        if ($types) {
            $class['subClassOf'] = 1 === \count($types) ? $types[0] : $types;
        }

        if ($isDeprecated) {
            $class['owl:deprecated'] = true;
        }

        return $class;
    }

    /**
     * Creates context for property metatata factories.
     */
    private function getPropertyMetadataFactoryContext(ApiResource $resourceMetadata): array
    {
        $normalizationGroups = ($resourceMetadata->getNormalizationContext() ?? [])[AbstractNormalizer::GROUPS] ?? null;
        $denormalizationGroups = ($resourceMetadata->getDenormalizationContext() ?? [])[AbstractNormalizer::GROUPS] ?? null;

        if (\is_string($normalizationGroups)) {
            $normalizationGroups = [$normalizationGroups];
        }
        if (\is_string($denormalizationGroups)) {
            $denormalizationGroups = [$denormalizationGroups];
        }

        $propertyContext = [
            'normalization_groups' => $normalizationGroups,
            'denormalization_groups' => $denormalizationGroups,
        ];
        $propertyNameContext = [];

        if ($normalizationGroups) {
            $propertyNameContext['serializer_groups'] = $normalizationGroups;
        }

        if (!$denormalizationGroups) {
            return [$propertyNameContext, $propertyContext];
        }

        if (!isset($propertyNameContext['serializer_groups'])) {
            $propertyNameContext['serializer_groups'] = $denormalizationGroups;

            return [$propertyNameContext, $propertyContext];
        }

        foreach ($denormalizationGroups as $group) {
            $propertyNameContext['serializer_groups'][] = $group;
        }

        return [$propertyNameContext, $propertyContext];
    }

    /**
     * Gets Hydra properties.
     *
     * @param list<HttpOperation> $views
     */
    private function getHydraProperties(string $resourceClass, ApiResource $resourceMetadata, string $shortName, string $prefixedShortName, array $context, string $hydraPrefix = ContextBuilder::HYDRA_PREFIX, array &$attachedOperations = [], array $views = []): array
    {
        $classes = [$resourceClass => true];
        foreach ($views as $view) {
            $classes[$view->getOutput()['class']] = true;
        }
        foreach ($resourceMetadata->getOperations() as $operation) {
            /** @var Operation $operation */
            if (!$operation instanceof CollectionOperationInterface) {
                continue;
            }

            if (null !== $inputClass = $operation->getInput()['class'] ?? null) {
                $classes[$inputClass] = true;
            }

            if (null !== ($outputClass = $operation->getOutput()['class'] ?? null) && null === $this->getOutputShortName($operation) && null === $this->getViewOf($operation)) {
                $classes[$outputClass] = true;
            }
        }

        /** @var string[] $classes */
        $classes = array_keys($classes);
        $properties = [];
        [$propertyNameContext, $propertyContext] = $this->getPropertyMetadataFactoryContext($resourceMetadata);
        foreach ($classes as $class) {
            foreach ($this->propertyNameCollectionFactory->create($class, $propertyNameContext) as $propertyName) {
                $propertyMetadata = $this->propertyMetadataFactory->create($class, $propertyName, $propertyContext);

                if (true === $propertyMetadata->isIdentifier() && false === $propertyMetadata->isWritable()) {
                    continue;
                }

                if ($this->nameConverter) {
                    $propertyName = $this->nameConverter->normalize($propertyName, $class, self::FORMAT, $context);
                }

                if (isset($properties[$propertyName]) || false === $propertyMetadata->getHydra()) {
                    continue;
                }

                $operations = false === $propertyMetadata->isReadable() ? [] : $this->getUriTemplateOperations($propertyMetadata, $hydraPrefix, $attachedOperations);

                $properties[$propertyName] = $this->getProperty($propertyMetadata, $propertyName, $prefixedShortName, $shortName, $hydraPrefix, $operations);
            }
        }

        return array_values($properties);
    }

    private function getViewOf(Operation $operation): ?string
    {
        return $this->viewResolverFactory?->create()->getViewOf($operation)?->getShortName();
    }

    private function getOutputShortName(Operation $operation): ?string
    {
        $outputClass = $operation->getOutput()['class'] ?? null;
        if (null === $outputClass || $outputClass === $operation->getClass() || null !== $this->getViewOf($operation)) {
            return null;
        }

        return ($this->resourceMetadataFactory->create($outputClass)[0] ?? null)?->getShortName();
    }

    /**
     * Gets Hydra operations.
     */
    private function getHydraOperations(bool $collection, ApiResource $resourceMetadata, string $hydraPrefix = ContextBuilder::HYDRA_PREFIX, array $attachedOperations = []): array
    {
        $hydraOperations = [];
        foreach ($resourceMetadata->getOperations() as $operation) {
            if (true === $operation->getHideHydraOperation() || $operation instanceof NotExposed) {
                continue;
            }

            if (isset($attachedOperations[$this->getAttachedOperationKey($operation)])) {
                continue;
            }

            if (('POST' === $operation->getMethod() || $operation instanceof CollectionOperationInterface) !== $collection) {
                continue;
            }

            $hydraOperations[] = $this->getHydraOperation($operation, $operation->getShortName(), $hydraPrefix);
        }

        return $hydraOperations;
    }

    /**
     * Gets the collection operations a property exposes through its URI template, as AbstractItemNormalizer resolves them.
     *
     * Operations with URI variables are not reachable from the entrypoint, they are recorded in $attachedOperations to be documented only on the link.
     *
     * @return list<array<string, mixed>>
     */
    private function getUriTemplateOperations(ApiProperty $propertyMetadata, string $hydraPrefix, array &$attachedOperations): array
    {
        if (null === $uriTemplate = $propertyMetadata->getUriTemplate()) {
            return [];
        }

        $nativeType = $propertyMetadata->getNativeType();
        if ($nativeType?->isSatisfiedBy(static fn ($t) => $t instanceof CollectionType)) {
            $nativeType = TypeHelper::getCollectionValueType($nativeType);
        }

        $className = null;
        if (!$nativeType?->isSatisfiedBy(function (Type $type) use (&$className): bool {
            return $type instanceof ObjectType && $this->resourceClassResolver->isResourceClass($className = $type->getClassName());
        }) || null === $className) {
            return [];
        }

        $strippedUriTemplate = UriTemplateHelper::withoutFormatSuffix($uriTemplate);
        $hydraOperations = [];
        foreach ($this->resourceMetadataFactory->create($this->resourceClassResolver->getResourceClass(null, $className)) as $resourceMetadata) {
            foreach ($resourceMetadata->getOperations() ?? [] as $operation) {
                if (true === $operation->getHideHydraOperation() || $operation instanceof NotExposed) {
                    continue;
                }

                if (null === $operation->getUriTemplate() || UriTemplateHelper::withoutFormatSuffix($operation->getUriTemplate()) !== $strippedUriTemplate) {
                    continue;
                }

                if ('POST' !== $operation->getMethod() && !$operation instanceof CollectionOperationInterface) {
                    continue;
                }

                if ($operation->getUriVariables()) {
                    $attachedOperations[$this->getAttachedOperationKey($operation)] = true;
                }

                $hydraOperations[] = $this->getHydraOperation($operation, $operation->getShortName(), $hydraPrefix);
            }
        }

        return $hydraOperations;
    }

    private function getAttachedOperationKey(HttpOperation $operation): string
    {
        return $operation->getShortName().' '.$operation->getMethod().' '.UriTemplateHelper::withoutFormatSuffix($operation->getUriTemplate() ?? '');
    }

    /**
     * Gets and populates if applicable a Hydra operation.
     */
    private function getHydraOperation(HttpOperation $operation, string $prefixedShortName, string $hydraPrefix): array
    {
        $method = $operation->getMethod() ?: 'GET';

        $hydraOperation = $operation->getHydraContext() ?? [];
        if ($operation->getDeprecationReason()) {
            $hydraOperation['owl:deprecated'] = true;
        }

        $shortName = $operation->getShortName();
        $inputMetadata = $operation->getInput() ?? [];
        $outputMetadata = $operation->getOutput() ?? [];

        $inputClass = \array_key_exists('class', $inputMetadata) ? $inputMetadata['class'] : false;
        $outputClass = \array_key_exists('class', $outputMetadata) ? $outputMetadata['class'] : false;
        $returns = $this->getViewOf($operation) ?? $this->getOutputShortName($operation) ?? $prefixedShortName;

        if ('GET' === $method && $operation instanceof CollectionOperationInterface) {
            $hydraOperation += [
                '@type' => [$hydraPrefix.'Operation', 'schema:FindAction'],
                $hydraPrefix.'description' => "Retrieves the collection of $shortName resources.",
                'returns' => null === $outputClass ? 'owl:Nothing' : $hydraPrefix.'Collection',
            ];
        } elseif ('GET' === $method) {
            $hydraOperation += [
                '@type' => [$hydraPrefix.'Operation', 'schema:FindAction'],
                $hydraPrefix.'description' => "Retrieves a $shortName resource.",
                'returns' => null === $outputClass ? 'owl:Nothing' : $returns,
            ];
        } elseif ('PATCH' === $method) {
            $hydraOperation += [
                '@type' => $hydraPrefix.'Operation',
                $hydraPrefix.'description' => "Updates the $shortName resource.",
                'returns' => null === $outputClass ? 'owl:Nothing' : $returns,
                'expects' => null === $inputClass ? 'owl:Nothing' : $prefixedShortName,
            ];

            if (null !== $inputClass) {
                $possibleValue = [];
                foreach ($operation->getInputFormats() ?? [] as $mimeTypes) {
                    foreach ($mimeTypes as $mimeType) {
                        $possibleValue[] = $mimeType;
                    }
                }

                $hydraOperation['expectsHeader'] = [['headerName' => 'Content-Type', 'possibleValue' => $possibleValue]];
            }
        } elseif ('POST' === $method) {
            $hydraOperation += [
                '@type' => [$hydraPrefix.'Operation', 'schema:CreateAction'],
                $hydraPrefix.'description' => "Creates a $shortName resource.",
                'returns' => null === $outputClass ? 'owl:Nothing' : $returns,
                'expects' => null === $inputClass ? 'owl:Nothing' : $prefixedShortName,
            ];
        } elseif ('PUT' === $method) {
            $hydraOperation += [
                '@type' => [$hydraPrefix.'Operation', 'schema:ReplaceAction'],
                $hydraPrefix.'description' => "Replaces the $shortName resource.",
                'returns' => null === $outputClass ? 'owl:Nothing' : $returns,
                'expects' => null === $inputClass ? 'owl:Nothing' : $prefixedShortName,
            ];
        } elseif ('DELETE' === $method) {
            $hydraOperation += [
                '@type' => [$hydraPrefix.'Operation', 'schema:DeleteAction'],
                $hydraPrefix.'description' => "Deletes the $shortName resource.",
                'returns' => 'owl:Nothing',
            ];
        }

        $hydraOperation[$hydraPrefix.'method'] ??= $method;
        $hydraOperation[$hydraPrefix.'title'] ??= strtolower($method).$shortName.($operation instanceof CollectionOperationInterface ? 'Collection' : '');

        ksort($hydraOperation);

        return $hydraOperation;
    }

    /**
     * Gets the range of the property.
     */
    private function getRange(ApiProperty $propertyMetadata): array|string|null
    {
        $jsonldContext = $propertyMetadata->getJsonldContext();

        if (isset($jsonldContext['@type'])) {
            return $jsonldContext['@type'];
        }

        $types = [];

        $nativeType = $propertyMetadata->getNativeType();
        if (null === $nativeType) {
            return null;
        }

        if ($nativeType->isSatisfiedBy(static fn ($t) => $t instanceof CollectionType)) {
            $nativeType = TypeHelper::getCollectionValueType($nativeType);
        }

        // Check for specific types after potentially unwrapping the collection
        if (null === $nativeType) {
            return null; // Should not happen if collection had a value type, but safety check
        }

        if ($nativeType->isIdentifiedBy(TypeIdentifier::STRING)) {
            $types[] = 'xsd:string';
        }

        if ($nativeType->isIdentifiedBy(TypeIdentifier::INT)) {
            $types[] = 'xsd:integer';
        }

        if ($nativeType->isIdentifiedBy(TypeIdentifier::FLOAT)) {
            $types[] = 'xsd:decimal';
        }

        if ($nativeType->isIdentifiedBy(TypeIdentifier::BOOL)) {
            $types[] = 'xsd:boolean';
        }

        if ($nativeType->isIdentifiedBy(\DateTimeInterface::class)) {
            $types[] = 'xsd:dateTime';
        }

        /** @var class-string|null $className */
        $className = null;

        $typeIsResourceClass = function (Type $type) use (&$className): bool {
            return $type instanceof ObjectType && $this->resourceClassResolver->isResourceClass($className = $type->getClassName());
        };

        if ($nativeType->isSatisfiedBy($typeIsResourceClass) && $className) {
            $resourceMetadata = $this->resourceMetadataFactory->create($this->resourceClassResolver->getResourceClass(null, $className));
            $operation = $resourceMetadata->getOperation();

            if (!\in_array("#{$operation->getShortName()}", $types, true)) {
                $types[] = "#{$operation->getShortName()}";
            }
        }

        if ([] === $types) {
            return null;
        }

        $types = array_unique($types);

        return 1 === \count($types) ? $types[0] : $types;
    }

    private function isSingleRelation(ApiProperty $propertyMetadata): bool
    {
        $nativeType = $propertyMetadata->getNativeType();
        if (null === $nativeType) {
            return false;
        }

        if ($nativeType instanceof CollectionType) {
            return false;
        }

        $typeIsResourceClass = function (Type $type) use (&$className): bool {
            return $type instanceof ObjectType && $this->resourceClassResolver->isResourceClass($className = $type->getClassName());
        };

        return $nativeType->isSatisfiedBy($typeIsResourceClass);
    }

    /**
     * Builds the classes array.
     */
    private function getClasses(array $entrypointProperties, array $classes, string $hydraPrefix = ContextBuilder::HYDRA_PREFIX): array
    {
        if ($this->entrypointEnabled) {
            $classes[] = [
                '@id' => '#Entrypoint',
                '@type' => $hydraPrefix.'Class',
                $hydraPrefix.'title' => 'Entrypoint',
                $hydraPrefix.'supportedProperty' => $entrypointProperties,
                $hydraPrefix.'supportedOperation' => [
                    '@type' => $hydraPrefix.'Operation',
                    $hydraPrefix.'method' => 'GET',
                    $hydraPrefix.'title' => 'index',
                    $hydraPrefix.'description' => 'The API Entrypoint.',
                    $hydraPrefix.'returns' => 'Entrypoint',
                ],
            ];
        }

        $classes[] = [
            '@id' => '#ConstraintViolationList',
            '@type' => $hydraPrefix.'Class',
            $hydraPrefix.'title' => 'ConstraintViolationList',
            $hydraPrefix.'description' => 'A constraint violation List.',
            $hydraPrefix.'supportedProperty' => [
                [
                    '@type' => $hydraPrefix.'SupportedProperty',
                    $hydraPrefix.'property' => [
                        '@id' => '#ConstraintViolationList/propertyPath',
                        '@type' => 'rdf:Property',
                        'rdfs:label' => 'propertyPath',
                        'domain' => '#ConstraintViolationList',
                        'range' => 'xsd:string',
                    ],
                    $hydraPrefix.'title' => 'propertyPath',
                    $hydraPrefix.'description' => 'The property path of the violation',
                    $hydraPrefix.'readable' => true,
                    $hydraPrefix.'writeable' => false,
                ],
                [
                    '@type' => $hydraPrefix.'SupportedProperty',
                    $hydraPrefix.'property' => [
                        '@id' => '#ConstraintViolationList/message',
                        '@type' => 'rdf:Property',
                        'rdfs:label' => 'message',
                        'domain' => '#ConstraintViolationList',
                        'range' => 'xsd:string',
                    ],
                    $hydraPrefix.'title' => 'message',
                    $hydraPrefix.'description' => 'The message associated with the violation',
                    $hydraPrefix.'readable' => true,
                    $hydraPrefix.'writeable' => false,
                ],
            ],
        ];

        return $classes;
    }

    /**
     * Gets a property definition.
     */
    private function getProperty(ApiProperty $propertyMetadata, string $propertyName, string $prefixedShortName, string $shortName, string $hydraPrefix, array $operations = []): array
    {
        if ($iri = $propertyMetadata->getIris()) {
            $iri = 1 === (is_countable($iri) ? \count($iri) : 0) ? $iri[0] : $iri;
        }

        if (!isset($iri)) {
            $iri = "#$shortName/$propertyName";
        }

        $propertyData = ($propertyMetadata->getJsonldContext()[$hydraPrefix.'property'] ?? []) + [
            '@id' => $iri,
            '@type' => false === $propertyMetadata->isReadableLink() ? $hydraPrefix.'Link' : 'rdf:Property',
            'domain' => $prefixedShortName,
            'label' => $propertyName,
        ];

        if ($operations) {
            if (!isset($propertyMetadata->getJsonldContext()[$hydraPrefix.'property']['@type'])) {
                $propertyData['@type'] = $hydraPrefix.'Link';
            }

            $propertyData[$hydraPrefix.'supportedOperation'] = $operations;
        }

        if (!isset($propertyData['owl:deprecated']) && $propertyMetadata->getDeprecationReason()) {
            $propertyData['owl:deprecated'] = true;
        }

        if (!isset($propertyData['owl:maxCardinality']) && $this->isSingleRelation($propertyMetadata)) {
            $propertyData['owl:maxCardinality'] = 1;
        }

        if (!isset($propertyData['range']) && null !== $range = $this->getRange($propertyMetadata)) {
            $propertyData['range'] = $range;
        }

        $property = [
            '@type' => $hydraPrefix.'SupportedProperty',
            $hydraPrefix.'property' => $propertyData,
            $hydraPrefix.'title' => $propertyMetadata->getJsonldContext()[$hydraPrefix.'title'] ?? $propertyName,
            $hydraPrefix.'required' => $propertyMetadata->isRequired() ?? false,
            $hydraPrefix.'readable' => $propertyMetadata->isReadable(),
            $hydraPrefix.'writeable' => $propertyMetadata->isWritable() || $propertyMetadata->isInitializable(),
        ];

        if (null !== $description = $propertyMetadata->getDescription()) {
            $property[$hydraPrefix.'description'] = $description;
        }

        return $property;
    }

    /**
     * Computes the documentation.
     */
    private function computeDoc(Documentation $object, array $classes, string $hydraPrefix = ContextBuilder::HYDRA_PREFIX): array
    {
        $doc = ['@context' => $this->getContext($hydraPrefix), '@id' => $this->urlGenerator->generate('api_doc', ['_format' => self::FORMAT]), '@type' => $hydraPrefix.'ApiDocumentation'];

        if ('' !== $object->getTitle()) {
            $doc[$hydraPrefix.'title'] = $object->getTitle();
        }

        if ('' !== $object->getDescription()) {
            $doc[$hydraPrefix.'description'] = $object->getDescription();
        }

        if ($this->entrypointEnabled) {
            $doc[$hydraPrefix.'entrypoint'] = $this->urlGenerator->generate('api_entrypoint');
        }
        $doc[$hydraPrefix.'supportedClass'] = $classes;

        return $doc;
    }

    /**
     * Builds the JSON-LD context for the API documentation.
     */
    private function getContext(string $hydraPrefix = ContextBuilder::HYDRA_PREFIX): array
    {
        return [
            HYDRA_CONTEXT,
            [
                '@vocab' => $this->urlGenerator->generate('api_doc', ['_format' => self::FORMAT], UrlGeneratorInterface::ABS_URL).'#',
                'schema' => ContextBuilderInterface::SCHEMA_ORG_NS,
                'domain' => ['@id' => 'rdfs:domain', '@type' => '@id'],
                'range' => ['@id' => 'rdfs:range', '@type' => '@id'],
                'subClassOf' => ['@id' => 'rdfs:subClassOf', '@type' => '@id'],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return self::FORMAT === $format && $data instanceof Documentation;
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedTypes(?string $format): array
    {
        return self::FORMAT === $format ? [Documentation::class => true] : [];
    }
}
