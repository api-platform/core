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

namespace ApiPlatform\JsonSchema;

use ApiPlatform\JsonSchema\Metadata\Property\Factory\SchemaPropertyMetadataFactory;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\Util\BlankNodeHelper;
use ApiPlatform\Metadata\Util\TypeHelper;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorMapping;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorResolverInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\ArrayShapeType;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\CompositeTypeInterface;
use Symfony\Component\TypeInfo\Type\EnumType;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\IntersectionType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\Type\UnionType;
use Symfony\Component\TypeInfo\TypeIdentifier;

/**
 * {@inheritdoc}
 *
 * @author Kévin Dunglas <dunglas@gmail.com>
 */
final class SchemaFactory implements SchemaFactoryInterface, SchemaFactoryAwareInterface
{
    use ResourceMetadataTrait;
    use SchemaUriPrefixTrait;

    private ?SchemaFactoryInterface $schemaFactory = null;
    // Edge case where the related resource is not readable (for example: NotExposed) but we have groups to read the whole related object
    public const OPENAPI_DEFINITION_NAME = 'openapi_definition_name';
    public const PARTIAL_UPDATE = 'partial_update';
    private const DISCRIMINATOR_UPDATE = 'discriminator_update';
    private const BLANK_NODE_INHERITED_GEN_ID = 'blank_node_inherited_gen_id';

    public function __construct(ResourceMetadataCollectionFactoryInterface $resourceMetadataFactory, private readonly PropertyNameCollectionFactoryInterface $propertyNameCollectionFactory, private readonly PropertyMetadataFactoryInterface $propertyMetadataFactory, private readonly ?NameConverterInterface $nameConverter = null, ?ResourceClassResolverInterface $resourceClassResolver = null, private ?DefinitionNameFactoryInterface $definitionNameFactory = null, private readonly ?ClassDiscriminatorResolverInterface $classDiscriminatorResolver = null, private readonly bool $resourcePolymorphism = false)
    {
        if (!$definitionNameFactory) {
            $this->definitionNameFactory = new DefinitionNameFactory();
        }

        $this->resourceMetadataFactory = $resourceMetadataFactory;
        $this->resourceClassResolver = $resourceClassResolver;
    }

    /**
     * {@inheritdoc}
     */
    public function buildSchema(string $className, string $format = 'json', string $type = Schema::TYPE_OUTPUT, ?Operation $operation = null, ?Schema $schema = null, ?array $serializerContext = null, bool $forceCollection = false): Schema
    {
        $schema = $schema ? clone $schema : new Schema();

        $operationWasProvided = null !== $operation;

        if (!$this->isResourceClass($className)) {
            $serializerContext ??= $operation ? $this->getSerializerContext($operation, $type) : [];
            $operation = null;
            $inputOrOutputClass = $className;
        } else {
            $operation = $this->findOperation($className, $type, $operation, $serializerContext, $format);
            $inputOrOutputClass = $this->findOutputClass($className, $type, $operation, $serializerContext);
            if ($operationWasProvided || !($serializerContext[self::FORCE_SUBSCHEMA] ?? false)) {
                $serializerContext = ($serializerContext ?? []) + $this->getSerializerContext($operation, $type);
            }
        }

        $discriminatorUpdate = $serializerContext[self::DISCRIMINATOR_UPDATE] ?? null;
        unset($serializerContext[self::DISCRIMINATOR_UPDATE]);

        if (null === $inputOrOutputClass) {
            // input or output disabled
            return $schema;
        }

        $validationGroups = $operation ? $this->getValidationGroups($operation) : [];
        $version = $schema->getVersion();
        $method = $operation instanceof HttpOperation ? $operation->getMethod() : 'GET';
        if (!$operation) {
            $method = Schema::TYPE_INPUT === $type ? 'POST' : 'GET';
        }

        // In case of FORCE_SUBSCHEMA an object can be writable through another class even though it has no POST operation
        // QUERY (RFC 10008) is a safe read but still carries an input body (its criteria object).
        if (!($serializerContext[self::FORCE_SUBSCHEMA] ?? false) && Schema::TYPE_OUTPUT !== $type && !\in_array($method, ['POST', 'PATCH', 'PUT', 'QUERY'], true) && true !== $operation?->canDeserialize()) {
            return $schema;
        }

        $isJsonMergePatch = 'merge-patch' === $discriminatorUpdate || ('json' === $format && 'PATCH' === $method && Schema::TYPE_INPUT === $type);
        $isNonStandardPut = 'partial' === $discriminatorUpdate || (Schema::TYPE_INPUT === $type && 'PUT' === $method && !($operation?->getExtraProperties()['standard_put'] ?? true));
        $isPartialUpdate = $isJsonMergePatch || $isNonStandardPut;
        $definitionFormat = match (true) {
            default => $format,
            $isJsonMergePatch => 'merge-patch+json',
        };

        $definitionName = $this->definitionNameFactory->create($className, $definitionFormat, $inputOrOutputClass, $operation, $serializerContext + [
            'schema_type' => $type,
            self::PARTIAL_UPDATE => $isPartialUpdate && !$isJsonMergePatch,
        ]);

        if (!isset($schema['$ref']) && !isset($schema['type'])) {
            $ref = $this->getSchemaUriPrefix($version).$definitionName;
            if ($forceCollection || (!\in_array($method, ['POST', 'QUERY'], true) && $operation instanceof CollectionOperationInterface)) {
                $schema['type'] = 'array';
                $schema['items'] = ['$ref' => $ref];
            } else {
                $schema['$ref'] = $ref;
            }
        }

        $definitions = $schema->getDefinitions();
        if (isset($definitions[$definitionName])) {
            // Already computed
            return $schema;
        }

        $mapping = Schema::VERSION_SWAGGER !== $version && ($this->resourcePolymorphism || !$this->resourceClassResolver?->isResourceClass($inputOrOutputClass)) ? $this->classDiscriminatorResolver?->getMappingForClass($inputOrOutputClass) : null;
        [$subtypes, $ownTypeValues] = $mapping ? $this->getDirectSubtypes($mapping, $inputOrOutputClass) : [[], []];
        $hasOwnBranch = $subtypes && $ownTypeValues;
        $subtypeContext = $serializerContext + [self::FORCE_SUBSCHEMA => true, self::DISCRIMINATOR_UPDATE => match (true) {
            $isJsonMergePatch => 'merge-patch',
            $isPartialUpdate => 'partial',
            default => null,
        }];

        if ($subtypes && !$hasOwnBranch) {
            $this->buildDiscriminatorDefinition($schema, $definitionName, $inputOrOutputClass, $mapping, $subtypes, [], $format, $type, $subtypeContext, $serializerContext);

            return $schema;
        }

        /** @var \ArrayObject<string, mixed> $definition */
        $definition = new \ArrayObject(['type' => 'object']);
        $definitions[$definitionName] = $definition;
        if ($description = $operation?->getDescription()) {
            $definition['description'] = $description;
        }

        // additionalProperties are allowed by default, so it does not need to be set explicitly, unless allow_extra_attributes is false
        // See https://json-schema.org/understanding-json-schema/reference/object.html#properties
        if (false === ($serializerContext[AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES] ?? true)) {
            $definition['additionalProperties'] = false;
        }

        // see https://github.com/json-schema-org/json-schema-spec/pull/737
        // deprecation belongs to the operation/path, not to a resource shape embedded in another schema:
        // a guessed operation under FORCE_SUBSCHEMA must not leak `deprecated` onto the sub-schema (see #7064)
        if (Schema::VERSION_SWAGGER !== $version && $operation && $operation->getDeprecationReason()
            && ($operationWasProvided || !($serializerContext[self::FORCE_SUBSCHEMA] ?? false))) {
            $definition['deprecated'] = true;
        }

        // externalDocs is an OpenAPI specific extension, but JSON Schema allows additional keys, so we always add it
        // See https://json-schema.org/latest/json-schema-core.html#rfc.section.6.4
        if ($operation instanceof HttpOperation && ($operation->getTypes()[0] ?? null)) {
            $definition['externalDocs'] = ['url' => $operation->getTypes()[0]];
        }

        $options = ['schema_type' => $type] + $this->getFactoryOptions($serializerContext, $validationGroups);
        foreach ($this->propertyNameCollectionFactory->create($inputOrOutputClass, $options) as $propertyName) {
            $propertyMetadata = $this->propertyMetadataFactory->create($inputOrOutputClass, $propertyName, $options);

            if (false === $propertyMetadata->isReadable() && false === $propertyMetadata->isWritable()) {
                continue;
            }

            $normalizedPropertyName = $this->nameConverter ? $this->nameConverter->normalize($propertyName, $inputOrOutputClass, $format, $serializerContext) : $propertyName;
            if ($propertyMetadata->isRequired() && !$isPartialUpdate) {
                $definition['required'][] = $normalizedPropertyName;
            }

            $this->buildPropertySchema($schema, $definitionName, $normalizedPropertyName, $propertyMetadata, $serializerContext, $format, $type);
        }

        if ($this->resourcePolymorphism || !$this->resourceClassResolver?->isResourceClass($inputOrOutputClass)) {
            $this->addDiscriminatorProperties($definition, $inputOrOutputClass, $format, $serializerContext, $isPartialUpdate);
        }

        if ($hasOwnBranch) {
            $this->buildDiscriminatorDefinition($schema, $definitionName, $inputOrOutputClass, $mapping, $subtypes, $ownTypeValues, $format, $type, $subtypeContext, $serializerContext);
        }

        return $schema;
    }

    /**
     * @param array<string, class-string> $subtypes
     * @param list<string>                $ownTypeValues
     */
    private function buildDiscriminatorDefinition(Schema $schema, string $definitionName, string $class, ClassDiscriminatorMapping $mapping, array $subtypes, array $ownTypeValues, string $format, string $type, array $subtypeContext, array $serializerContext): void
    {
        $version = $schema->getVersion();
        $prefix = $this->getSchemaUriPrefix($version);
        $definitions = $schema->getDefinitions();
        /** @var \ArrayObject<string, mixed> $definition */
        $definition = $definitions[$definitionName] ?? new \ArrayObject();

        $oneOf = $refs = [];
        if ($ownTypeValues) {
            $ownKeywords = array_flip(['type', 'properties', 'required', 'additionalProperties']);
            $oneOf[] = array_intersect_key($definition->getArrayCopy(), $ownKeywords);
            $definition->exchangeArray(array_diff_key($definition->getArrayCopy(), $ownKeywords));
            foreach ($ownTypeValues as $typeValue) {
                $refs[$typeValue] = $prefix.$definitionName;
            }
        } else {
            $definition->exchangeArray([]);
        }

        // registered before recursing so that a subclass referencing its parent does not loop
        $definitions[$definitionName] = $definition;

        $branches = [];
        foreach ($subtypes as $typeValue => $subtype) {
            $subSchema = new Schema($version);
            $subSchema->setDefinitions($definitions);
            $result = ($this->schemaFactory ?: $this)->buildSchema($subtype, $format, $type, null, $subSchema, $subtypeContext);

            if (isset($result['$ref'])) {
                $branches[$result['$ref']] = ['$ref' => $result['$ref']];
                $refs[$typeValue] = $result['$ref'];
            }
        }

        $definition['oneOf'] = [...$oneOf, ...array_values($branches)];
        if (Schema::VERSION_OPENAPI === $version) {
            $definition['discriminator'] = ['propertyName' => $this->normalizeTypeProperty($mapping->getTypeProperty(), $class, $format, $serializerContext), 'mapping' => $refs];
        }
    }

    /**
     * @return array{array<string, class-string>, list<string>} the strict subclasses declared in the map indexed by type value, and the type values of the class itself
     */
    private function getDirectSubtypes(ClassDiscriminatorMapping $mapping, string $class): array
    {
        $subtypes = $ownTypeValues = [];
        foreach ($mapping->getTypesMapping() as $typeValue => $typeClass) {
            if ($typeClass === $class) {
                $ownTypeValues[] = (string) $typeValue;
                continue;
            }

            if (is_a($typeClass, $class, true)) {
                $subtypes[(string) $typeValue] = $typeClass;
            }
        }

        return [$subtypes, $ownTypeValues];
    }

    /**
     * @param \ArrayObject<string, mixed> $definition
     */
    private function addDiscriminatorProperties(\ArrayObject $definition, string $class, string $format, array $serializerContext, bool $isPartialUpdate): void
    {
        $requiredNames = [];
        foreach ($definition['required'] ?? [] as $requiredName) {
            $requiredNames[$requiredName] = true;
        }

        foreach ($this->getDiscriminatorTypes($class) as $typeProperty => ['values' => $values, 'required' => $required]) {
            $name = $this->normalizeTypeProperty($typeProperty, $class, $format, $serializerContext);
            $definition['properties'][$name] = ['type' => 'string', 'enum' => $values];
            if ($required && !$isPartialUpdate && !isset($requiredNames[$name])) {
                $definition['required'][] = $name;
                $requiredNames[$name] = true;
            }
        }
    }

    /**
     * The type properties of every discriminator map the class is declared in, from the nearest map to the outer ones.
     *
     * @return array<string, array{values: non-empty-list<string>, required: bool}>
     */
    private function getDiscriminatorTypes(string $class): array
    {
        $types = [];
        $mapped = $from = $class;
        while ($this->classDiscriminatorResolver && null !== $from && $mapping = $this->classDiscriminatorResolver->getMappingForMappedObject($from)) {
            $declaring = $from;
            while (false !== $declaring && $this->classDiscriminatorResolver->getMappingForClass($declaring) !== $mapping) {
                $declaring = get_parent_class($declaring);
            }

            $defaultType = $mapping->getDefaultType();
            $values = [];
            $required = true;
            foreach ($mapping->getTypesMapping() as $typeValue => $typeClass) {
                if ($typeClass !== $mapped) {
                    continue;
                }

                $value = (string) $typeValue;
                $values[] = $value;
                if (null !== $defaultType && $value === $defaultType) {
                    $required = false;
                }
            }

            if (!$values && null !== $value = $mapping->getMappedObjectType($mapped)) {
                $values = [$value];
                if (null !== $defaultType && $value === $defaultType) {
                    $required = false;
                }
            }

            if ($values) {
                $types[$mapping->getTypeProperty()] ??= ['values' => $values, 'required' => $required];
            }

            $mapped = $declaring;
            $from = false === $declaring ? null : (get_parent_class($declaring) ?: null);
        }

        return $types;
    }

    private function normalizeTypeProperty(string $typeProperty, string $class, string $format, array $serializerContext): string
    {
        return $this->nameConverter ? $this->nameConverter->normalize($typeProperty, $class, $format, $serializerContext) : $typeProperty;
    }

    private function buildPropertySchema(Schema $schema, string $definitionName, string $normalizedPropertyName, ApiProperty $propertyMetadata, array $serializerContext, string $format, string $parentType): void
    {
        $version = $schema->getVersion();
        if (Schema::VERSION_SWAGGER === $version || Schema::VERSION_OPENAPI === $version) {
            $additionalPropertySchema = $propertyMetadata->getOpenapiContext();
        } else {
            $additionalPropertySchema = $propertyMetadata->getJsonSchemaContext();
        }

        $propertySchema = array_merge(
            $propertyMetadata->getSchema() ?? [],
            $additionalPropertySchema ?? []
        );

        $extraProperties = $propertyMetadata->getExtraProperties();
        // see AttributePropertyMetadataFactory
        if (true === ($extraProperties[SchemaPropertyMetadataFactory::JSON_SCHEMA_USER_DEFINED] ?? false)) {
            // schema seems to have been declared by the user: do not override nor complete user value
            $schema->getDefinitions()[$definitionName]['properties'][$normalizedPropertyName] = new \ArrayObject($propertySchema);

            return;
        }

        $type = $propertyMetadata->getNativeType();

        $shapeType = $this->getArrayShapeType($type);
        if ($shapeType && \is_array($propertySchema['properties'] ?? null)) {
            $propertySchema['properties'] = $this->completeArrayShapeProperties($propertySchema['properties'], $shapeType, $schema, $format, $parentType, $serializerContext);
            $schema->getDefinitions()[$definitionName]['properties'][$normalizedPropertyName] = new \ArrayObject($propertySchema);

            return;
        }

        $isBlankNode = 'iri-reference' === ($propertySchema['format'] ?? $propertySchema['items']['format'] ?? null) && $this->isBlankNodeType($type);
        if ($isBlankNode) {
            unset($propertySchema['type'], $propertySchema['format'], $propertySchema['example'], $propertySchema['items']);
        }

        // Type is defined in an allOf, anyOf, or oneOf
        $propertySchemaType = $this->getSchemaValue($propertySchema, 'type');
        $currentRef = $this->getSchemaValue($propertySchema, '$ref');
        $isSchemaDefined = null !== ($currentRef ?? $this->getSchemaValue($propertySchema, 'format') ?? $this->getSchemaValue($propertySchema, 'enum'));
        if (!$isBlankNode && !$isSchemaDefined && Schema::UNKNOWN_TYPE !== $propertySchemaType) {
            $isSchemaDefined = true;
        }

        // Check if the type is considered "unknown" by SchemaPropertyMetadataFactory
        if (isset($propertySchema['additionalProperties']['type']) && Schema::UNKNOWN_TYPE === $propertySchema['additionalProperties']['type']) {
            $isSchemaDefined = false;
        }

        if (!$isBlankNode && $isSchemaDefined && Schema::UNKNOWN_TYPE !== $propertySchemaType) {
            // If schema is defined and not marked as unknown, or if no type info exists, return early
            $schema->getDefinitions()[$definitionName]['properties'][$normalizedPropertyName] = new \ArrayObject($propertySchema);

            return;
        }

        if (Schema::UNKNOWN_TYPE === $propertySchemaType) {
            // the type is resolved to a reference below: drop the unresolved one, keep the rest of the property schema
            $propertySchema = $this->withoutTypeExpression($propertySchema);
        }

        // property schema is created in SchemaPropertyMetadataFactory, but it cannot build resource reference ($ref)
        // complete property schema with resource reference ($ref) if it's related to an object/resource
        $refs = [];
        $isNullable = $type?->isNullable() ?? false;

        // TODO: refactor this with TypeInfo we shouldn't have to loop like this, the below code handles object refs
        if ($type) {
            foreach ($type instanceof CompositeTypeInterface ? $type->getTypes() : [$type] as $t) {
                if ($t instanceof BuiltinType && TypeIdentifier::NULL === $t->getTypeIdentifier()) {
                    continue;
                }

                $valueType = $t;
                $isCollection = $t instanceof CollectionType;

                if ($isCollection) {
                    $valueType = TypeHelper::getCollectionValueType($t);
                }

                if ($valueType instanceof UnionType) {
                    $unionRefs = [];

                    foreach ($valueType->getTypes() as $subtype) {
                        if ($subtype instanceof BuiltinType && TypeIdentifier::NULL === $subtype->getTypeIdentifier()) {
                            continue;
                        }

                        if ($subtype instanceof ObjectType) {
                            $className = $subtype->getClassName();
                        } elseif ($subtype instanceof BuiltinType && $subtype->getTypeIdentifier()->isScalar()) {
                            $unionRefs[] = match ($subtype->getTypeIdentifier()) {
                                TypeIdentifier::INT => ['type' => 'integer'],
                                TypeIdentifier::FLOAT => ['type' => 'number'],
                                TypeIdentifier::BOOL => ['type' => 'boolean'],
                                TypeIdentifier::TRUE => ['type' => 'boolean', 'const' => true],
                                TypeIdentifier::FALSE => ['type' => 'boolean', 'const' => false],
                                TypeIdentifier::STRING => ['type' => 'string'],
                                default => ['type' => 'null'],
                            };

                            continue;
                        } else {
                            continue;
                        }

                        $subSchema = new Schema($version);
                        $subSchema->setDefinitions($schema->getDefinitions());

                        $result = ($this->schemaFactory ?: $this)->buildSchema(
                            $className,
                            $format,
                            $parentType,
                            null,
                            $subSchema,
                            $serializerContext + [self::FORCE_SUBSCHEMA => true],
                        );

                        if (isset($result['$ref'])) {
                            $unionRefs[] = ['$ref' => $result['$ref']];
                        }
                    }

                    if ($unionRefs) {
                        if ($isCollection) {
                            $propertySchema['type'] = 'array';
                            $propertySchema['items'] = 1 === \count($unionRefs)
                                ? $unionRefs[0]
                                : ['anyOf' => $unionRefs];
                            if ($isNullable) {
                                $propertySchema['type'] = $this->withNullType($propertySchema['type']);
                            }
                        } else {
                            $refs = 1 === \count($unionRefs)
                                ? [$unionRefs[0]]
                                : $unionRefs;
                        }
                    }

                    continue;
                }

                if (!$valueType instanceof ObjectType && !$valueType instanceof GenericType) {
                    continue;
                }

                if ($valueType instanceof ObjectType) {
                    $className = $valueType->getClassName();
                } elseif (($wrappedType = $valueType->getWrappedType()) instanceof ObjectType) {
                    // GenericType
                    $className = $wrappedType->getClassName();
                } else {
                    continue;
                }

                $inheritedGenId = $serializerContext[self::BLANK_NODE_INHERITED_GEN_ID] ?? $serializerContext['gen_id'] ?? true;
                $blankNodeGenId = null === $propertyMetadata->getGenId() && BlankNodeHelper::isBlankNode($className, $this->resourceClassResolver, $this->resourceMetadataFactory);
                $childSerializerContext = [self::FORCE_SUBSCHEMA => true, 'gen_id' => $propertyMetadata->getGenId() ?? ($blankNodeGenId ? false : $inheritedGenId)] + $serializerContext;
                unset($childSerializerContext[self::BLANK_NODE_INHERITED_GEN_ID]);
                if ($blankNodeGenId) {
                    $childSerializerContext[self::BLANK_NODE_INHERITED_GEN_ID] = $inheritedGenId;
                }
                if (isset($serializerContext[AbstractNormalizer::ATTRIBUTES])) {
                    $attributes = $serializerContext[AbstractNormalizer::ATTRIBUTES];
                    if (\is_array($attributes) && \array_key_exists($normalizedPropertyName, $attributes) && \is_array($attributes[$normalizedPropertyName])) {
                        $childSerializerContext[AbstractNormalizer::ATTRIBUTES] = $attributes[$normalizedPropertyName];
                    } else {
                        unset($childSerializerContext[AbstractNormalizer::ATTRIBUTES]);
                    }
                }

                $subSchemaInstance = new Schema($version);
                $subSchemaInstance->setDefinitions($schema->getDefinitions());
                $subSchemaFactory = $this->schemaFactory ?: $this;
                $subSchemaResult = $subSchemaFactory->buildSchema(
                    $className,
                    $format,
                    $parentType,
                    null,
                    $subSchemaInstance,
                    $childSerializerContext,
                    false,
                );
                if (!isset($subSchemaResult['$ref'])) {
                    continue;
                }

                if ($isCollection) {
                    $key = ($propertySchema['type'] ?? null) === 'object' ? 'additionalProperties' : 'items';
                    if (!isset($propertySchema['type'])) {
                        $propertySchema['type'] = 'array';
                    }

                    if (!isset($propertySchema[$key]) || !\is_array($propertySchema[$key])) {
                        $propertySchema[$key] = [];
                    }
                    $propertySchema[$key] = ['$ref' => $subSchemaResult['$ref']];
                    if ($isNullable) {
                        $propertySchema['type'] = $this->withNullType($propertySchema['type']);
                    }
                    $refs = [];
                    break;
                }

                $refs[] = ['$ref' => $subSchemaResult['$ref']];
            }
        }

        if (!empty($refs)) {
            if ($isNullable) {
                $refs[] = ['type' => 'null'];
            }

            if (($c = \count($refs)) > 1) {
                $propertySchema[$type instanceof IntersectionType ? 'allOf' : 'anyOf'] = $refs;
            } elseif (1 === $c) {
                $propertySchema['$ref'] = $refs[0]['$ref'];
            }
        }

        if (null !== $propertyMetadata->getUriTemplate() || (!\array_key_exists('readOnly', $propertySchema) && false === $propertyMetadata->isWritable() && !$propertyMetadata->isInitializable()) && !isset($propertySchema['$ref'])) {
            $propertySchema['readOnly'] = true;
        }

        $schema->getDefinitions()[$definitionName]['properties'][$normalizedPropertyName] = new \ArrayObject($propertySchema);
    }

    private function isBlankNodeType(?Type $type): bool
    {
        foreach ($type instanceof CompositeTypeInterface ? $type->getTypes() : [$type] as $t) {
            $valueType = $t instanceof CollectionType ? TypeHelper::getCollectionValueType($t) : $t;
            if ($valueType instanceof ObjectType && !$valueType instanceof EnumType && BlankNodeHelper::isBlankNode($valueType->getClassName(), $this->resourceClassResolver, $this->resourceMetadataFactory)) {
                return true;
            }
        }

        return false;
    }

    private function getArrayShapeType(?Type $type): ?ArrayShapeType
    {
        if ($type instanceof ArrayShapeType) {
            return array_is_list($type->getShape()) ? null : $type;
        }

        if (!$type instanceof UnionType) {
            return null;
        }

        $members = array_filter($type->getTypes(), static fn (Type $t): bool => !$t instanceof BuiltinType || TypeIdentifier::NULL !== $t->getTypeIdentifier());

        return 1 === \count($members) ? $this->getArrayShapeType(reset($members)) : null;
    }

    private function completeArrayShapeProperties(array $properties, ArrayShapeType $shapeType, Schema $schema, string $format, string $parentType, array $serializerContext): array
    {
        foreach ($shapeType->getShape() as $key => ['type' => $valueType]) {
            $key = (string) $key;
            if (!\is_array($properties[$key] ?? null)) {
                continue;
            }

            if (Schema::UNKNOWN_TYPE !== ($properties[$key]['type'] ?? null)) {
                if (($nestedShape = $this->getArrayShapeType($valueType)) && \is_array($properties[$key]['properties'] ?? null)) {
                    $properties[$key]['properties'] = $this->completeArrayShapeProperties($properties[$key]['properties'], $nestedShape, $schema, $format, $parentType, $serializerContext);
                }

                continue;
            }

            $isNullable = $valueType->isNullable();
            $objectType = $valueType instanceof UnionType
                ? array_values(array_filter($valueType->getTypes(), static fn (Type $t): bool => $t instanceof ObjectType))[0] ?? null
                : $valueType;
            if (!$objectType instanceof ObjectType) {
                continue;
            }

            $subSchema = new Schema($schema->getVersion());
            $subSchema->setDefinitions($schema->getDefinitions());
            unset($serializerContext[AbstractNormalizer::ATTRIBUTES]);
            $result = ($this->schemaFactory ?: $this)->buildSchema(
                $objectType->getClassName(),
                $format,
                $parentType,
                null,
                $subSchema,
                [self::FORCE_SUBSCHEMA => true] + $serializerContext,
                false,
            );

            if (!isset($result['$ref'])) {
                continue;
            }

            $properties[$key] = $isNullable ? ['anyOf' => [['$ref' => $result['$ref']], ['type' => 'null']]] : ['$ref' => $result['$ref']];
        }

        return $properties;
    }

    private function getValidationGroups(Operation $operation): array
    {
        $groups = $operation->getValidationContext()['groups'] ?? [];

        if (\is_object($groups) && property_exists($groups, 'groups') && \is_array($groups->groups)) {
            return [$groups];
        }

        return \is_array($groups) && !\is_callable($groups) ? $groups : [];
    }

    /**
     * Gets the options for the property name collection / property metadata factories.
     */
    private function getFactoryOptions(array $serializerContext, array $validationGroups): array
    {
        $options = [
            /* @see https://github.com/symfony/symfony/blob/v5.1.0/src/Symfony/Component/PropertyInfo/Extractor/ReflectionExtractor.php */
            'enable_getter_setter_extraction' => true,
        ];

        if (isset($serializerContext[AbstractNormalizer::GROUPS])) {
            /* @see https://github.com/symfony/symfony/blob/v4.2.6/src/Symfony/Component/PropertyInfo/Extractor/SerializerExtractor.php */
            $options['serializer_groups'] = (array) $serializerContext[AbstractNormalizer::GROUPS];
        }

        if (isset($serializerContext[AbstractNormalizer::ATTRIBUTES])) {
            $options['serializer_attributes'] = (array) $serializerContext[AbstractNormalizer::ATTRIBUTES];
        }

        if ($validationGroups) {
            $options['validation_groups'] = $validationGroups;
        }

        if ($ignoredAttributes = $serializerContext['ignored_attributes'] ?? null) {
            $options['ignored_attributes'] = $ignoredAttributes;
        }

        return $options;
    }

    public function setSchemaFactory(SchemaFactoryInterface $schemaFactory): void
    {
        $this->schemaFactory = $schemaFactory;
    }

    /**
     * Drops every key getSchemaValue() reads the type from, keeping the keys that document or
     * constrain the property.
     */
    private function withoutTypeExpression(array $schema): array
    {
        unset($schema['type'], $schema['items'], $schema['allOf'], $schema['anyOf'], $schema['oneOf']);

        return $schema;
    }

    private function withNullType(array|string $type): array
    {
        $types = (array) $type;

        return \in_array('null', $types, true) ? $types : [...$types, 'null'];
    }

    private function getSchemaValue(array $schema, string $key): array|string|null
    {
        if (isset($schema['items'])) {
            $schema = $schema['items'];
        }

        return $schema[$key] ?? $schema['allOf'][0][$key] ?? $schema['anyOf'][0][$key] ?? $schema['oneOf'][0][$key] ?? null;
    }
}
