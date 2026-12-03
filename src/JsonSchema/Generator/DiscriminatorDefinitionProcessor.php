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

use ApiPlatform\JsonSchema\Schema;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\DefinitionParent;
use Symfony\Component\JsonSchema\DefinitionProcessor\DefinitionProcessorInterface;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorMapping;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorResolverInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;

final class DiscriminatorDefinitionProcessor implements DefinitionProcessorInterface
{
    private const OWN_BRANCH_KEYWORDS = ['type' => true, 'properties' => true, 'required' => true, 'additionalProperties' => true];

    public function __construct(
        private readonly ClassDiscriminatorResolverInterface $classDiscriminatorResolver,
        private readonly ApiPlatformDefinitionPolicy $definitionPolicy,
        private readonly ResourceClassResolverInterface $resourceClassResolver,
        private readonly ?NameConverterInterface $nameConverter = null,
        private readonly bool $resourcePolymorphism = false,
    ) {
    }

    public function process(array $definition, ObjectType|GenericType $type, Configuration $config, SchemaDocument $document, ?DefinitionParent $parent): array
    {
        $class = ($type instanceof GenericType ? $type->getWrappedType() : $type)->getClassName();

        if (!$this->resourcePolymorphism && $this->resourceClassResolver->isResourceClass($class)) {
            return $definition;
        }

        $definition = $this->addTypeProperties($definition, $class, $config, $parent);

        if (Schema::VERSION_SWAGGER === $config->context[ConfigurationFactory::CONTEXT_VERSION] || null === $mapping = $this->classDiscriminatorResolver->getMappingForClass($class)) {
            return $definition;
        }

        $subtypes = $ownTypeValues = [];
        foreach ($mapping->getTypesMapping() as $typeValue => $typeClass) {
            if ($typeClass === $class) {
                $ownTypeValues[] = (string) $typeValue;
            } elseif (is_a($typeClass, $class, true)) {
                $subtypes[(string) $typeValue] = $typeClass;
            }
        }

        if (!$subtypes) {
            return $definition;
        }

        return $this->buildDiscriminatedDefinition($definition, $type, $class, $mapping, $subtypes, $ownTypeValues, $config, $document, $parent);
    }

    /**
     * @param array<string, mixed>        $definition
     * @param array<string, class-string> $subtypes
     * @param list<string>                $ownTypeValues
     *
     * @return array<string, mixed>
     */
    private function buildDiscriminatedDefinition(array $definition, ObjectType|GenericType $type, string $class, ClassDiscriminatorMapping $mapping, array $subtypes, array $ownTypeValues, Configuration $config, SchemaDocument $document, ?DefinitionParent $parent): array
    {
        $oneOf = $refs = $seenRefs = [];
        if ($ownTypeValues) {
            $ownBranch = $rest = [];
            foreach ($definition as $keyword => $value) {
                if (isset(self::OWN_BRANCH_KEYWORDS[$keyword])) {
                    $ownBranch[$keyword] = $value;
                } else {
                    $rest[$keyword] = $value;
                }
            }
            $oneOf[] = $ownBranch;
            $definition = $rest;
            $ownRef = $config->dialect->refPath.$this->definitionPolicy->nameFor($type, $config, $document, $parent);
            foreach ($ownTypeValues as $typeValue) {
                $refs[$typeValue] = $ownRef;
            }
        } else {
            $definition = [];
        }

        foreach ($subtypes as $typeValue => $subtype) {
            $branch = $document->describe(Type::object($subtype), $config, $parent);
            if (isset($branch['$ref'])) {
                $ref = $branch['$ref'];
                if (!isset($seenRefs[$ref])) {
                    $seenRefs[$ref] = true;
                    $oneOf[] = ['$ref' => $ref];
                }
                $refs[$typeValue] = $ref;
            }
        }

        $definition['oneOf'] = $oneOf;
        if (Schema::VERSION_OPENAPI === $config->context[ConfigurationFactory::CONTEXT_VERSION]) {
            $definition['discriminator'] = ['propertyName' => $this->normalizeTypeProperty($mapping->getTypeProperty(), $class, $config), 'mapping' => $refs];
        }

        return $definition;
    }

    /**
     * @param array<string, mixed> $definition
     *
     * @return array<string, mixed>
     */
    private function addTypeProperties(array $definition, string $class, Configuration $config, ?DefinitionParent $parent): array
    {
        $types = $this->getDiscriminatorTypes($class);
        if (!$types) {
            return $definition;
        }

        $isPartial = $this->definitionPolicy->isPartial($class, $config, $parent);
        $requiredNames = [];
        foreach ($definition['required'] ?? [] as $requiredName) {
            $requiredNames[$requiredName] = true;
        }

        foreach ($types as $typeProperty => ['values' => $values, 'required' => $required]) {
            $name = $this->normalizeTypeProperty($typeProperty, $class, $config);
            $definition['properties'][$name] = ['type' => 'string', 'enum' => $values];
            if ($required && !$isPartial && !isset($requiredNames[$name])) {
                $definition['required'][] = $name;
                $requiredNames[$name] = true;
            }
        }

        return $definition;
    }

    /**
     * @return array<string, array{values: non-empty-list<string>, required: bool}>
     */
    private function getDiscriminatorTypes(string $class): array
    {
        $types = [];
        $mapped = $from = $class;
        while (null !== $from && $mapping = $this->classDiscriminatorResolver->getMappingForMappedObject($from)) {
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

    private function normalizeTypeProperty(string $typeProperty, string $class, Configuration $config): string
    {
        return $this->nameConverter ? $this->nameConverter->normalize($typeProperty, $class, $config->context[ConfigurationFactory::CONTEXT_FORMAT] ?? null) : $typeProperty;
    }
}
