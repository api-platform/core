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

namespace ApiPlatform\Metadata\Tests\Resource\Factory;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\DeleteMutation;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Resource\Factory\AttributesResourceMetadataCollectionFactory;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AbstractTraitPropertyParent;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AttributeConfigOperations;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AttributeDefaultOperations;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AttributeOnlyGraphQlOperationWithShortName;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AttributeOnlyMcpToolWithShortName;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AttributeOnlyOperation;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AttributeOnlyOperationsWithDifferentShortNames;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AttributeOnlyOperationWithShortName;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AttributeResource;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\AttributeResources;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\ConcreteTraitPropertyChild;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\ExtraPropertiesResource;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InvalidExceptionToStatusOperation;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\McpOnlyResource;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\MutationDescription;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\PasswordResource;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\ResourceClassPropagation;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\ResourceClassPropagationTarget;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\SameNameDifferentMethodOperations;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\SameNameGraphQlOperationAttributes;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\SameNameGraphQlOperations;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\WithParameter;
use ApiPlatform\Metadata\Tests\Fixtures\State\AttributeResourceProcessor;
use ApiPlatform\Metadata\Tests\Fixtures\State\AttributeResourceProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorMapping;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorResolverInterface;

/**
 * @author Antoine Bluchet <soyuka@gmail.com>
 */
class AttributesResourceMetadataCollectionFactoryTest extends TestCase
{
    use ProphecyTrait;

    private function getDefaultGraphqlOperations(string $shortName, string $class, mixed $provider = null): array
    {
        return [
            'collection_query' => new QueryCollection(shortName: $shortName, class: $class, normalizationContext: ['skip_null_values' => true], provider: $provider),
            'item_query' => new Query(shortName: $shortName, class: $class, normalizationContext: ['skip_null_values' => true], provider: $provider),
            'update' => new Mutation(shortName: $shortName, class: $class, normalizationContext: ['skip_null_values' => true], name: 'update', description: "Updates a $shortName.", provider: $provider),
            'delete' => new DeleteMutation(shortName: $shortName, class: $class, normalizationContext: ['skip_null_values' => true], name: 'delete', description: "Deletes a $shortName.", provider: $provider),
            'create' => new Mutation(shortName: $shortName, class: $class, normalizationContext: ['skip_null_values' => true], name: 'create', description: "Creates a $shortName.", provider: $provider),
        ];
    }

    public function testCreate(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true);

        $this->assertEquals(
            new ResourceMetadataCollection(AttributeResource::class, [
                new ApiResource(
                    shortName: 'AttributeResource',
                    normalizationContext: ['skip_null_values' => true],
                    class: AttributeResource::class,
                    provider: AttributeResourceProvider::class,
                    operations: [
                        '_api_AttributeResource_get' => new Get(
                            shortName: 'AttributeResource',
                            class: AttributeResource::class,
                            normalizationContext: ['skip_null_values' => true],
                            priority: 1,
                            provider: AttributeResourceProvider::class,
                        ),
                        '_api_AttributeResource_put' => new Put(
                            shortName: 'AttributeResource',
                            class: AttributeResource::class,
                            normalizationContext: ['skip_null_values' => true],
                            priority: 2,
                            provider: AttributeResourceProvider::class,
                        ),
                        '_api_AttributeResource_delete' => new Delete(
                            shortName: 'AttributeResource',
                            class: AttributeResource::class,
                            normalizationContext: ['skip_null_values' => true],
                            priority: 3,
                            provider: AttributeResourceProvider::class,
                        ),
                    ],
                    graphQlOperations: $this->getDefaultGraphqlOperations('AttributeResource', AttributeResource::class, AttributeResourceProvider::class)
                ),
                new ApiResource(
                    shortName: 'AttributeResource2',
                    class: AttributeResource::class,
                    uriTemplate: '/dummy/{dummyId}/attribute_resources/{identifier}{._format}',
                    operations: [
                        '_api_/dummy/{dummyId}/attribute_resources/{identifier}{._format}_get' => new Get(
                            class: AttributeResource::class,
                            uriTemplate: '/dummy/{dummyId}/attribute_resources/{identifier}{._format}',
                            shortName: 'AttributeResource2',
                            inputFormats: ['json' => ['application/merge-patch+json']],
                            priority: 4,
                            status: 301,
                            provider: AttributeResourceProvider::class,
                            processor: [AttributeResourceProcessor::class, 'process']
                        ),
                        '_api_/dummy/{dummyId}/attribute_resources/{identifier}{._format}_patch' => new Patch(
                            class: AttributeResource::class,
                            uriTemplate: '/dummy/{dummyId}/attribute_resources/{identifier}{._format}',
                            shortName: 'AttributeResource2',
                            inputFormats: ['json' => ['application/merge-patch+json']],
                            priority: 5,
                            status: 301,
                            provider: AttributeResourceProvider::class,
                            processor: [AttributeResourceProcessor::class, 'process']
                        ),
                    ],
                    inputFormats: ['json' => ['application/merge-patch+json']],
                    status: 301,
                    provider: AttributeResourceProvider::class,
                    processor: [AttributeResourceProcessor::class, 'process']
                ),
            ]),
            $attributeResourceMetadataCollectionFactory->create(AttributeResource::class)
        );

        $this->assertEquals(
            new ResourceMetadataCollection(AttributeResources::class, [
                new ApiResource(
                    uriTemplate: '/attribute_resources{._format}',
                    shortName: 'AttributeResources',
                    normalizationContext: ['skip_null_values' => true],
                    class: AttributeResources::class,
                    provider: AttributeResourceProvider::class,
                    operations: [
                        '_api_/attribute_resources{._format}_get_collection' => new GetCollection(
                            shortName: 'AttributeResources', class: AttributeResources::class, uriTemplate: '/attribute_resources{._format}', normalizationContext: ['skip_null_values' => true], priority: 1, provider: AttributeResourceProvider::class,
                        ),
                        '_api_/attribute_resources{._format}_post' => new Post(
                            shortName: 'AttributeResources', class: AttributeResources::class, uriTemplate: '/attribute_resources{._format}', normalizationContext: ['skip_null_values' => true], priority: 2, provider: AttributeResourceProvider::class,
                        ),
                    ],
                    graphQlOperations: $this->getDefaultGraphqlOperations('AttributeResources', AttributeResources::class, AttributeResourceProvider::class)
                ),
            ]),
            $attributeResourceMetadataCollectionFactory->create(AttributeResources::class)
        );
    }

    public function testCreateWithDefaults(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory(null, null, [
            'cache_headers' => [
                'max_age' => 60,
                'shared_max_age' => 120,
                'public' => true,
            ],
            'extra_properties' => ['standard_put' => true],
            'non_existing_attribute' => 'foo',
        ]);

        // Check the AttributeDefaultOperations it specifies a shared_max_age that should not be overridden
        $operation = new HttpOperation(shortName: 'AttributeDefaultOperations', class: AttributeDefaultOperations::class, cacheHeaders: ['max_age' => 60, 'shared_max_age' => 60, 'public' => true], paginationItemsPerPage: 10, extraProperties: ['non_existing_attribute' => 'foo', 'generated_operation' => true, 'standard_put' => true]);

        $this->assertEquals(new ResourceMetadataCollection(AttributeDefaultOperations::class, [
            new ApiResource(
                shortName: 'AttributeDefaultOperations',
                class: AttributeDefaultOperations::class,
                graphQlOperations: [],
                operations: [
                    '_api_AttributeDefaultOperations_get' => (new Get())->withOperation($operation),
                    '_api_AttributeDefaultOperations_get_collection' => (new GetCollection())->withOperation($operation),
                    '_api_AttributeDefaultOperations_post' => (new Post())->withOperation($operation),
                    '_api_AttributeDefaultOperations_patch' => (new Patch())->withOperation($operation),
                    '_api_AttributeDefaultOperations_delete' => (new Delete())->withOperation($operation),
                ],
                cacheHeaders: ['max_age' => 60, 'shared_max_age' => 60, 'public' => true],
                paginationItemsPerPage: 10,
                extraProperties: ['non_existing_attribute' => 'foo', 'standard_put' => true]
            ),
        ]), $attributeResourceMetadataCollectionFactory->create(AttributeDefaultOperations::class));
    }

    public function testCreateWithConfigOperations(): void
    {
        $attributesResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory(defaults: ['operations' => [Get::class, Post::class]]);

        $this->assertEquals(new ResourceMetadataCollection(AttributeConfigOperations::class, [
            new ApiResource(
                shortName: 'AttributeConfigOperations',
                operations: [
                    '_api_AttributeConfigOperations_get' => new Get(shortName: 'AttributeConfigOperations', class: AttributeConfigOperations::class, priority: 0, extraProperties: ['generated_operation' => true]),
                    '_api_AttributeConfigOperations_post' => new Post(shortName: 'AttributeConfigOperations', class: AttributeConfigOperations::class, priority: 1, extraProperties: ['generated_operation' => true]),
                ],
                class: AttributeConfigOperations::class,
            ),
        ]), $attributesResourceMetadataCollectionFactory->create(AttributeConfigOperations::class));
    }

    public function testCreateWithAllowCreateDefault(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory(defaults: ['allow_create' => true]);

        $operation = $attributeResourceMetadataCollectionFactory->create(AttributeResource::class)->getOperation('_api_AttributeResource_put');

        $this->assertInstanceOf(Put::class, $operation);
        $this->assertTrue($operation->getAllowCreate());
    }

    public function testCreateShouldNotOverrideWithDefault(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory(
            null, null, [
                'pagination_items_per_page' => 3,
            ]
        );

        $operation = new HttpOperation(shortName: 'AttributeDefaultOperations', class: AttributeDefaultOperations::class, paginationItemsPerPage: 10, cacheHeaders: ['shared_max_age' => 60], extraProperties: ['generated_operation' => true]);
        $this->assertEquals(new ResourceMetadataCollection(AttributeDefaultOperations::class, [
            new ApiResource(
                shortName: 'AttributeDefaultOperations',
                class: AttributeDefaultOperations::class,
                operations: [
                    '_api_AttributeDefaultOperations_get' => (new Get())->withOperation($operation),
                    '_api_AttributeDefaultOperations_get_collection' => (new GetCollection())->withOperation($operation),
                    '_api_AttributeDefaultOperations_post' => (new Post())->withOperation($operation),
                    '_api_AttributeDefaultOperations_patch' => (new Patch())->withOperation($operation),
                    '_api_AttributeDefaultOperations_delete' => (new Delete())->withOperation($operation),
                ],
                cacheHeaders: ['shared_max_age' => 60],
                graphQlOperations: [],
                paginationItemsPerPage: 10
            ),
        ]), $attributeResourceMetadataCollectionFactory->create(AttributeDefaultOperations::class));
    }

    public function testCreateWithDefaultsHavingCanGetters(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory(defaults: [
            'read' => false,
            'deserialize' => false,
            'validate' => false,
            'write' => false,
            'serialize' => false,
            'map' => true,
        ]);

        $operation = $attributeResourceMetadataCollectionFactory->create(AttributeResource::class)->getOperation('_api_AttributeResource_put');

        $this->assertFalse($operation->canRead());
        $this->assertFalse($operation->canDeserialize());
        $this->assertFalse($operation->canValidate());
        $this->assertFalse($operation->canWrite());
        $this->assertFalse($operation->canSerialize());
        $this->assertTrue($operation->canMap());
    }

    public function testExtraProperties(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory();
        $extraPropertiesResource = $attributeResourceMetadataCollectionFactory->create(ExtraPropertiesResource::class);

        $this->assertEquals($extraPropertiesResource[0]->getExtraProperties(), ['foo' => 'bar']);
        $this->assertEquals($extraPropertiesResource->getOperation('_api_ExtraPropertiesResource_get')->getExtraProperties(), ['foo' => 'bar']);
    }

    public function testCreateWithListDefaults(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory(defaults: [
            'types' => ['https://schema.org/CreativeWork'],
            'schemes' => ['https'],
        ]);

        $resourceMetadataCollection = $attributeResourceMetadataCollectionFactory->create(AttributeResource::class);
        $operation = $resourceMetadataCollection->getOperation('_api_AttributeResource_get');

        $this->assertSame(['https://schema.org/CreativeWork'], $resourceMetadataCollection[0]->getTypes());
        $this->assertInstanceOf(HttpOperation::class, $operation);
        $this->assertSame(['https://schema.org/CreativeWork'], $operation->getTypes());
        $this->assertSame(['https'], $operation->getSchemes());
    }

    public function testOverrideNameWithoutOperations(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory();

        $operation = new HttpOperation(shortName: 'AttributeOnlyOperation', class: AttributeOnlyOperation::class);
        $this->assertEquals(new ResourceMetadataCollection(AttributeOnlyOperation::class, [
            new ApiResource(
                shortName: 'AttributeOnlyOperation',
                class: AttributeOnlyOperation::class,
                operations: [
                    'my own name' => (new Get(name: 'my own name', priority: 1))->withOperation($operation),
                ]
            ),
        ]), $attributeResourceMetadataCollectionFactory->create(AttributeOnlyOperation::class));
    }

    public function testAttributeOnlyOperationUsesOperationShortName(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory();

        $metadataCollection = $attributeResourceMetadataCollectionFactory->create(AttributeOnlyOperationWithShortName::class);

        $this->assertSame('CustomShortName', $metadataCollection[0]->getShortName());
        foreach ($metadataCollection[0]->getOperations() as $operation) {
            $this->assertSame('CustomShortName', $operation->getShortName());
        }
    }

    public function testAttributeOnlyOperationsWithDifferentShortNamesAreSplit(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory();

        $metadataCollection = $attributeResourceMetadataCollectionFactory->create(AttributeOnlyOperationsWithDifferentShortNames::class);

        $this->assertCount(2, $metadataCollection);

        $this->assertSame('ItemShortName', $metadataCollection[0]->getShortName());
        $itemOperations = iterator_to_array($metadataCollection[0]->getOperations());
        $this->assertCount(2, $itemOperations);
        foreach ($itemOperations as $operation) {
            $this->assertSame('ItemShortName', $operation->getShortName());
        }
        $this->assertInstanceOf(Get::class, array_values($itemOperations)[0]);
        $this->assertInstanceOf(Post::class, array_values($itemOperations)[1]);

        $this->assertSame('ListShortName', $metadataCollection[1]->getShortName());
        $listOperations = iterator_to_array($metadataCollection[1]->getOperations());
        $this->assertCount(1, $listOperations);
        $this->assertInstanceOf(GetCollection::class, array_values($listOperations)[0]);
        $this->assertSame('ListShortName', array_values($listOperations)[0]->getShortName());
    }

    public function testAttributeOnlyGraphQlOperationUsesOperationShortName(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true);

        $metadataCollection = $attributeResourceMetadataCollectionFactory->create(AttributeOnlyGraphQlOperationWithShortName::class);

        $this->assertSame('CustomGraphQlShortName', $metadataCollection[0]->getShortName());
    }

    public function testAttributeOnlyMcpToolUsesOperationShortName(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory();

        $metadataCollection = $attributeResourceMetadataCollectionFactory->create(AttributeOnlyMcpToolWithShortName::class);

        $this->assertSame('CustomMcpShortName', $metadataCollection[0]->getShortName());
    }

    /**
     * Tests issue #5235.
     */
    public function testNameDeclarationShouldNotBeRemoved(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory();

        $metadataCollection = $attributeResourceMetadataCollectionFactory->create(PasswordResource::class);
        $operations = $metadataCollection[0]->getOperations();
        $this->assertTrue($operations->has('password_set'));
        $this->assertTrue($operations->has('password_reset_token'));
        $this->assertTrue($operations->has('password_reset'));
    }

    public function testDeduplicateShortNames(): void
    {
        $factory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true);

        $collection = $factory->create(AttributeResource::class);

        // First resource keeps original shortName
        $this->assertSame('AttributeResource', $collection[0]->getShortName());

        // Second resource gets deduplicated shortName
        $this->assertSame('AttributeResource2', $collection[1]->getShortName());

        // Operations on the second resource also get the deduplicated shortName
        foreach ($collection[1]->getOperations() as $operation) {
            $this->assertSame('AttributeResource2', $operation->getShortName());
        }
    }

    public function testInvalidExceptionToStatusThrows(): void
    {
        $factory = new AttributesResourceMetadataCollectionFactory();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(\sprintf('The HTTP status code "999" of operation "_api_InvalidExceptionToStatusOperation_get" of resource "%s" is not valid.', InvalidExceptionToStatusOperation::class));

        $factory->create(InvalidExceptionToStatusOperation::class);
    }

    public function testWithParameters(): void
    {
        $attributeResourceMetadataCollectionFactory = new AttributesResourceMetadataCollectionFactory();

        $metadataCollection = $attributeResourceMetadataCollectionFactory->create(WithParameter::class);
        $parameters = $metadataCollection[0]->getParameters();
        $this->assertCount(2, $parameters);
        $parameters = $metadataCollection->getOperation('collection')->getParameters();
        $this->assertCount(3, $parameters);
    }

    /**
     * Tests issue #7187: a `class` set on the `#[ApiResource]` attribute must propagate
     * to the resource itself and to every cascaded operation; the factory must not
     * overwrite the user-provided value with the PHP class name.
     */
    public function testCreatePropagatesExplicitResourceClass(): void
    {
        $factory = new AttributesResourceMetadataCollectionFactory();

        $collection = $factory->create(ResourceClassPropagation::class);

        $this->assertCount(1, $collection);
        $resource = $collection[0];
        $this->assertSame(ResourceClassPropagationTarget::class, $resource->getClass());

        $operations = $resource->getOperations();
        $this->assertNotNull($operations);
        $this->assertGreaterThan(0, \count($operations));
        foreach ($operations as $operation) {
            $this->assertSame(ResourceClassPropagationTarget::class, $operation->getClass());
        }
    }

    /**
     * Tests issue #8285: an explicitly set GraphQL mutation description must be preserved;
     * the generated "{name}s a {shortName}." text is only a fallback when none is provided.
     */
    public function testGraphQlMutationDescriptionIsNotOverwritten(): void
    {
        $factory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true);

        $graphQlOperations = $factory->create(MutationDescription::class)[0]->getGraphQlOperations();

        $this->assertSame('My custom description.', $graphQlOperations['create']->getDescription());
        $this->assertSame('Updates a MutationDescription.', $graphQlOperations['update']->getDescription());
    }

    /**
     * Tests issue #8175: two operations sharing an explicit name silently dropped
     * one another because they collided on the operations collection key.
     */
    public function testDuplicateOperationNameThrows(): void
    {
        $factory = new AttributesResourceMetadataCollectionFactory();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/_api_\/forms\/\{id\}\/submit\{\._format\}/');

        $factory->create(SameNameDifferentMethodOperations::class);
    }

    public function testDuplicateGraphQlOperationNameThrows(): void
    {
        $factory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(\sprintf('GraphQL operation name "item_query" is declared twice on resource "%s".', SameNameGraphQlOperations::class));

        $factory->create(SameNameGraphQlOperations::class);
    }

    public function testDuplicateGraphQlOperationNameOnAttributesThrows(): void
    {
        $factory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(\sprintf('GraphQL operation name "item_query" is declared twice on resource "%s".', SameNameGraphQlOperationAttributes::class));

        $factory->create(SameNameGraphQlOperationAttributes::class);
    }

    public function testPolymorphicResourceWithoutGraphQlOperationsOnlyGetsNestedQueries(): void
    {
        $resolver = $this->createDiscriminatorResolver(ConcreteTraitPropertyChild::class, ['child' => ConcreteTraitPropertyChild::class]);
        $factory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true, classDiscriminatorResolver: $resolver);

        $operations = $factory->create(ConcreteTraitPropertyChild::class)[0]->getGraphQlOperations();

        $this->assertCount(2, $operations);
        foreach ($operations as $operation) {
            $this->assertInstanceOf(Query::class, $operation);
            $this->assertTrue($operation->getNested());
        }
    }

    public function testSubtypeResourceIsDetectedThroughItsParentMapping(): void
    {
        $resolver = $this->createDiscriminatorResolver(AbstractTraitPropertyParent::class, ['child' => ConcreteTraitPropertyChild::class]);
        $factory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true, classDiscriminatorResolver: $resolver);

        $operations = $factory->create(ConcreteTraitPropertyChild::class)[0]->getGraphQlOperations();

        $this->assertCount(2, $operations);
        foreach ($operations as $operation) {
            $this->assertInstanceOf(Query::class, $operation);
            $this->assertTrue($operation->getNested());
        }
    }

    public function testPolymorphicResourceWithExplicitGraphQlOperationsThrows(): void
    {
        $resolver = $this->createDiscriminatorResolver(MutationDescription::class, ['mutation' => MutationDescription::class]);
        $factory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true, classDiscriminatorResolver: $resolver);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(\sprintf('GraphQL is not supported yet for "%s", a resource with a discriminator map', MutationDescription::class));

        $factory->create(MutationDescription::class);
    }

    public function testResourceKeepsDefaultGraphQlOperationsWithoutDiscriminatorResolver(): void
    {
        $factory = new AttributesResourceMetadataCollectionFactory(graphQlEnabled: true);

        $this->assertSame(
            ['item_query', 'collection_query', 'update', 'delete', 'create'],
            array_keys($factory->create(ConcreteTraitPropertyChild::class)[0]->getGraphQlOperations())
        );
    }

    private function createDiscriminatorResolver(string $parentClass, array $typesMapping): ClassDiscriminatorResolverInterface
    {
        $resolver = $this->createStub(ClassDiscriminatorResolverInterface::class);
        $resolver->method('getMappingForClass')->willReturnCallback(static fn (string $class): ?ClassDiscriminatorMapping => $parentClass === $class ? new ClassDiscriminatorMapping('kind', $typesMapping) : null);

        return $resolver;
    }

    public function testMcpOnlyClassHasNoDefaultHttpOperations(): void
    {
        $factory = new AttributesResourceMetadataCollectionFactory();

        $resources = $factory->create(McpOnlyResource::class);

        $this->assertCount(1, $resources);
        $this->assertCount(0, $resources[0]->getOperations());
        $this->assertSame(['mcp_only_tool', 'mcp_only_resource'], array_keys(iterator_to_array($resources[0]->getMcp())));
    }
}
