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

namespace ApiPlatform\Hydra\JsonSchema;

use ApiPlatform\JsonSchema\Generator\ApiPlatformDefinitionPolicy;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Util\ResourceClassInfoTrait;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\DefinitionParent;
use Symfony\Component\JsonSchema\DefinitionProcessor\DefinitionProcessorInterface;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;

final class ItemDefinitionProcessor implements DefinitionProcessorInterface
{
    use ResourceClassInfoTrait;

    public function __construct(
        ResourceMetadataCollectionFactoryInterface $resourceMetadataFactory,
        private readonly ApiPlatformDefinitionPolicy $definitionPolicy,
    ) {
        $this->resourceMetadataFactory = $resourceMetadataFactory;
    }

    public function process(array $definition, ObjectType|GenericType $type, Configuration $config, SchemaDocument $document, ?DefinitionParent $parent): array
    {
        $class = ($type instanceof GenericType ? $type->getWrappedType() : $type)->getClassName();

        if (null === $parent || 'jsonld' !== $config->format || !$this->isResourceClass($class)) {
            return $definition;
        }

        $baseName = $this->definitionPolicy->resolveGenId($parent, $config) ? SchemaFactory::ITEM_BASE_SCHEMA_NAME : SchemaFactory::ITEM_WITHOUT_ID_BASE_SCHEMA_NAME;
        $item = ['allOf' => [['$ref' => $config->dialect->refPath.$baseName], $definition]];

        if (isset($definition['description'])) {
            $item['description'] = $definition['description'];
            unset($item['allOf'][1]['description']);
        }

        return $item;
    }
}
