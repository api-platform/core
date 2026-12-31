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

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Exception\AccessDeniedException;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\Exception\PropertyNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceAccessCheckerInterface;
use ApiPlatform\Metadata\ResourceAwareInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\SubtypeResolverInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\Metadata\Util\ClassInfoTrait;
use ApiPlatform\Metadata\Util\CloneTrait;
use ApiPlatform\Metadata\Util\IriHelper;
use ApiPlatform\State\Exception\UnprocessableValueException;
use ApiPlatform\State\SerializerContextBuilderInterface;
use Symfony\Component\PropertyAccess\Exception\InvalidArgumentException as PropertyAccessInvalidArgumentException;
use Symfony\Component\PropertyAccess\Exception\InvalidTypeException;
use Symfony\Component\PropertyAccess\Exception\NoSuchPropertyException;
use Symfony\Component\PropertyAccess\Exception\UninitializedPropertyException;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Serializer\Encoder\CsvEncoder;
use Symfony\Component\Serializer\Encoder\XmlEncoder;
use Symfony\Component\Serializer\Exception\LogicException;
use Symfony\Component\Serializer\Exception\MissingConstructorArgumentsException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\RuntimeException;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorMapping;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactoryInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\CompositeTypeInterface;
use Symfony\Component\TypeInfo\Type\EnumType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\Type\WrappingTypeInterface;
use Symfony\Component\TypeInfo\TypeIdentifier;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Base item normalizer.
 *
 * @author Kévin Dunglas <dunglas@gmail.com>
 */
abstract class AbstractItemNormalizer extends AbstractObjectNormalizer implements ResetInterface
{
    use CacheKeyTrait;
    use ClassInfoTrait;
    use CloneTrait;
    use ContextTrait;
    use InputOutputMetadataTrait;
    use OperationContextTrait;
    /**
     * Flag to control whether to one relation with the value `null` should be output
     * when normalizing or omitted.
     */
    public const SKIP_NULL_TO_ONE_RELATIONS = 'skip_null_to_one_relations';
    private const TYPE_PROPERTY_FORMAT = 'api_type_property_format';

    public const MERGE_PATCH_MAPS = 'api_merge_patch_maps';

    protected PropertyAccessorInterface $propertyAccessor;
    protected array $localCache = [];
    protected array $localFactoryOptionsCache = [];
    protected array $safeCacheKeysCache = [];
    protected array $attributesCache = [];
    protected ?ResourceAccessCheckerInterface $resourceAccessChecker;

    /** @var array<string, array{class: class-string, mappings: list<ClassDiscriminatorMapping>, typeMappings: array<string, ClassDiscriminatorMapping>, typeProperties: list<string>}|null> */
    private array $discriminatorMappingCache = [];

    /** @var array<string, string|false> */
    private array $discriminatorTypePropertyCache = [];

    private ?QueryParametersResolver $queryParametersResolver = null;

    public function __construct(protected PropertyNameCollectionFactoryInterface $propertyNameCollectionFactory, protected PropertyMetadataFactoryInterface $propertyMetadataFactory, protected IriConverterInterface $iriConverter, protected ResourceClassResolverInterface $resourceClassResolver, ?PropertyAccessorInterface $propertyAccessor = null, ?NameConverterInterface $nameConverter = null, ?ClassMetadataFactoryInterface $classMetadataFactory = null, array $defaultContext = [], ?ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory = null, ?ResourceAccessCheckerInterface $resourceAccessChecker = null, protected ?TagCollectorInterface $tagCollector = null, protected ?OperationResourceClassResolverInterface $operationResourceResolver = null, protected readonly ?SubtypeResolverInterface $subtypeResolver = null)
    {
        if (!isset($defaultContext['circular_reference_handler'])) {
            $defaultContext['circular_reference_handler'] = fn ($object): ?string => $this->iriConverter->getIriFromResource($object);
        }

        // Symfony's class metadata and reflection need a real PHP class: the resource name is in context['resource_class']
        parent::__construct($classMetadataFactory, $nameConverter, null, null, fn (object $object): string => $this->getRealClassName($object::class), $defaultContext);
        $this->propertyAccessor = $propertyAccessor ?: PropertyAccess::createPropertyAccessor();
        $this->resourceAccessChecker = $resourceAccessChecker;
        $this->resourceMetadataCollectionFactory = $resourceMetadataCollectionFactory;
    }

    /**
     * {@inheritdoc}
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        if (!\is_object($data) || is_iterable($data)) {
            return false;
        }

        $class = $this->resolveNormalizationClass($data, $context);

        if (($context['output']['class'] ?? null) === $class) {
            return true;
        }

        if (isset($context['api_platform_output_class']) && $context['api_platform_output_class'] === $class) {
            return true;
        }

        return $this->resourceClassResolver->isResourceClass($class);
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedTypes(?string $format): array
    {
        return [
            'object' => false,
        ];
    }

    /**
     * {@inheritdoc}
     *
     * @throws LogicException
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $resourceClass = $context['force_resource_class'] ?? $this->getObjectClass($data);
        // Prevent force_resource_class from leaking to child property normalizations
        unset($context['force_resource_class']);
        if ($outputClass = $this->getOutputClass($context)) {
            return $this->normalizeOutput($data, $outputClass, $format, $context);
        }

        $context = $this->prepareResourceContext($resourceClass, $context);

        $context['api_normalize'] = true;
        $iri = $context['iri'] ??= $this->iriConverter->getIriFromResource($data, UrlGeneratorInterface::ABS_URL, $context['operation'] ?? null, $context);

        /*
         * When true, converts the normalized data array of a resource into an
         * IRI, if the normalized data array is empty.
         *
         * This is useful when traversing from a non-resource towards an attribute
         * which is a resource, as we do not have the benefit of {@see ApiProperty::isReadableLink}.
         *
         * It must not be propagated to resources, as {@see ApiProperty::isReadableLink}
         * should take effect.
         */
        $emptyResourceAsIri = $context['api_empty_resource_as_iri'] ?? false;
        unset($context['api_empty_resource_as_iri']);

        if (!$this->tagCollector && isset($context['resources'])) {
            $context['resources'][$iri] = $iri;
        }

        if (!isset($context['cache_key'])) {
            $context['cache_key'] = $this->isCacheKeySafe($context) ? $this->getCacheKey($format, $context) : false;
        } elseif (false !== $context['cache_key'] && !$this->isCacheKeySafe($context)) {
            $context['cache_key'] = false;
        }

        $context['object'] = $data;
        $context['format'] = $format;

        $data = parent::normalize($data, $format, $context);

        $context['data'] = $data;
        unset($context['property_metadata'], $context['api_attribute']);

        if ($emptyResourceAsIri && \is_array($data) && 0 === \count($data)) {
            $context['data'] = $iri;

            if ($this->tagCollector) {
                $this->tagCollector->collect($context);
            }

            return $iri;
        }

        if ($this->tagCollector) {
            $this->tagCollector->collect($context);
        }

        return $data;
    }

    private function resolveNormalizationClass(object $data, array $context): string
    {
        $class = $this->getObjectClass($data);

        // Only honor force_resource_class if the resolver confirms this object
        // maps to the operation's resource class (prevents context leakage to
        // unrelated objects like DateTimeImmutable)
        if (!isset($context['force_resource_class']) || $context['force_resource_class'] === $class) {
            return $class;
        }

        $operation = $context['operation'] ?? $context['root_operation'] ?? null;
        if (!$operation || !$this->operationResourceResolver) {
            return $class;
        }

        return $this->operationResourceResolver->resolve($data, $operation) !== $class ? $context['force_resource_class'] : $class;
    }

    private function normalizeOutput(mixed $data, string $outputClass, ?string $format, array $context): array|string|int|float|bool|\ArrayObject|null
    {
        if (!$this->serializer instanceof NormalizerInterface) {
            throw new LogicException('Cannot normalize the output because the injected serializer is not a normalizer');
        }

        unset($context['output'], $context['operation'], $context['operation_name']);
        $context['resource_class'] = $outputClass;
        $context['api_sub_level'] = true;
        $context['api_platform_output'] = true;
        $context['api_platform_output_class'] = $outputClass;
        $context[self::ALLOW_EXTRA_ATTRIBUTES] = false;

        if ($this->isCollected($outputClass)) {
            return $this->normalize($data, $format, $context);
        }

        return $this->serializer->normalize($data, $format, $context);
    }

    private function prepareResourceContext(string $resourceClass, array $context): array
    {
        // Never remove this, with `application/json` we don't use our AbstractCollectionNormalizer and we need
        // to remove the collection operation from our context or we'll introduce security issues
        if (isset($context['operation']) && $context['operation'] instanceof CollectionOperationInterface) {
            unset($context['operation_name'], $context['operation'], $context['iri']);
        }

        if ($this->resourceClassResolver->isResourceClass($resourceClass)) {
            $context = $this->initContext($resourceClass, $context);
        }

        return $context;
    }

    /**
     * {@inheritdoc}
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        if (($context['input']['class'] ?? null) === $type) {
            return true;
        }

        if (isset($context['api_platform_input_class']) && $context['api_platform_input_class'] === $type) {
            return true;
        }

        if (null !== $this->getNamedResource($type, $context)) {
            return true;
        }

        return $this->localCache[$type] ?? $this->localCache[$type] = $this->resourceClassResolver->isResourceClass($type);
    }

    /**
     * {@inheritdoc}
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        $replacedClass = $context[SerializerContextBuilderInterface::REPLACED_CLASS] ?? null;
        unset($context[SerializerContextBuilderInterface::REPLACED_CLASS]);
        $isRoot = !isset($context['deserialization_path']) && (isset($context['operation']) || ($context['api_platform_input'] ?? false));

        if ($inputClass = $this->getInputClass($context)) {
            if (!$this->serializer instanceof DenormalizerInterface) {
                throw new LogicException('Cannot denormalize the input because the injected serializer is not a denormalizer');
            }

            unset($context['input'], $context['operation'], $context['operation_name'], $context['uri_variables']);
            $context['resource_class'] = $inputClass;
            $context['api_platform_input'] = true;
            $context['api_platform_input_class'] = $inputClass;

            try {
                return $this->serializer->denormalize($data, $inputClass, $format, $context);
            } catch (NotNormalizableValueException|MissingConstructorArgumentsException $e) {
                throw new UnexpectedValueException('The input data is misformatted.', $e->getCode(), $e);
            }
        }

        $target = $this->resolveDenormalizationTarget($data, $type, $format, $context, $replacedClass);
        $data = $target->data;
        $context = $target->context;

        if (\is_string($data)) {
            if ($isRoot) {
                throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type of the "%s" resource must be "array" (nested document), "string" given.', $target->resourceClass), $data, ['array'], null, true);
            }

            return $this->getResourceFromIri($data, $context, $target->resourceClass);
        }

        if (!\is_array($data)) {
            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type of the "%s" resource must be "array" (nested document) or "string" (IRI), "%s" given.', $target->resourceClass, \gettype($data)), $data, ['array', 'string'], $context['deserialization_path'] ?? null);
        }

        unset($context['relation_native_type']);

        $previousObject = $this->clone($target->objectToPopulate);
        $object = parent::denormalize($data, $target->class, $format, $context);

        // The deserialization is going to fail, and the security expressions may read a property that was not initialized
        if (\count($context['not_normalizable_value_exceptions'] ?? []) > 0) {
            return $object;
        }

        $options = $this->getFactoryOptions($context);
        $propertyNames = iterator_to_array($this->propertyNameCollectionFactory->create($target->resourceClass, $options));

        $operation = $context['operation'] ?? null;
        $throwOnAccessDenied = $operation?->getExtraProperties()['throw_on_access_denied'] ?? false;
        $securityMessage = $operation?->getSecurityMessage() ?? null;

        // Revert attributes that aren't allowed to be changed after a post-denormalize check
        foreach ($this->getDenormalizedAttributes($data, $target->resourceClass, $format, $context) as $attribute) {
            try {
                $propertyMetadata = $this->propertyMetadataFactory->create($target->resourceClass, $attribute, $options);
            } catch (PropertyNotFoundException) {
                continue;
            }

            $attributeExtraProperties = $propertyMetadata->getExtraProperties();
            $throwOnPropertyAccessDenied = $attributeExtraProperties['throw_on_access_denied'] ?? $throwOnAccessDenied;
            if (!\in_array($attribute, $propertyNames, true)) {
                continue;
            }

            if (!$this->canAccessAttributePostDenormalize($object, $previousObject, $attribute, $context)) {
                if ($throwOnPropertyAccessDenied || (null !== $target->objectToPopulate && null === $previousObject)) {
                    throw new AccessDeniedException($securityMessage ?? 'Access denied', detail: $securityMessage);
                }

                $revertValue = null !== $previousObject
                    ? $this->propertyAccessor->getValue($previousObject, $attribute)
                    : $propertyMetadata->getDefault();

                if (!$this->propertyAccessor->isWritable($object, $attribute)) {
                    if ($this->propertyAccessor->isReadable($object, $attribute) && $this->propertyAccessor->getValue($object, $attribute) === $revertValue) {
                        continue;
                    }

                    throw new AccessDeniedException($securityMessage ?? 'Access denied', detail: $securityMessage);
                }

                $this->setValue($object, $attribute, $revertValue);
            }
        }

        return $object;
    }

    private function resolveDenormalizationTarget(mixed $data, string $type, ?string $format, array $context, mixed $replacedClass): DenormalizationTarget
    {
        if (null !== $namedResource = $this->getNamedResource($type, $context)) {
            $context['api_denormalize'] = true;

            return new DenormalizationTarget($type, $namedResource, $this->extractObjectToPopulate($type, $context, static::OBJECT_TO_POPULATE), $data, $context);
        }

        $resourceClass = $type;
        $objectToPopulate = $this->extractObjectToPopulate($resourceClass, $context, static::OBJECT_TO_POPULATE);
        $populatedClass = null !== $objectToPopulate ? $this->getObjectClass($objectToPopulate) : null;
        $replacedRealClass = \is_string($replacedClass) ? $this->getRealClassName($replacedClass) : null;

        // An IRI references an existing resource, its type is resolved when it is retrieved
        if (null === $objectToPopulate && !\is_string($data)) {
            $type = $this->resolveDiscriminatedType($data, $type, $replacedRealClass, $format, $context);
        }

        $context['api_denormalize'] = true;

        if (!$this->resourceClassResolver->isResourceClass($type)) {
            if (null !== $concreteClass = $this->getPinnedInputClass($type, $populatedClass, $context)) {
                $resourceClass = $context['resource_class'] = $concreteClass;
            }

            return new DenormalizationTarget($type, $resourceClass, $objectToPopulate, $data, $context);
        }

        $resourceClass = $this->resourceClassResolver->getResourceClass($objectToPopulate, $type);
        $context['resource_class'] = $resourceClass;

        if (!\is_array($data)) {
            return new DenormalizationTarget($type, $resourceClass, $objectToPopulate, $data, $context);
        }

        if (null !== $discriminatorMapping = $this->getDiscriminatorMapping($resourceClass, $populatedClass ?? $type)) {
            $data = $this->prepareDiscriminatedData($data, $discriminatorMapping, $populatedClass, $replacedRealClass, $type, $resourceClass, $context, $format);
            $resourceClass = $context['resource_class'] = $discriminatorMapping['class'];
        } elseif (null !== $existingClass = $populatedClass ?? $replacedRealClass) {
            $this->validateTypeAgainstParentMappings($data, $existingClass, $context, $format);
        }

        return new DenormalizationTarget($type, $resourceClass, $objectToPopulate, $data, $context);
    }

    private function resolveDiscriminatedType(mixed $data, string $type, ?string $replacedRealClass, ?string $format, array $context): string
    {
        $normalizedData = \is_scalar($data) ? [$data] : $this->prepareForDenormalization($data);
        $resolvedTypes = [];
        do {
            $resolvedTypes[$type] = true;
            if (null !== $this->subtypeResolver && null !== $replacedRealClass && is_a($replacedRealClass, $type, true) && null !== ($typeMapping = $this->classDiscriminatorResolver?->getMappingForClass($type)) && !isset($normalizedData[$this->getTypePropertyKey($typeMapping->getTypeProperty(), $type, $format, $context)])) {
                return $replacedRealClass;
            }

            $type = $this->getClassDiscriminatorResolvedClass($normalizedData, $type, $context + [self::TYPE_PROPERTY_FORMAT => $format]);
        } while (null !== $this->subtypeResolver && !isset($resolvedTypes[$type]));

        return $type;
    }

    private function getPinnedInputClass(string $type, ?string $populatedClass, array $context): ?string
    {
        if (!($context['api_platform_input'] ?? false) || !isset($context['resource_class'])) {
            return null;
        }

        // A discriminated input DTO base (not itself a resource) resolves to a concrete
        // subclass here: pin the resource class to that concrete class so constructor and
        // setter argument metadata is read from the subclass and not the abstract base,
        // which lacks subclass-only properties (and thus their types). The concrete is the
        // discriminator-resolved $type on a fresh denormalization, or the class of the object
        // being populated (e.g. PATCH), where $type is left as the abstract base.
        $concreteClass = $populatedClass ?? $type;

        return $concreteClass !== $context['resource_class'] ? $concreteClass : null;
    }

    /**
     * @return string[]
     */
    private function getDenormalizedAttributes(array $data, string $resourceClass, ?string $format, array $context): array
    {
        $attributes = [];

        if ($this->classMetadataFactory?->hasMetadataFor($resourceClass)) {
            foreach ($this->classMetadataFactory->getMetadataFor($resourceClass)->getAttributesMetadata() as $propertyName => $attributeMetadata) {
                $elements = $attributeMetadata->getSerializedPath()?->getElements();
                if (!$elements || !$this->hasNestedValue($elements, $data)) {
                    continue;
                }

                $attributes[] = $propertyName;
                $data = $this->removeNestedValue($elements, $data);
            }
        }

        foreach (array_keys($data) as $key) {
            $attributes[] = $this->nameConverter ? $this->nameConverter->denormalize((string) $key, $resourceClass, $format, $context) : (string) $key;
        }

        return array_values(array_unique($attributes));
    }

    private function hasNestedValue(array $path, mixed $data): bool
    {
        foreach ($path as $element) {
            if (!\is_array($data) || !\array_key_exists($element, $data)) {
                return false;
            }
            $data = $data[$element];
        }

        return true;
    }

    private function removeNestedValue(array $path, array $data): array
    {
        $element = array_shift($path);
        if (!$path || !\is_array($data[$element]) || !$data[$element] = $this->removeNestedValue($path, $data[$element])) {
            unset($data[$element]);
        }

        return $data;
    }

    /**
     * Method copy-pasted from symfony/serializer.
     * Remove it after symfony/serializer version update @see https://github.com/symfony/symfony/pull/28263.
     *
     * {@inheritdoc}
     *
     * @internal
     */
    protected function instantiateObject(array &$data, string $class, array &$context, \ReflectionClass $reflectionClass, array|bool $allowedAttributes, ?string $format = null): object
    {
        if (null !== $object = $this->extractObjectToPopulate($class, $context, static::OBJECT_TO_POPULATE)) {
            unset($context[static::OBJECT_TO_POPULATE]);

            return $object;
        }

        $class = $this->getClassDiscriminatorResolvedClass($data, $class, $context + [self::TYPE_PROPERTY_FORMAT => $format]);
        $reflectionClass = new \ReflectionClass($class);

        $constructor = $this->getConstructor($data, $class, $context, $reflectionClass, $allowedAttributes);
        if ($constructor) {
            $constructorParameters = $constructor->getParameters();

            $params = [];
            $missingConstructorArguments = [];
            foreach ($constructorParameters as $constructorParameter) {
                $paramName = $constructorParameter->name;
                $key = $this->nameConverter ? $this->nameConverter->normalize($paramName, $class, $format, $context) : $paramName;
                $attributeContext = $this->getAttributeDenormalizationContext($class, $paramName, $context);
                $attributeContext['deserialization_path'] = $attributeContext['deserialization_path'] ?? $key;

                $allowed = false === $allowedAttributes || (\is_array($allowedAttributes) && \in_array($paramName, $allowedAttributes, true));
                $ignored = !$this->isAllowedAttribute($class, $paramName, $format, $context);
                if ($constructorParameter->isVariadic()) {
                    if ($allowed && !$ignored && (isset($data[$key]) || \array_key_exists($key, $data))) {
                        if (!\is_array($data[$key])) {
                            throw new RuntimeException(\sprintf('Cannot create an instance of %s from serialized data because the variadic parameter %s can only accept an array.', $class, $constructorParameter->name));
                        }

                        $params = array_merge(array_values($params), $data[$key]);

                        unset($data[$key]);
                    }
                } elseif ($allowed && !$ignored && (isset($data[$key]) || \array_key_exists($key, $data))) {
                    try {
                        $params[] = $this->createConstructorArgument($data[$key], $key, $constructorParameter, $attributeContext, $format);
                    } catch (NotNormalizableValueException $exception) {
                        if (!isset($context['not_normalizable_value_exceptions'])) {
                            throw $exception;
                        }
                        $context['not_normalizable_value_exceptions'][] = $exception;
                    }

                    // Don't run set for a parameter passed to the constructor
                    unset($data[$key]);
                } elseif (isset($context[static::DEFAULT_CONSTRUCTOR_ARGUMENTS][$class][$key])) {
                    $params[] = $context[static::DEFAULT_CONSTRUCTOR_ARGUMENTS][$class][$key];
                } elseif ($constructorParameter->isDefaultValueAvailable()) {
                    $params[] = $constructorParameter->getDefaultValue();
                } elseif (!($context[self::REQUIRE_ALL_PROPERTIES] ?? $this->defaultContext[self::REQUIRE_ALL_PROPERTIES] ?? false) && $constructorParameter->hasType() && $constructorParameter->getType()->allowsNull()) {
                    $params[] = null;
                } else {
                    if (!isset($context['not_normalizable_value_exceptions'])) {
                        $missingConstructorArguments[] = $constructorParameter->name;
                        continue;
                    }

                    $constructorParameterType = 'unknown';
                    $reflectionType = $constructorParameter->getType();
                    if ($reflectionType instanceof \ReflectionNamedType) {
                        $constructorParameterType = $reflectionType->getName();
                    }

                    $exception = NotNormalizableValueException::createForUnexpectedDataType(
                        \sprintf('Failed to create object because the class misses the "%s" property.', $constructorParameter->name),
                        null,
                        [$constructorParameterType],
                        $attributeContext['deserialization_path'],
                        true
                    );
                    $context['not_normalizable_value_exceptions'][] = $exception;
                }
            }

            if ($missingConstructorArguments) {
                throw new MissingConstructorArgumentsException(\sprintf('Cannot create an instance of "%s" from serialized data because its constructor requires the following parameters to be present : "$%s".', $class, implode('", "$', $missingConstructorArguments)), 0, null, $missingConstructorArguments, $class);
            }

            if (\count($context['not_normalizable_value_exceptions'] ?? []) > 0) {
                return $reflectionClass->newInstanceWithoutConstructor();
            }

            if ($constructor->isConstructor()) {
                return $reflectionClass->newInstanceArgs($params);
            }

            return $constructor->invokeArgs(null, $params);
        }

        return new $class();
    }

    protected function getClassDiscriminatorResolvedClass(array $data, string $class, array $context = []): string
    {
        if (null === $this->classDiscriminatorResolver || (null === $mapping = $this->classDiscriminatorResolver->getMappingForClass($class))) {
            return $class;
        }

        // @phpstan-ignore-next-line function.alreadyNarrowedType
        $defaultType = method_exists($mapping, 'getDefaultType') ? $mapping->getDefaultType() : null;
        $typeKey = $this->getTypePropertyKey($mapping->getTypeProperty(), $class, $context[self::TYPE_PROPERTY_FORMAT] ?? null, $context);
        if (!isset($data[$typeKey]) && null === $defaultType) {
            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('Type property "%s" not found for the abstract object "%s".', $mapping->getTypeProperty(), $class), null, ['string'], isset($context['deserialization_path']) ? $context['deserialization_path'].'.'.$mapping->getTypeProperty() : $mapping->getTypeProperty());
        }

        $type = $data[$typeKey] ?? $defaultType;
        if (!\is_string($type)) {
            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type property "%s" for the abstract object "%s" must be a string.', $mapping->getTypeProperty(), $class), $type, ['string'], isset($context['deserialization_path']) ? $context['deserialization_path'].'.'.$mapping->getTypeProperty() : $mapping->getTypeProperty());
        }

        if (null === ($mappedClass = $mapping->getClassForType($type))) {
            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type "%s" is not a valid value.', $type), $type, ['string'], isset($context['deserialization_path']) ? $context['deserialization_path'].'.'.$mapping->getTypeProperty() : $mapping->getTypeProperty(), true);
        }

        return $mappedClass;
    }

    private function getTypePropertyKey(string $typeProperty, string $class, ?string $format, array $context): string
    {
        return $this->nameConverter?->normalize($typeProperty, $class, $format, $context) ?? $typeProperty;
    }

    /**
     * @return array{class: class-string, mappings: list<ClassDiscriminatorMapping>, typeMappings: array<string, ClassDiscriminatorMapping>, typeProperties: list<string>}|null
     */
    private function getDiscriminatorMapping(string $resourceClass, string $class): ?array
    {
        if (null === $this->subtypeResolver) {
            return null;
        }

        $cacheKey = $resourceClass.'|'.$class;
        if (!\array_key_exists($cacheKey, $this->discriminatorMappingCache)) {
            $this->discriminatorMappingCache[$cacheKey] = $this->resolveDiscriminatorMapping($this->subtypeResolver, $resourceClass, $class);
        }

        return $this->discriminatorMappingCache[$cacheKey];
    }

    /**
     * Walks the maps of the resource down to the most specific mapped class: an unmapped subclass resolves to its closest mapped parent.
     *
     * @return array{class: class-string, mappings: list<ClassDiscriminatorMapping>, typeMappings: array<string, ClassDiscriminatorMapping>, typeProperties: list<string>}|null
     */
    private function resolveDiscriminatorMapping(SubtypeResolverInterface $subtypeResolver, string $resourceClass, string $class): ?array
    {
        if (!is_a($class, $resourceClass, true)) {
            return null;
        }

        $mappedClass = $resourceClass;
        $mappings = [];
        $typeMappings = [];
        $typeProperties = [];
        while (null !== $mapping = $subtypeResolver->getMapping($mappedClass)) {
            $candidate = null;
            foreach ($subtypeResolver->getDirectSubtypes($mappedClass) as $subtype) {
                if (is_a($class, $subtype, true) && (null === $candidate || is_a($subtype, $candidate, true))) {
                    $candidate = $subtype;
                }
            }

            if (null === $candidate && !\in_array($mappedClass, $mapping->getTypesMapping(), true)) {
                break;
            }

            $mappings[] = $mapping;
            if (!isset($typeMappings[$mapping->getTypeProperty()])) {
                $typeMappings[$mapping->getTypeProperty()] = $mapping;
                $typeProperties[] = $mapping->getTypeProperty();
            }
            if (null === $candidate) {
                break;
            }

            $mappedClass = $candidate;
        }

        return $mappings ? ['class' => $mappedClass, 'mappings' => $mappings, 'typeMappings' => $typeMappings, 'typeProperties' => $typeProperties] : null;
    }

    /**
     * @internal
     */
    protected function getDiscriminatedClass(object $object, string $resourceClass): ?string
    {
        $class = $this->getDiscriminatorMapping($resourceClass, $this->getObjectClass($object))['class'] ?? null;

        return $class !== $resourceClass ? $class : null;
    }

    /**
     * @param array{class: class-string, mappings: list<ClassDiscriminatorMapping>, typeMappings: array<string, ClassDiscriminatorMapping>, typeProperties: list<string>} $discriminatorMapping
     */
    private function prepareDiscriminatedData(array $data, array $discriminatorMapping, ?string $populatedClass, ?string $replacedClass, string $type, string $resourceClass, array $context, ?string $format): array
    {
        $existingClass = $populatedClass ?? $replacedClass;
        // A class declaring its own map is resolved again by the Symfony serializer, which reads the type property of that map
        $resolvedTypeProperty = null === $populatedClass ? $this->subtypeResolver?->getMapping($type)?->getTypeProperty() : null;
        foreach ($discriminatorMapping['mappings'] as $mapping) {
            $typeProperty = $mapping->getTypeProperty();
            $typeKey = $this->getTypePropertyKey($typeProperty, $type, $format, $context);
            if (!\array_key_exists($typeKey, $data)) {
                continue;
            }

            if (null !== $existingClass && (!\is_string($data[$typeKey]) || $mapping->getClassForType($data[$typeKey]) !== $this->getMostSpecificMappedClass($mapping, $existingClass))) {
                throw $this->createTypeChangeException($data[$typeKey], $typeKey, $context);
            }

            if ($typeProperty !== $resolvedTypeProperty && !property_exists($discriminatorMapping['class'], $typeProperty)) {
                unset($data[$typeKey]);
            }
        }

        if (null !== $replacedClass && null !== ($replacedMapping = $this->getDiscriminatorMapping($resourceClass, $replacedClass)) && $replacedMapping['class'] !== $discriminatorMapping['class']) {
            $typeKey = $this->getTypePropertyKey(end($replacedMapping['mappings'])->getTypeProperty(), $type, $format, $context);

            throw $this->createTypeChangeException($data[$typeKey] ?? null, $typeKey, $context);
        }

        return $data;
    }

    private function validateTypeAgainstParentMappings(array $data, string $existingClass, array $context, ?string $format): void
    {
        if (null === $this->subtypeResolver) {
            return;
        }

        for ($class = $existingClass; false !== $class; $class = get_parent_class($class)) {
            if (null === ($mapping = $this->subtypeResolver->getMapping($class)) || !\array_key_exists($typeKey = $this->getTypePropertyKey($mapping->getTypeProperty(), $class, $format, $context), $data)) {
                continue;
            }

            if (!\is_string($data[$typeKey]) || $mapping->getClassForType($data[$typeKey]) !== $this->getMostSpecificMappedClass($mapping, $existingClass)) {
                throw $this->createTypeChangeException($data[$typeKey], $typeKey, $context);
            }
        }
    }

    private function createTypeChangeException(mixed $value, string $typeProperty, array $context): UnprocessableValueException
    {
        return new UnprocessableValueException(\sprintf('The type "%s" does not match the type of the resource being updated.', \is_scalar($value) ? $value : get_debug_type($value)), $value, isset($context['deserialization_path']) ? $context['deserialization_path'].'.'.$typeProperty : $typeProperty, UnprocessableValueException::TYPE_MISMATCH_ERROR);
    }

    /**
     * A map can list a class along with its own subclasses: the object is only of the most specific one.
     */
    private function getMostSpecificMappedClass(ClassDiscriminatorMapping $mapping, string $objectClass): ?string
    {
        $mostSpecificClass = null;
        foreach ($mapping->getTypesMapping() as $class) {
            if (is_a($objectClass, $class, true) && (null === $mostSpecificClass || is_a($class, $mostSpecificClass, true))) {
                $mostSpecificClass = $class;
            }
        }

        return $mostSpecificClass;
    }

    private function getDiscriminatorTypeValue(object $object, string $attribute, string $contextClass): ?string
    {
        if (null === $this->subtypeResolver || !$this->resourceClassResolver->isResourceClass($contextClass)) {
            return null;
        }

        $mapping = $this->getDiscriminatorMapping($this->resourceClassResolver->getResourceClass(null, $contextClass), $this->getObjectClass($object))['typeMappings'][$attribute] ?? null;

        return $mapping?->getMappedObjectType($object);
    }

    protected function createConstructorArgument(mixed $parameterData, string $key, \ReflectionParameter $constructorParameter, array $context, ?string $format = null): mixed
    {
        return $this->createAndValidateAttributeValue($constructorParameter->name, $parameterData, $format, $context);
    }

    /**
     * {@inheritdoc}
     *
     * Unused in this context.
     *
     * @return string[]
     */
    protected function extractAttributes(object $object, ?string $format = null, array $context = []): array
    {
        return [];
    }

    /**
     * {@inheritdoc}
     */
    protected function getAllowedAttributes(string|object $classOrObject, array $context, bool $attributesAsString = false): array|bool
    {
        if (!$this->resourceClassResolver->isResourceClass($context['resource_class']) || (isset($context['api_denormalize']) && $this->isCollected($context['resource_class']))) {
            return parent::getAllowedAttributes($classOrObject, $context, $attributesAsString);
        }

        $resourceClass = $this->resourceClassResolver->getResourceClass(null, $context['resource_class']); // fix for abstract classes and interfaces
        // Only the subtypes declared in a discriminator map of the resource are exposed
        $discriminatorMapping = $this->getDiscriminatorMapping($resourceClass, \is_object($classOrObject) ? $this->getObjectClass($classOrObject) : $context['resource_class']);
        if (null !== $discriminatorMapping) {
            $resourceClass = $discriminatorMapping['class'];
        }

        $options = $this->getFactoryOptions($context);
        $propertyNames = $this->propertyNameCollectionFactory->create($resourceClass, $options);

        $allowedAttributes = [];
        foreach ($propertyNames as $propertyName) {
            $propertyMetadata = $this->propertyMetadataFactory->create($resourceClass, $propertyName, $options);

            if (
                $this->isAllowedAttribute($classOrObject, $propertyName, null, $context)
                && (isset($context['api_normalize']) && $propertyMetadata->isReadable()
                    || isset($context['api_denormalize']) && ($propertyMetadata->isWritable() || !\is_object($classOrObject) && $propertyMetadata->isInitializable())
                )
            ) {
                $allowedAttributes[] = $propertyName;
            }
        }

        if (null !== $discriminatorMapping && isset($context['api_normalize'])) {
            $allowed = array_flip($allowedAttributes);
            $prefix = [];
            foreach ($discriminatorMapping['typeProperties'] as $typeProperty) {
                if (!isset($allowed[$typeProperty]) && $this->isAllowedAttribute($classOrObject, $typeProperty, null, $context)) {
                    $prefix[] = $typeProperty;
                }
            }

            $allowedAttributes = [...$prefix, ...$allowedAttributes];
        }

        // The serializer reads the type property of the map declared by the class being created to resolve it
        if (isset($context['api_denormalize']) && \is_string($classOrObject) && null !== ($typeProperty = $this->subtypeResolver?->getMapping($classOrObject)?->getTypeProperty()) && !\in_array($typeProperty, $allowedAttributes, true)) {
            $allowedAttributes[] = $typeProperty;
        }

        return $allowedAttributes;
    }

    /**
     * {@inheritdoc}
     */
    protected function isAllowedAttribute(object|string $classOrObject, string $attribute, ?string $format = null, array $context = []): bool
    {
        if (!parent::isAllowedAttribute($classOrObject, $attribute, $format, $context)) {
            return false;
        }

        if (!($context['_read_attributes'] ?? true) && (str_contains($attribute, '.') || str_contains($attribute, '['))) {
            $class = \is_object($classOrObject) ? $classOrObject::class : $classOrObject;

            if (null === $this->classMetadataFactory || !isset($this->classMetadataFactory->getMetadataFor($class)->getAttributesMetadata()[$attribute])) {
                return false;
            }
        }

        return $this->canAccessAttribute(\is_object($classOrObject) ? $classOrObject : null, $attribute, $context);
    }

    /**
     * Check if access to the attribute is granted.
     */
    protected function canAccessAttribute(?object $object, string $attribute, array $context = []): bool
    {
        $options = $this->getFactoryOptions($context);

        try {
            $propertyMetadata = $this->propertyMetadataFactory->create($context['resource_class'], $attribute, $options);
        } catch (PropertyNotFoundException) {
            return true;
        }
        $security = $propertyMetadata->getSecurity() ?? $propertyMetadata->getPolicy();
        if (null !== $this->resourceAccessChecker && $security) {
            return $this->resourceAccessChecker->isGranted($context['resource_class'], $security, [
                'object' => $object,
                'property' => $attribute,
            ]);
        }

        return true;
    }

    public function reset(): void
    {
        $this->attributesCache = [];
        $this->localCache = [];
        $this->localFactoryOptionsCache = [];
        $this->safeCacheKeysCache = [];
    }

    protected function getAttributes(object $object, ?string $format, array $context): array
    {
        $class = $this->getObjectClass($object);
        $cacheKey = $context['cache_key'] ?? false;
        $key = $class.'-'.$cacheKey;

        if (isset($this->attributesCache[$key])) {
            return $this->attributesCache[$key];
        }

        $attributes = parent::getAttributes($object, $format, ['cache_key' => false] + $context);

        if ($cacheKey && \stdClass::class !== $class) {
            $this->attributesCache[$key] = $attributes;
        }

        return $attributes;
    }

    /**
     * Check if any property contains a security grant, which makes the cache key not safe,
     * as allowed_properties can differ for two instances of the same object.
     */
    protected function isCacheKeySafe(array $context): bool
    {
        if (!isset($context['resource_class']) || !$this->resourceClassResolver->isResourceClass($context['resource_class'])) {
            return false;
        }

        $resourceClass = $this->resourceClassResolver->getResourceClass(null, $context['resource_class']);
        $options = $this->getFactoryOptions($context);
        $cacheKey = $resourceClass.'|'.hash('xxh128', serialize($options));
        if (isset($this->safeCacheKeysCache[$cacheKey])) {
            return $this->safeCacheKeysCache[$cacheKey];
        }

        $this->safeCacheKeysCache[$cacheKey] = true;
        foreach ([$resourceClass, ...($this->subtypeResolver?->getSubtypes($resourceClass) ?? [])] as $class) {
            foreach ($this->propertyNameCollectionFactory->create($class, $options) as $propertyName) {
                $propertyMetadata = $this->propertyMetadataFactory->create($class, $propertyName, $options);
                if (null !== ($propertyMetadata->getSecurity() ?? $propertyMetadata->getPolicy())) {
                    return $this->safeCacheKeysCache[$cacheKey] = false;
                }
            }
        }

        return $this->safeCacheKeysCache[$cacheKey];
    }

    /**
     * Check if access to the attribute is granted.
     */
    protected function canAccessAttributePostDenormalize(?object $object, ?object $previousObject, string $attribute, array $context = []): bool
    {
        $options = $this->getFactoryOptions($context);
        $propertyMetadata = $this->propertyMetadataFactory->create($context['resource_class'], $attribute, $options);
        $security = $propertyMetadata->getSecurityPostDenormalize();
        if ($this->resourceAccessChecker && $security) {
            return $this->resourceAccessChecker->isGranted($context['resource_class'], $security, [
                'object' => $object,
                'previous_object' => $previousObject,
                'property' => $attribute,
            ]);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    protected function setAttributeValue(object $object, string $attribute, mixed $value, ?string $format = null, array $context = []): void
    {
        // The type property is computed from the discriminator map, it is not a writable property of the object
        if (null !== $this->subtypeResolver && $attribute === ($this->discriminatorTypePropertyCache[$this->getObjectClass($object)] ??= $this->classDiscriminatorResolver?->getMappingForMappedObject($object)?->getTypeProperty() ?? false) && !property_exists($object, $attribute)) {
            return;
        }

        $mergePatchMaps = $context[self::MERGE_PATCH_MAPS] ?? $this->defaultContext[self::MERGE_PATCH_MAPS] ?? null;

        if (\is_array($value)
            && false !== $mergePatchMaps
            && ($context['api_allow_update'] ?? false)
            && ($context[static::DEEP_OBJECT_TO_POPULATE] ?? $this->defaultContext[static::DEEP_OBJECT_TO_POPULATE] ?? false)
            && null !== $mapType = $this->getStringKeyedMapType($this->propertyMetadataFactory->create($context['resource_class'], $attribute, $this->getFactoryOptions($context))->getNativeType())
        ) {
            try {
                $currentValue = $this->propertyAccessor->getValue($object, $attribute);
            } catch (NoSuchPropertyException|UninitializedPropertyException) {
                $currentValue = null;
            }

            if (\is_array($currentValue)) {
                $mergedValue = $this->mergePatchMap($currentValue, $value, $mapType->getCollectionValueType());

                if ($mergePatchMaps) {
                    $value = $mergedValue;
                } elseif ($mergedValue != $value) {
                    trigger_deprecation('api-platform/core', '5.1', 'Not setting the "%s" denormalization context option is deprecated when a merge-patch request updates the string-keyed map "%s::$%s". Set it to "true" to merge the map, it will be the default in 6.0, or to "false" to keep replacing it, in the operation\'s denormalizationContext or the serializer default context.', self::MERGE_PATCH_MAPS, $object::class, $attribute);
                }
            }
        }

        // symfony/serializer only reads the current value of typed attributes (https://github.com/symfony/symfony/pull/67883), and it can't type them here
        if (!isset($context[static::OBJECT_TO_POPULATE])
            && ($context[static::DEEP_OBJECT_TO_POPULATE] ?? $this->defaultContext[static::DEEP_OBJECT_TO_POPULATE] ?? false)
            && null !== $this->propertyMetadataFactory->create($context['resource_class'], $attribute, $this->getFactoryOptions($context))->getNativeType()
        ) {
            try {
                $context[static::OBJECT_TO_POPULATE] = $this->propertyAccessor->getValue($object, $attribute);
            } catch (NoSuchPropertyException|UninitializedPropertyException) {
            }
        }

        try {
            $this->setValue($object, $attribute, $this->createAttributeValue($attribute, $value, $format, $context));
        } catch (NotNormalizableValueException $exception) {
            // Only throw if collecting denormalization errors is disabled.
            if (!isset($context['not_normalizable_value_exceptions'])) {
                throw $exception;
            }
        } catch (PropertyAccessInvalidArgumentException $exception) {
            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('Failed to denormalize attribute "%s" value for class "%s": %s', $attribute, $object::class, $exception->getMessage()), $value, $exception instanceof InvalidTypeException ? [$exception->expectedType] : ['unknown'], $context['deserialization_path'] ?? null, false, $exception->getCode(), $exception);
        }
    }

    private function getStringKeyedMapType(?Type $type): ?CollectionType
    {
        if ($type instanceof NullableType) {
            $type = $type->getWrappedType();
        }

        if (!$type instanceof CollectionType || $type->isList()) {
            return null;
        }

        $keyType = $type->getCollectionKeyType();

        return $keyType instanceof BuiltinType && TypeIdentifier::STRING === $keyType->getTypeIdentifier() ? $type : null;
    }

    private function mergePatchMap(array $target, array $patch, Type $valueType): array
    {
        $nestedMapType = $this->getStringKeyedMapType($valueType);
        $isUntypedValue = $valueType instanceof BuiltinType && TypeIdentifier::MIXED === $valueType->getTypeIdentifier();

        foreach ($patch as $key => $patchValue) {
            if (null === $patchValue) {
                unset($target[$key]);
                continue;
            }

            if (\is_array($patchValue) && $nestedMapType) {
                $target[$key] = $this->mergePatchMap(\is_array($target[$key] ?? null) ? $target[$key] : [], $patchValue, $nestedMapType->getCollectionValueType());
                continue;
            }

            if (\is_array($patchValue) && $isUntypedValue && !array_is_list($patchValue)) {
                $currentValue = $target[$key] ?? null;
                $target[$key] = $this->mergePatchMap(\is_array($currentValue) && !array_is_list($currentValue) ? $currentValue : [], $patchValue, $valueType);
                continue;
            }

            $target[$key] = $patchValue;
        }

        return $target;
    }

    /**
     * Validates the type of the value. Allows using integers as floats for JSON formats.
     *
     * @throws NotNormalizableValueException
     */
    protected function validateAttributeType(string $attribute, Type $type, mixed $value, ?string $format = null, array $context = []): void
    {
        if ($type->isIdentifiedBy(TypeIdentifier::FLOAT) && null !== $format && str_contains($format, 'json')) {
            $isValid = \is_float($value) || \is_int($value);
        } else {
            $isValid = $type->accepts($value);
        }

        if (!$isValid) {
            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type of the "%s" attribute must be "%s", "%s" given.', $attribute, $type, \gettype($value)), $value, [(string) $type], $context['deserialization_path'] ?? null);
        }
    }

    /**
     * Denormalizes a collection of objects.
     *
     * @throws NotNormalizableValueException
     */
    protected function denormalizeObjectCollection(string $attribute, ApiProperty $propertyMetadata, Type $type, string $className, mixed $value, ?string $format, array $context): array
    {
        if (!\is_array($value)) {
            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type of the "%s" attribute must be "array", "%s" given.', $attribute, \gettype($value)), $value, ['array'], $context['deserialization_path'] ?? null);
        }

        $values = [];
        $childContext = $this->createChildContext($this->createOperationContext($context, $className), $attribute, $format);

        foreach ($value as $index => $obj) {
            $currentChildContext = $childContext;
            if (isset($childContext['deserialization_path'])) {
                $currentChildContext['deserialization_path'] = "{$childContext['deserialization_path']}[{$index}]";
            }

            if ($type instanceof CollectionType) {
                $collectionKeyType = $type->getCollectionKeyType();

                while ($collectionKeyType instanceof WrappingTypeInterface) {
                    $collectionKeyType = $collectionKeyType->getWrappedType();
                }

                if (!$collectionKeyType->accepts($index)) {
                    throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type of the key "%s" must be "%s", "%s" given.', $index, $type->getCollectionKeyType(), \gettype($index)), $index, [(string) $collectionKeyType], ($context['deserialization_path'] ?? false) ? \sprintf('key(%s)', $context['deserialization_path']) : null, true);
                }
            }

            $values[$index] = $this->denormalizeRelation($attribute, $propertyMetadata, $className, $obj, $format, $currentChildContext);
        }

        return $values;
    }

    private function getNamedResource(string $type, array $context): ?string
    {
        if (!is_a($type, ResourceAwareInterface::class, true)) {
            return null;
        }

        $resource = $context['resource_class'] ?? null;
        if (!\is_string($resource) || class_exists($resource) || interface_exists($resource) || !$this->resourceClassResolver->isResourceClass($resource)) {
            return null;
        }

        return $resource;
    }

    /**
     * Denormalizes a relation.
     *
     * @throws LogicException
     * @throws UnexpectedValueException
     * @throws NotNormalizableValueException
     */
    protected function denormalizeRelation(string $attributeName, ApiProperty $propertyMetadata, string $className, mixed $value, ?string $format, array $context): ?object
    {
        if (\is_string($value) || $propertyMetadata->isWritableLink()) {
            if (!$this->serializer instanceof DenormalizerInterface) {
                if (\is_string($value)) {
                    return $this->getResourceFromIri($value, $context, $className);
                }

                throw new LogicException(\sprintf('The injected serializer must be an instance of "%s".', DenormalizerInterface::class));
            }

            if ($propertyMetadata->isWritableLink()) {
                $context['api_allow_update'] = true;
            }

            $item = $this->serializer->denormalize($value, $className, $format, $context);
            if (!\is_object($item) && null !== $item) {
                throw new \UnexpectedValueException('Expected item to be an object or null.');
            }

            return $item;
        }

        if (!\is_array($value)) {
            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type of the "%s" attribute must be "array" (nested document) or "string" (IRI), "%s" given.', $attributeName, \gettype($value)), $value, ['array', 'string'], $context['deserialization_path'] ?? null, true);
        }

        throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('Nested documents for attribute "%s" are not allowed. Use IRIs instead.', $attributeName), $value, ['array', 'string'], $context['deserialization_path'] ?? null, true);
    }

    protected function getResourceFromIri(string $data, array $context, string $resourceClass): ?object
    {
        try {
            $item = $this->iriConverter->getResourceFromIri($data, $context + ['fetch_data' => true]);

            // Type-confusion guard: the IRI's resource must satisfy the declared relation type.
            // When a union/intersection type is known, validate against it so any member is accepted;
            // otherwise fall back to the single declared class.
            $relationType = $context['relation_native_type'] ?? null;
            $matchesType = $relationType instanceof Type
                ? $relationType->isSatisfiedBy(static fn (Type $t): bool => $t instanceof ObjectType && is_a($item, $t->getClassName()))
                : is_a($item, $resourceClass);

            if (!$matchesType) {
                // Keep this a NotNormalizableValueException so union/intersection denormalization can fall
                // through to the next member (see testUnionType*), but build it through the factory so the
                // deserialization path and expected type are preserved on the resulting violation. For a
                // union/intersection relation, report every accepted class rather than only the one currently
                // being attempted.
                $expectedTypes = [$resourceClass];
                if ($relationType instanceof Type) {
                    $classNames = [];
                    foreach ($relationType instanceof CompositeTypeInterface ? $relationType->getTypes() : [$relationType] as $relationMember) {
                        if ($relationMember instanceof ObjectType) {
                            $classNames[] = $relationMember->getClassName();
                        }
                    }

                    if ($classNames) {
                        $expectedTypes = $classNames;
                    }
                }

                throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('Invalid IRI "%s".', $data), $data, $expectedTypes, $context['deserialization_path'] ?? null, true);
            }

            return $item;
        } catch (ItemNotFoundException $e) {
            if (false === ($context['denormalize_throw_on_relation_not_found'] ?? true)) {
                return null;
            }

            if (!isset($context['not_normalizable_value_exceptions'])) {
                throw new UnexpectedValueException($e->getMessage(), $e->getCode(), $e);
            }

            throw NotNormalizableValueException::createForUnexpectedDataType($e->getMessage(), $data, [$resourceClass], $context['deserialization_path'] ?? null, true, $e->getCode(), $e);
        } catch (InvalidArgumentException $e) {
            if (!isset($context['not_normalizable_value_exceptions'])) {
                throw new UnexpectedValueException(\sprintf('Invalid IRI "%s".', $data), $e->getCode(), $e);
            }

            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('Invalid IRI "%s".', $data), $data, [$resourceClass], $context['deserialization_path'] ?? null, true, $e->getCode(), $e);
        }
    }

    /**
     * Gets the options for the property name collection / property metadata factories.
     */
    protected function getFactoryOptions(array $context): array
    {
        $options = ['api_allow_update' => $context['api_allow_update'] ?? false];
        if (isset($context[self::GROUPS])) {
            /* @see https://github.com/symfony/symfony/blob/v4.2.6/src/Symfony/Component/PropertyInfo/Extractor/SerializerExtractor.php */
            $options['serializer_groups'] = (array) $context[self::GROUPS];
        }

        $operationCacheKey = ($context['resource_class'] ?? '').($context['operation_name'] ?? '').($context['root_operation_name'] ?? '');
        $suffix = ($context['api_normalize'] ?? '') ? 'n' : '';
        if ($operationCacheKey && isset($this->localFactoryOptionsCache[$operationCacheKey.$suffix])) {
            return $options + $this->localFactoryOptionsCache[$operationCacheKey.$suffix];
        }

        // This is a hot spot
        if (isset($context['resource_class'])) {
            // Note that the groups need to be read on the root operation
            if ($operation = ($context['root_operation'] ?? null)) {
                $options['normalization_groups'] = $operation->getNormalizationContext()['groups'] ?? null;
                $options['denormalization_groups'] = $operation->getDenormalizationContext()['groups'] ?? null;
                $options['operation_name'] = $operation->getName();
            }
        }

        return $options + $this->localFactoryOptionsCache[$operationCacheKey.$suffix] = $options;
    }

    /**
     * {@inheritdoc}
     *
     * @throws UnexpectedValueException
     */
    protected function getAttributeValue(object $object, string $attribute, ?string $format = null, array $context = []): mixed
    {
        // Symfony only computes the type property of the innermost discriminator map, compute those of the outer ones
        if (!($context['api_denormalize'] ?? false) && isset($context['resource_class']) && null !== $typeValue = $this->getDiscriminatorTypeValue($object, $attribute, $context['resource_class'])) {
            return $typeValue;
        }

        $context['api_attribute'] = $attribute;
        $context['property_metadata'] = $propertyMetadata = $this->propertyMetadataFactory->create($context['resource_class'], $attribute, $this->getFactoryOptions($context));

        if ($context['api_denormalize'] ?? false) {
            return $this->propertyAccessor->getValue($object, $attribute);
        }

        $type = $propertyMetadata->getNativeType();

        $nullable = false;
        if ($type instanceof NullableType) {
            $type = $type->getWrappedType();
            $nullable = true;
        }

        // TODO check every foreach composite to see if null is an issue
        $types = $type instanceof CompositeTypeInterface ? $type->getTypes() : (null === $type ? [] : [$type]);
        $className = null;
        $typeIsResourceClass = function (Type $type) use (&$className): bool {
            return $type instanceof ObjectType && $this->resourceClassResolver->isResourceClass($className = $type->getClassName());
        };

        foreach ($types as $type) {
            if ($type instanceof CollectionType && $type->getCollectionValueType()->isSatisfiedBy($typeIsResourceClass)) {
                $childContext = $this->createChildContext($this->createOperationContext($context, $className, $propertyMetadata), $attribute, $format);
                unset($childContext['item_uri_template']);

                // @see ApiPlatform\Hal\Serializer\ItemNormalizer:getComponents logic for intentional duplicate content
                // @see ApiPlatform\JsonApi\Serializer\ItemNormalizer:getComponents logic for intentional duplicate content
                if ('jsonld' === $format && $itemUriTemplate = $propertyMetadata->getUriTemplate()) {
                    $operation = $this->resourceMetadataCollectionFactory->create($className)->getOperation(
                        operationName: $itemUriTemplate,
                        forceCollection: true,
                        httpOperation: true
                    );

                    return $this->getUriTemplateIri($object, $operation, $propertyMetadata->getQueryParameters(), $childContext);
                }

                $attributeValue = $this->propertyAccessor->getValue($object, $attribute);

                if ($nullable && null === $attributeValue) {
                    return null;
                }

                if (!is_iterable($attributeValue)) {
                    throw new UnexpectedValueException('Unexpected non-iterable value for to-many relation.');
                }

                $resourceClass = $this->resourceClassResolver->getResourceClass($attributeValue, $className);

                $data = $this->normalizeCollectionOfRelations($propertyMetadata, $attributeValue, $resourceClass, $format, $childContext);
                $context['data'] = $data;
                $context['type'] = $nullable ? Type::nullable($type) : $type;

                if ($this->tagCollector) {
                    $this->tagCollector->collect($context);
                }

                return $data;
            }

            if ($type->isSatisfiedBy($typeIsResourceClass)) {
                $childContext = $this->createChildContext($this->createOperationContext($context, $className, $propertyMetadata), $attribute, $format);
                unset($childContext['iri'], $childContext['uri_variables'], $childContext['item_uri_template']);
                if ('jsonld' === $format && $uriTemplate = $propertyMetadata->getUriTemplate()) {
                    $operation = $this->resourceMetadataCollectionFactory->create($className)->getOperation(
                        operationName: $uriTemplate,
                        httpOperation: true
                    );

                    return $this->getUriTemplateIri($object, $operation, $propertyMetadata->getQueryParameters(), $childContext);
                }

                $attributeValue = $this->propertyAccessor->getValue($object, $attribute);

                if (!\is_object($attributeValue) && null !== $attributeValue) {
                    throw new UnexpectedValueException('Unexpected non-object value for to-one relation on class `'.$object::class.'` for attribute `'.$attribute.'`.');
                }

                $resourceClass = $this->resourceClassResolver->getResourceClass($attributeValue, $className);

                $data = $this->normalizeRelation($propertyMetadata, $attributeValue, $resourceClass, $format, $childContext);
                $context['data'] = $data;
                $context['type'] = $nullable ? Type::nullable($type) : $type;

                if ($this->tagCollector) {
                    $this->tagCollector->collect($context);
                }

                return $data;
            }

            if (!$this->serializer instanceof NormalizerInterface) {
                throw new LogicException(\sprintf('The injected serializer must be an instance of "%s".', NormalizerInterface::class));
            }

            $serializer = $this->serializer;

            unset(
                $context['resource_class'],
                $context['force_resource_class'],
                $context['uri_variables'],
            );

            // Anonymous resources
            if ($className) {
                $childContext = $this->createChildContext($this->createOperationContext($context, $className, $propertyMetadata), $attribute, $format);
                $attributeValue = $this->propertyAccessor->getValue($object, $attribute);

                return $serializer->normalize($attributeValue, $format, $childContext);
            }

            if ($type instanceof CollectionType) {
                if (($subType = $type->getCollectionValueType()) instanceof ObjectType) {
                    $context = $this->createOperationContext($context, $subType->getClassName(), $propertyMetadata);
                }

                $childContext = $this->createChildContext($context, $attribute, $format);
                $attributeValue = $this->propertyAccessor->getValue($object, $attribute);

                return $this->serializer->normalize($attributeValue, $format, $childContext);
            }
        }

        if (!$this->serializer instanceof NormalizerInterface) {
            throw new LogicException(\sprintf('The injected serializer must be an instance of "%s".', NormalizerInterface::class));
        }

        unset(
            $context['resource_class'],
            $context['force_resource_class'],
            $context['uri_variables']
        );

        $attributeValue = $this->propertyAccessor->getValue($object, $attribute);

        return $this->serializer->normalize($attributeValue, $format, $context);
    }

    /**
     * Normalizes a collection of relations (to-many).
     *
     * @throws UnexpectedValueException
     */
    protected function normalizeCollectionOfRelations(ApiProperty $propertyMetadata, iterable $attributeValue, string $resourceClass, ?string $format, array $context): array
    {
        $value = [];
        foreach ($attributeValue as $index => $obj) {
            if (!\is_object($obj) && null !== $obj) {
                throw new UnexpectedValueException('Unexpected non-object element in to-many relation.');
            }

            // update context, if concrete object class deviates from general relation class (e.g. in case of polymorphic resources)
            $objResourceClass = $this->resourceClassResolver->getResourceClass($obj, $resourceClass);
            $context['resource_class'] = $objResourceClass;
            if ($this->resourceMetadataCollectionFactory) {
                $context['operation'] = $this->resourceMetadataCollectionFactory->create($objResourceClass)->getOperation();
            }

            $value[$index] = $this->normalizeRelation($propertyMetadata, $obj, $resourceClass, $format, $context);
        }

        return $value;
    }

    protected function isCollected(string $class): bool
    {
        return $this->resourceClassResolver->isResourceClass($class) && ($this->resourceMetadataCollectionFactory?->create($class)->isCollected() ?? false);
    }

    protected function isBlankNode(string $resourceClass): bool
    {
        return null !== $this->resourceMetadataCollectionFactory && $this->resourceClassResolver->isResourceClass($resourceClass) && $this->resourceMetadataCollectionFactory->create($this->resourceClassResolver->getResourceClass(null, $resourceClass))->isBlankNode();
    }

    /**
     * Gets the IRI of a property declaring a uriTemplate, null when a query parameter has no value.
     *
     * @param array<string, mixed>|null $queryParameters
     */
    protected function getUriTemplateIri(object $object, Operation $operation, ?array $queryParameters, array $context): ?string
    {
        if ($queryParameters) {
            $this->queryParametersResolver ??= new QueryParametersResolver($this->iriConverter, $this->resourceClassResolver);

            if (null === $queryParameters = $this->queryParametersResolver->resolve($queryParameters, $object)) {
                return null;
            }
        }

        $iri = $this->iriConverter->getIriFromResource($object, UrlGeneratorInterface::ABS_PATH, $operation, $context);

        return null !== $iri && $queryParameters ? IriHelper::createIri(['path' => $iri], $queryParameters) : $iri;
    }

    /**
     * Normalizes a relation.
     *
     * @throws LogicException
     * @throws UnexpectedValueException
     */
    protected function normalizeRelation(ApiProperty $propertyMetadata, ?object $relatedObject, string $resourceClass, ?string $format, array $context): \ArrayObject|array|string|null
    {
        if (null === $relatedObject || !empty($context['attributes']) || $propertyMetadata->isReadableLink() || false === ($context['output']['gen_id'] ?? true)) {
            if (!$this->serializer instanceof NormalizerInterface) {
                throw new LogicException(\sprintf('The injected serializer must be an instance of "%s".', NormalizerInterface::class));
            }

            $relatedContext = $this->createOperationContext($context, $resourceClass, $propertyMetadata);
            $normalizedRelatedObject = $this->serializer->normalize($relatedObject, $format, $relatedContext);
            if (!\is_string($normalizedRelatedObject) && !\is_array($normalizedRelatedObject) && !$normalizedRelatedObject instanceof \ArrayObject && null !== $normalizedRelatedObject) {
                throw new UnexpectedValueException('Expected normalized relation to be an IRI, array, \ArrayObject or null');
            }

            return $normalizedRelatedObject;
        }

        $context['iri'] = $iri = $this->iriConverter->getIriFromResource(resource: $relatedObject, context: $context);
        $context['data'] = $iri;
        $context['object'] = $relatedObject;
        unset($context['property_metadata'], $context['api_attribute']);

        if ($this->tagCollector) {
            $this->tagCollector->collect($context);
        } elseif (isset($context['resources'])) {
            $context['resources'][$iri] = $iri;
        }

        $push = $propertyMetadata->getPush() ?? false;
        if (isset($context['resources_to_push']) && $push) {
            $context['resources_to_push'][$iri] = $iri;
        }

        return $iri;
    }

    private function createAttributeValue(string $attribute, mixed $value, ?string $format = null, array &$context = []): mixed
    {
        try {
            return $this->createAndValidateAttributeValue($attribute, $value, $format, $context);
        } catch (NotNormalizableValueException $exception) {
            if (!isset($context['not_normalizable_value_exceptions'])) {
                throw $exception;
            }
            $context['not_normalizable_value_exceptions'][] = $exception;
            throw $exception;
        }
    }

    private function createAndValidateAttributeValue(string $attribute, mixed $value, ?string $format = null, array $context = []): mixed
    {
        $propertyMetadata = $this->propertyMetadataFactory->create($context['resource_class'], $attribute, $this->getFactoryOptions($context));

        $type = $propertyMetadata->getNativeType();
        $types = $type instanceof CompositeTypeInterface ? $type->getTypes() : (null === $type ? [] : [$type]);

        $className = null;
        $typeIsResourceClass = function (Type $type) use (&$className): bool {
            return $type instanceof ObjectType ? $this->resourceClassResolver->isResourceClass($className = $type->getClassName()) : false;
        };

        $isMultipleTypes = \count($types) > 1;
        $denormalizationException = null;

        foreach ($types as $t) {
            $isNullable = $type->isNullable();

            if (null === $value && ($isNullable || ($context[static::DISABLE_TYPE_ENFORCEMENT] ?? false))) {
                return $value;
            }

            $collectionValueType = null;

            if ($t instanceof CollectionType) {
                $collectionValueType = $t->getCollectionValueType();
            }

            /* From @see AbstractObjectNormalizer::validateAndDenormalize() */
            // Fix a collection that contains the only one element
            // This is special to xml format only
            if ('xml' === $format && null !== $collectionValueType && (!\is_array($value) || !\is_int(key($value)))) {
                $isMixedType = $collectionValueType->isIdentifiedBy(TypeIdentifier::MIXED);
                if (!$isMixedType) {
                    $value = [$value];
                }
            }

            if ($collectionValueType instanceof Type && $collectionValueType->isSatisfiedBy($typeIsResourceClass)) {
                $resourceClass = $this->resourceClassResolver->getResourceClass(null, $className);
                $context['resource_class'] = $resourceClass;
                unset($context['uri_variables']);

                // Validate the IRI target against the declared collection value type so a union
                // (array<Foo|Bar>) accepts an IRI pointing to any of its members, not just the first.
                $context['relation_native_type'] = $collectionValueType;

                try {
                    return $this->denormalizeObjectCollection($attribute, $propertyMetadata, $t, $resourceClass, $value, $format, $context);
                } catch (NotNormalizableValueException $e) {
                    // union/intersect types: try the next type, if not valid, an exception will be thrown at the end
                    if ($isMultipleTypes) {
                        $denormalizationException ??= $e;

                        continue;
                    }

                    throw $e;
                }
            }

            if ($t instanceof Type && $t->isSatisfiedBy($typeIsResourceClass)) {
                $resourceClass = $this->resourceClassResolver->getResourceClass(null, $className);
                $childContext = $this->createChildContext($this->createOperationContext($context, $resourceClass, $propertyMetadata), $attribute, $format);
                $childContext['relation_native_type'] = $t;

                try {
                    return $this->denormalizeRelation($attribute, $propertyMetadata, $resourceClass, $value, $format, $childContext);
                } catch (NotNormalizableValueException $e) {
                    // union/intersect types: try the next type, if not valid, an exception will be thrown at the end
                    if ($isMultipleTypes) {
                        $denormalizationException ??= $e;

                        continue;
                    }

                    throw $e;
                }
            }

            // A nullable collection value type (e.g. an array of a nullable BackedEnum/object) is represented
            // as a NullableType wrapping the real ObjectType, so it must be unwrapped before the instanceof
            // check below; nested CollectionType wrapping is left untouched to keep union/collection detection intact.
            $unwrappedCollectionValueType = $collectionValueType;
            while ($unwrappedCollectionValueType instanceof WrappingTypeInterface && !$unwrappedCollectionValueType instanceof CollectionType) {
                $unwrappedCollectionValueType = $unwrappedCollectionValueType->getWrappedType();
            }

            if ($t instanceof CollectionType && $unwrappedCollectionValueType instanceof ObjectType) {
                $className = $unwrappedCollectionValueType->getClassName();
                if (!$this->serializer instanceof DenormalizerInterface) {
                    throw new LogicException(\sprintf('The injected serializer must be an instance of "%s".', DenormalizerInterface::class));
                }

                unset($context['resource_class'], $context['uri_variables']);

                try {
                    return $this->serializer->denormalize($value, $className.'[]', $format, $context);
                } catch (NotNormalizableValueException $e) {
                    // union/intersect types: try the next type, if not valid, an exception will be thrown at the end
                    if ($isMultipleTypes) {
                        $denormalizationException ??= $e;

                        continue;
                    }

                    throw $e;
                }
            }

            while ($t instanceof WrappingTypeInterface) {
                $t = $t->getWrappedType();
            }

            if ($t instanceof ObjectType) {
                if (!$this->serializer instanceof DenormalizerInterface) {
                    throw new LogicException(\sprintf('The injected serializer must be an instance of "%s".', DenormalizerInterface::class));
                }

                unset($context['resource_class'], $context['uri_variables']);

                try {
                    return $this->serializer->denormalize($value, $t->getClassName(), $format, $context);
                } catch (NotNormalizableValueException $e) {
                    // union/intersect types: try the next type, if not valid, an exception will be thrown at the end
                    if ($isMultipleTypes) {
                        $denormalizationException ??= $e;

                        continue;
                    }

                    throw $e;
                }
            }

            /* From @see AbstractObjectNormalizer::validateAndDenormalize() */
            // In XML and CSV all basic datatypes are represented as strings, it is e.g. not possible to determine,
            // if a value is meant to be a string, float, int or a boolean value from the serialized representation.
            // That's why we have to transform the values, if one of these non-string basic datatypes is expected.
            if (\is_string($value) && (XmlEncoder::FORMAT === $format || CsvEncoder::FORMAT === $format)) {
                if ('' === $value && $isNullable && $t instanceof Type && $t->isIdentifiedBy(TypeIdentifier::BOOL, TypeIdentifier::INT, TypeIdentifier::FLOAT)) {
                    return null;
                }

                $typeIdentifier = $t instanceof BuiltinType ? $t->getTypeIdentifier() : null;

                switch ($typeIdentifier) {
                    case TypeIdentifier::BOOL:
                        // according to http://www.w3.org/TR/xmlschema-2/#boolean, valid representations are "false", "true", "0" and "1"
                        if ('false' === $value || '0' === $value) {
                            $value = false;
                        } elseif ('true' === $value || '1' === $value) {
                            $value = true;
                        } else {
                            // union/intersect types: try the next type, if not valid, an exception will be thrown at the end
                            if ($isMultipleTypes) {
                                break 2;
                            }
                            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type of the "%s" attribute for class "%s" must be bool ("%s" given).', $attribute, $className, $value), $value, ['bool'], $context['deserialization_path'] ?? null);
                        }
                        break;
                    case TypeIdentifier::INT:
                        if (ctype_digit($value) || ('-' === $value[0] && ctype_digit(substr($value, 1)))) {
                            $value = (int) $value;
                        } else {
                            // union/intersect types: try the next type, if not valid, an exception will be thrown at the end
                            if ($isMultipleTypes) {
                                break 2;
                            }
                            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type of the "%s" attribute for class "%s" must be int ("%s" given).', $attribute, $className, $value), $value, ['int'], $context['deserialization_path'] ?? null);
                        }
                        break;
                    case TypeIdentifier::FLOAT:
                        if (is_numeric($value)) {
                            return (float) $value;
                        }

                        switch ($value) {
                            case 'NaN':
                                return \NAN;
                            case 'INF':
                                return \INF;
                            case '-INF':
                                return -\INF;
                            default:
                                // union/intersect types: try the next type, if not valid, an exception will be thrown at the end
                                if ($isMultipleTypes) {
                                    break 3;
                                }
                                throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('The type of the "%s" attribute for class "%s" must be float ("%s" given).', $attribute, $className, $value), $value, ['float'], $context['deserialization_path'] ?? null);
                        }
                }
            }

            if ($context[static::DISABLE_TYPE_ENFORCEMENT] ?? false) {
                return $value;
            }

            try {
                $this->validateAttributeType($attribute, $t, $value, $format, $context);

                $denormalizationException = null;
                break;
            } catch (NotNormalizableValueException $e) {
                // union/intersect types: try the next type
                if (!$isMultipleTypes) {
                    throw $e;
                }

                $denormalizationException ??= $e;
            }
        }

        if ($denormalizationException) {
            if ($type instanceof Type && $type->isSatisfiedBy(static fn ($type) => $type instanceof BuiltinType) && !$type->isSatisfiedBy($typeIsResourceClass)) {
                // When the union contains an object member that is not a resource class (e.g. a nullable
                // Uuid), the exception stashed while denormalizing it comes from its dedicated normalizer
                // and carries the expected types actually accepted on the wire (e.g. ["string"]) plus a
                // hint that is safe to expose to the user. Rebuilding the error from the PHP type union
                // would report unactionable expected types such as "Uuid|null" instead, so re-throw it,
                // only extending its expected types with "null" when the property also accepts null.
                // Enum members are deliberately not re-thrown here: their violations are rendered from
                // the rebuilt exception below, whose expected types are mapped to the enum backing type
                // downstream (see DeserializeProvider).
                foreach ($types as $memberType) {
                    while ($memberType instanceof WrappingTypeInterface && !$memberType instanceof CollectionType) {
                        $memberType = $memberType->getWrappedType();
                    }

                    if (!$memberType instanceof ObjectType || $memberType instanceof EnumType || $this->resourceClassResolver->isResourceClass($memberType->getClassName())) {
                        continue;
                    }

                    $expectedTypes = $denormalizationException->getExpectedTypes();
                    if ($type->isNullable() && $expectedTypes && !\in_array('null', $expectedTypes, true)) {
                        throw NotNormalizableValueException::createForUnexpectedDataType($denormalizationException->getMessage(), $value, [...$expectedTypes, 'null'], $denormalizationException->getPath() ?? $context['deserialization_path'] ?? null, $denormalizationException->canUseMessageForUser(), $denormalizationException->getCode(), $denormalizationException);
                    }

                    throw $denormalizationException;
                }

                // If the exception came from object denormalization (e.g. BackedEnumNormalizer for a
                // nullable backed enum), preserve its more specific message and its user-facing hint flag;
                // the expected types still carry the object/enum class so the failure stays recognizable
                // downstream (see DeserializeProvider).
                $isObject = $type->isSatisfiedBy(static fn ($type) => $type instanceof ObjectType);
                $message = $isObject
                    ? $denormalizationException->getMessage()
                    : \sprintf('The type of the "%s" attribute must be "%s", "%s" given.', $attribute, $type, \gettype($value));

                throw NotNormalizableValueException::createForUnexpectedDataType($message, $value, array_map(strval(...), $types), $context['deserialization_path'] ?? null, $isObject && $denormalizationException->canUseMessageForUser(), 0, $denormalizationException);
            }

            throw $denormalizationException;
        }

        return $value;
    }

    /**
     * Sets a value of the object using the PropertyAccess component.
     */
    private function setValue(object $object, string $attributeName, mixed $value): void
    {
        try {
            $this->propertyAccessor->setValue($object, $attributeName, $value);
        } catch (NoSuchPropertyException) {
            // Properties not found are ignored
        }
    }
}
