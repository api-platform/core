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

namespace ApiPlatform\JsonSchema\Generator;

use ApiPlatform\JsonSchema\Metadata\Property\Factory\SchemaPropertyMetadataFactory;
use ApiPlatform\JsonSchema\Schema;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\PropertySchemaEnricher\PropertySchema;
use Symfony\Component\JsonSchema\PropertySchemaEnricher\PropertySchemaEnricherInterface;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\ObjectType;

final class ApiPropertySchemaEnricher implements PropertySchemaEnricherInterface
{
    private const STRUCTURAL_KEYWORDS = ['type' => true, 'items' => true, 'additionalProperties' => true, 'anyOf' => true, 'allOf' => true, 'oneOf' => true, '$ref' => true, 'enum' => true, 'format' => true, 'const' => true];
    private const OWNED_KEYWORDS = ['type' => true, 'items' => true, 'additionalProperties' => true, 'properties' => true, 'required' => true, 'anyOf' => true, 'allOf' => true, 'oneOf' => true, '$ref' => true, 'readOnly' => true, 'writeOnly' => true, 'description' => true, 'deprecated' => true, 'externalDocs' => true, 'default' => true, 'example' => true];

    public function __construct(
        private readonly PropertyMetadataAccessor $accessor,
        private readonly ResourceClassResolverInterface $resourceClassResolver,
        private readonly ApiPlatformDefinitionPolicy $definitionPolicy,
    ) {
    }

    public function enrich(PropertySchema $property, Configuration $config, SchemaDocument $document): PropertySchema
    {
        $metadata = $this->accessor->get($property->class, $property->property, PropertyMetadataAccessor::contextFromConfiguration($config));
        $required = true === $metadata->isRequired();

        if (true === ($metadata->getExtraProperties()[SchemaPropertyMetadataFactory::JSON_SCHEMA_USER_DEFINED] ?? false)) {
            return $property->withRequired($required);
        }

        $contextSchema = Schema::VERSION_JSON_SCHEMA === $config->context[ConfigurationFactory::CONTEXT_VERSION] ? $metadata->getJsonSchemaContext() : $metadata->getOpenapiContext();
        $metadataSchema = $metadata->getSchema() ?? [];
        $merged = [];
        foreach ($property->schema as $keyword => $value) {
            if ('default' !== $keyword) {
                $merged[$keyword] = $value;
            }
        }
        foreach ($metadataSchema as $keyword => $value) {
            if (!isset(self::OWNED_KEYWORDS[$keyword])) {
                $merged[$keyword] = $value;
            }
        }
        foreach ($this->getDocumentation($metadata) as $keyword => $value) {
            $merged[$keyword] = $value;
        }

        $schema = [];
        foreach ($metadataSchema as $keyword => $value) {
            if (\array_key_exists($keyword, $merged)) {
                $schema[$keyword] = $merged[$keyword];
            }
        }
        foreach ($merged as $keyword => $value) {
            $schema[$keyword] = $value;
        }

        if ('iri-reference' === ($schema['format'] ?? null) && $metadata->getNativeType()?->isSatisfiedBy($this->isBlankNodeType(...))) {
            unset($schema['format']);
        }

        if ($contextSchema) {
            $overridesStructure = false;
            foreach ($contextSchema as $keyword => $value) {
                if (isset(self::STRUCTURAL_KEYWORDS[$keyword])) {
                    $overridesStructure = true;
                    break;
                }
            }

            $result = [];
            foreach ($schema as $keyword => $value) {
                if (!$overridesStructure || !isset(self::STRUCTURAL_KEYWORDS[$keyword])) {
                    $result[$keyword] = $value;
                }
            }
            foreach ($contextSchema as $keyword => $value) {
                $result[$keyword] = $value;
            }
            $schema = $result;
        }

        return $property->withSchema($schema)->withRequired($required);
    }

    /**
     * @return array<string, mixed>
     */
    private function getDocumentation(ApiProperty $metadata): array
    {
        $documentation = [];

        if (null !== $metadata->getUriTemplate() || (false === $metadata->isWritable() && !$metadata->isInitializable())) {
            $documentation['readOnly'] = true;
        }

        if (false === $metadata->isReadable()) {
            $documentation['writeOnly'] = true;
        }

        if (null !== $description = $metadata->getDescription()) {
            $documentation['description'] = $description;
        }

        if (null !== $metadata->getDeprecationReason()) {
            $documentation['deprecated'] = true;
        }

        if (null !== $iri = $metadata->getTypes()[0] ?? null) {
            $documentation['externalDocs'] = ['url' => $iri];
        }

        $isResourceClass = $metadata->getNativeType()?->isSatisfiedBy($this->isResourceType(...));
        if (null !== ($default = $metadata->getDefault()) && [] !== $default && !$isResourceClass) {
            $documentation['default'] = $default instanceof \BackedEnum ? $default->value : $default;
        }

        if (null !== ($example = $metadata->getExample()) && [] !== $example) {
            $documentation['example'] = $example;
        }

        return $documentation;
    }

    private function isBlankNodeType(Type $type): bool
    {
        return $type instanceof ObjectType && $this->definitionPolicy->isBlankNode($type->getClassName());
    }

    private function isResourceType(Type $type): bool
    {
        return $type instanceof ObjectType && $this->resourceClassResolver->isResourceClass($type->getClassName());
    }
}
