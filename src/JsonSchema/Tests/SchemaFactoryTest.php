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

namespace ApiPlatform\JsonSchema\Tests;

use ApiPlatform\JsonSchema\DefinitionNameFactory;
use ApiPlatform\JsonSchema\Schema;
use ApiPlatform\JsonSchema\SchemaFactory;
use ApiPlatform\JsonSchema\Tests\Fixtures\ApiResource\ChildAttributeDummy;
use ApiPlatform\JsonSchema\Tests\Fixtures\ApiResource\OverriddenOperationDummy;
use ApiPlatform\JsonSchema\Tests\Fixtures\ApiResource\ParentAttributeDummy;
use ApiPlatform\JsonSchema\Tests\Fixtures\Discriminator\DiscriminatedAnimal;
use ApiPlatform\JsonSchema\Tests\Fixtures\Discriminator\DiscriminatedBike;
use ApiPlatform\JsonSchema\Tests\Fixtures\Discriminator\DiscriminatedCar;
use ApiPlatform\JsonSchema\Tests\Fixtures\Discriminator\DiscriminatedCat;
use ApiPlatform\JsonSchema\Tests\Fixtures\Discriminator\DiscriminatedDog;
use ApiPlatform\JsonSchema\Tests\Fixtures\Discriminator\DiscriminatedGadget;
use ApiPlatform\JsonSchema\Tests\Fixtures\Discriminator\DiscriminatedPhone;
use ApiPlatform\JsonSchema\Tests\Fixtures\Discriminator\DiscriminatedVehicle;
use ApiPlatform\JsonSchema\Tests\Fixtures\DummyResourceInterface;
use ApiPlatform\JsonSchema\Tests\Fixtures\Enum\GenderTypeEnum;
use ApiPlatform\JsonSchema\Tests\Fixtures\GenericChild;
use ApiPlatform\JsonSchema\Tests\Fixtures\NotAResource;
use ApiPlatform\JsonSchema\Tests\Fixtures\NotAResourceWithUnionIntersectTypes;
use ApiPlatform\JsonSchema\Tests\Fixtures\NullableObjectCollection;
use ApiPlatform\JsonSchema\Tests\Fixtures\Serializable;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Property\PropertyNameCollection;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorFromClassMetadata;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\TypeInfo\Type;

class SchemaFactoryTest extends TestCase
{
    use ProphecyTrait;

    public function testBuildSchemaKeepsNullOnNullableObjectCollections(): void
    {
        $child = Type::object(GenericChild::class);
        $types = [
            'optionalChildren' => Type::nullable(Type::list($child)),
            'requiredChildren' => Type::list($child),
            'optionalMixedChildren' => Type::nullable(Type::list(Type::union($child, Type::object(NotAResource::class)))),
        ];

        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactory->method('create')->willReturnCallback(
            static fn (string $resourceClass): PropertyNameCollection => new PropertyNameCollection(match ($resourceClass) {
                NullableObjectCollection::class => array_keys($types),
                GenericChild::class => ['property'],
                default => [],
            })
        );

        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->method('create')->willReturnCallback(
            static fn (string $resourceClass, string $property): ApiProperty => GenericChild::class === $resourceClass
                ? (new ApiProperty())->withNativeType(Type::string())->withReadable(true)->withSchema(['type' => 'string'])
                : (new ApiProperty())->withNativeType($types[$property])->withReadable(true)->withSchema(['type' => Schema::UNKNOWN_TYPE])
        );

        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(false);

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            resourceClassResolver: $resourceClassResolver,
            definitionNameFactory: new DefinitionNameFactory(),
        );
        $resultSchema = $schemaFactory->buildSchema(NullableObjectCollection::class);

        $properties = $resultSchema->getDefinitions()[$resultSchema->getRootDefinitionKey()]['properties'];

        $this->assertSame(['array', 'null'], $properties['optionalChildren']['type']);
        $this->assertSame(['$ref' => '#/definitions/GenericChild'], (array) $properties['optionalChildren']['items']);

        $this->assertSame('array', $properties['requiredChildren']['type']);
        $this->assertSame(['$ref' => '#/definitions/GenericChild'], (array) $properties['requiredChildren']['items']);

        $this->assertSame(['array', 'null'], $properties['optionalMixedChildren']['type']);
        $this->assertArrayHasKey('anyOf', (array) $properties['optionalMixedChildren']['items']);
    }

    public function testBuildSchemaForNonResourceClass(): void
    {
        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create(NotAResource::class, Argument::cetera())->willReturn(new PropertyNameCollection(['foo', 'bar', 'genderType', 'items']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create(NotAResource::class, 'foo', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withReadable(true)
                ->withSchema(['type' => 'string'])
        );
        $propertyMetadataFactoryProphecy->create(NotAResource::class, 'bar', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::int())
                ->withReadable(true)
                ->withDefault('default_bar')
                ->withExample('example_bar')
                ->withSchema(['type' => 'integer', 'default' => 'default_bar', 'example' => 'example_bar'])
        );
        $propertyMetadataFactoryProphecy->create(NotAResource::class, 'genderType', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::object())
                ->withReadable(true)
                ->withDefault('male')
                ->withSchema(['type' => 'object', 'default' => 'male', 'example' => 'male'])
        );
        $propertyMetadataFactoryProphecy->create(NotAResource::class, 'items', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(
                    Type::generic(Type::object(GenericChild::class), Type::int()),
                )
                ->withReadable(true)
                ->withSchema(['type' => Schema::UNKNOWN_TYPE])
        );

        $propertyNameCollectionFactoryProphecy->create(GenericChild::class, Argument::cetera())
            ->willReturn(new PropertyNameCollection(['property']));
        $propertyMetadataFactoryProphecy->create(GenericChild::class, 'property', Argument::cetera())
            ->willReturn(
                (new ApiProperty())
                    ->withNativeType(Type::string())
                    ->withReadable(true)
                    ->withSchema(['type' => 'string'])
            );

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->isResourceClass(NotAResource::class)->willReturn(false);
        $resourceClassResolverProphecy->isResourceClass(GenericChild::class)->willReturn(false);

        $definitionNameFactory = new DefinitionNameFactory();

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceMetadataFactoryProphecy->reveal(),
            propertyNameCollectionFactory: $propertyNameCollectionFactoryProphecy->reveal(),
            propertyMetadataFactory: $propertyMetadataFactoryProphecy->reveal(),
            resourceClassResolver: $resourceClassResolverProphecy->reveal(),
            definitionNameFactory: $definitionNameFactory,
        );
        $resultSchema = $schemaFactory->buildSchema(NotAResource::class);

        $rootDefinitionKey = $resultSchema->getRootDefinitionKey();
        $definitions = $resultSchema->getDefinitions();

        $this->assertSame((new \ReflectionClass(NotAResource::class))->getShortName(), $rootDefinitionKey);
        $this->assertTrue(isset($definitions[$rootDefinitionKey]));
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]);
        $this->assertSame('object', $definitions[$rootDefinitionKey]['type']);
        $this->assertArrayNotHasKey('additionalProperties', $definitions[$rootDefinitionKey]);
        $this->assertArrayHasKey('properties', $definitions[$rootDefinitionKey]);
        $this->assertArrayHasKey('foo', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['foo']);
        $this->assertArrayNotHasKey('default', $definitions[$rootDefinitionKey]['properties']['foo']);
        $this->assertArrayNotHasKey('example', $definitions[$rootDefinitionKey]['properties']['foo']);
        $this->assertSame('string', $definitions[$rootDefinitionKey]['properties']['foo']['type']);
        $this->assertArrayHasKey('bar', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['bar']);
        $this->assertArrayHasKey('default', $definitions[$rootDefinitionKey]['properties']['bar']);
        $this->assertArrayHasKey('example', $definitions[$rootDefinitionKey]['properties']['bar']);
        $this->assertSame('integer', $definitions[$rootDefinitionKey]['properties']['bar']['type']);
        $this->assertSame('default_bar', $definitions[$rootDefinitionKey]['properties']['bar']['default']);
        $this->assertSame('example_bar', $definitions[$rootDefinitionKey]['properties']['bar']['example']);

        $this->assertArrayHasKey('genderType', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['genderType']);
        $this->assertArrayHasKey('default', $definitions[$rootDefinitionKey]['properties']['genderType']);
        $this->assertArrayHasKey('example', $definitions[$rootDefinitionKey]['properties']['genderType']);
        $this->assertSame('object', $definitions[$rootDefinitionKey]['properties']['genderType']['type']);
        $this->assertSame('male', $definitions[$rootDefinitionKey]['properties']['genderType']['default']);
        $this->assertSame('male', $definitions[$rootDefinitionKey]['properties']['genderType']['example']);

        $this->assertArrayHasKey('items', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('$ref', $definitions[$rootDefinitionKey]['properties']['items']);
        $this->assertSame('#/definitions/GenericChild', $definitions[$rootDefinitionKey]['properties']['items']['$ref']);
    }

    public function testBuildSchemaForNonResourceClassWithUnionIntersectTypes(): void
    {
        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create(NotAResourceWithUnionIntersectTypes::class, Argument::cetera())->willReturn(new PropertyNameCollection(['ignoredProperty', 'unionType', 'intersectType']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create(NotAResourceWithUnionIntersectTypes::class, 'ignoredProperty', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::nullable(Type::string()))
                ->withReadable(true)
                ->withSchema(['type' => ['string', 'null']])
        );
        $propertyMetadataFactoryProphecy->create(NotAResourceWithUnionIntersectTypes::class, 'unionType', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::union(Type::string(), Type::int(), Type::float(), Type::null()))
                ->withReadable(true)
                ->withSchema(['oneOf' => [
                    ['type' => ['string', 'null']],
                    ['type' => ['integer', 'null']],
                ]])
        );
        $propertyMetadataFactoryProphecy->create(NotAResourceWithUnionIntersectTypes::class, 'intersectType', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::intersection(Type::object(Serializable::class), Type::object(DummyResourceInterface::class)))
                ->withReadable(true)
                ->withSchema(['type' => 'object'])
        );

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->isResourceClass(NotAResourceWithUnionIntersectTypes::class)->willReturn(false);

        $definitionNameFactory = new DefinitionNameFactory();

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceMetadataFactoryProphecy->reveal(),
            propertyNameCollectionFactory: $propertyNameCollectionFactoryProphecy->reveal(),
            propertyMetadataFactory: $propertyMetadataFactoryProphecy->reveal(),
            resourceClassResolver: $resourceClassResolverProphecy->reveal(),
            definitionNameFactory: $definitionNameFactory,
        );
        $resultSchema = $schemaFactory->buildSchema(NotAResourceWithUnionIntersectTypes::class);

        $rootDefinitionKey = $resultSchema->getRootDefinitionKey();
        $definitions = $resultSchema->getDefinitions();

        $this->assertSame((new \ReflectionClass(NotAResourceWithUnionIntersectTypes::class))->getShortName(), $rootDefinitionKey);
        $this->assertTrue(isset($definitions[$rootDefinitionKey]));
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]);
        $this->assertSame('object', $definitions[$rootDefinitionKey]['type']);
        $this->assertArrayNotHasKey('additionalProperties', $definitions[$rootDefinitionKey]);
        $this->assertArrayHasKey('properties', $definitions[$rootDefinitionKey]);

        $this->assertArrayHasKey('ignoredProperty', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['ignoredProperty']);
        $this->assertSame(['string', 'null'], $definitions[$rootDefinitionKey]['properties']['ignoredProperty']['type']);

        $this->assertArrayHasKey('unionType', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('oneOf', $definitions[$rootDefinitionKey]['properties']['unionType']);
        $this->assertCount(2, $definitions[$rootDefinitionKey]['properties']['unionType']['oneOf']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['unionType']['oneOf'][0]);
        $this->assertSame(['string', 'null'], $definitions[$rootDefinitionKey]['properties']['unionType']['oneOf'][0]['type']);
        $this->assertSame(['integer', 'null'], $definitions[$rootDefinitionKey]['properties']['unionType']['oneOf'][1]['type']);

        $this->assertArrayHasKey('intersectType', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['intersectType']);
        $this->assertSame('object', $definitions[$rootDefinitionKey]['properties']['intersectType']['type']);
    }

    public function testBuildSchemaWithSerializerGroups(): void
    {
        $shortName = (new \ReflectionClass(OverriddenOperationDummy::class))->getShortName();
        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $operation = (new Put())->withName('put')->withNormalizationContext([
            'groups' => 'overridden_operation_dummy_put',
            AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES => false,
        ])->withShortName($shortName)->withValidationContext(['groups' => ['validation_groups_dummy_put']]);
        $resourceMetadataFactoryProphecy->create(OverriddenOperationDummy::class)
            ->willReturn(
                new ResourceMetadataCollection(OverriddenOperationDummy::class, [
                    (new ApiResource())->withOperations(new Operations(['put' => $operation])),
                ])
            );

        $serializerGroup = 'custom_operation_dummy';

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create(OverriddenOperationDummy::class, Argument::type('array'))->willReturn(new PropertyNameCollection(['alias', 'description', 'genderType']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create(OverriddenOperationDummy::class, 'alias', Argument::type('array'))->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withReadable(true)
                ->withSchema(['type' => 'string'])
        );
        $propertyMetadataFactoryProphecy->create(OverriddenOperationDummy::class, 'description', Argument::type('array'))->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withReadable(true)
                ->withSchema(['type' => 'string'])
        );
        $propertyMetadataFactoryProphecy->create(OverriddenOperationDummy::class, 'genderType', Argument::type('array'))->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::enum(GenderTypeEnum::class))
                ->withReadable(true)
                ->withDefault(GenderTypeEnum::MALE)
                ->withSchema(['type' => 'object'])
        );
        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->isResourceClass(OverriddenOperationDummy::class)->willReturn(true);
        $resourceClassResolverProphecy->isResourceClass(GenderTypeEnum::class)->willReturn(true);

        $definitionNameFactory = new DefinitionNameFactory();

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceMetadataFactoryProphecy->reveal(),
            propertyNameCollectionFactory: $propertyNameCollectionFactoryProphecy->reveal(),
            propertyMetadataFactory: $propertyMetadataFactoryProphecy->reveal(),
            resourceClassResolver: $resourceClassResolverProphecy->reveal(),
            definitionNameFactory: $definitionNameFactory,
        );
        $resultSchema = $schemaFactory->buildSchema(OverriddenOperationDummy::class, 'json', Schema::TYPE_OUTPUT, null, null, ['groups' => $serializerGroup, AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES => false]);

        $rootDefinitionKey = $resultSchema->getRootDefinitionKey();
        $definitions = $resultSchema->getDefinitions();

        $this->assertSame((new \ReflectionClass(OverriddenOperationDummy::class))->getShortName().'-'.$serializerGroup, $rootDefinitionKey);
        $this->assertTrue(isset($definitions[$rootDefinitionKey]));
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]);
        $this->assertSame('object', $definitions[$rootDefinitionKey]['type']);
        $this->assertFalse($definitions[$rootDefinitionKey]['additionalProperties']);
        $this->assertArrayHasKey('properties', $definitions[$rootDefinitionKey]);
        $this->assertArrayHasKey('alias', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['alias']);
        $this->assertSame('string', $definitions[$rootDefinitionKey]['properties']['alias']['type']);
        $this->assertArrayHasKey('description', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['description']);
        $this->assertSame('string', $definitions[$rootDefinitionKey]['properties']['description']['type']);
        $this->assertArrayHasKey('genderType', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['genderType']);
        $this->assertArrayNotHasKey('default', $definitions[$rootDefinitionKey]['properties']['genderType']);
        $this->assertArrayNotHasKey('example', $definitions[$rootDefinitionKey]['properties']['genderType']);
        $this->assertSame('object', $definitions[$rootDefinitionKey]['properties']['genderType']['type']);
    }

    public function testBuildSchemaWithSerializerAttributes(): void
    {
        $shortName = (new \ReflectionClass(ParentAttributeDummy::class))->getShortName();
        $childShortName = (new \ReflectionClass(ChildAttributeDummy::class))->getShortName();
        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $serializerAttributes = ['title', 'child' => ['name']];
        $operation = (new Get())->withName('get')->withNormalizationContext([
            'attributes' => $serializerAttributes,
            AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES => false,
        ])->withShortName($shortName);
        $resourceMetadataFactoryProphecy->create(ParentAttributeDummy::class)
            ->willReturn(
                new ResourceMetadataCollection(ParentAttributeDummy::class, [
                    (new ApiResource())->withOperations(new Operations(['get' => $operation])),
                ])
            );
        $childOperation = (new Get())->withName('get')->withShortName($childShortName);
        $resourceMetadataFactoryProphecy->create(ChildAttributeDummy::class)
            ->willReturn(
                new ResourceMetadataCollection(ChildAttributeDummy::class, [
                    (new ApiResource())->withOperations(new Operations(['get' => $childOperation])),
                ])
            );

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create(ParentAttributeDummy::class, Argument::type('array'))->willReturn(new PropertyNameCollection(['title', 'child']));
        $propertyNameCollectionFactoryProphecy->create(ChildAttributeDummy::class, Argument::type('array'))->willReturn(new PropertyNameCollection(['name']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create(ParentAttributeDummy::class, 'title', Argument::type('array'))->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withReadable(true)
                ->withSchema(['type' => 'string'])
        );
        $propertyMetadataFactoryProphecy->create(ParentAttributeDummy::class, 'child', Argument::type('array'))->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::object(ChildAttributeDummy::class))
                ->withReadable(true)
                ->withSchema(['type' => Schema::UNKNOWN_TYPE])
        );
        $propertyMetadataFactoryProphecy->create(ChildAttributeDummy::class, 'name', Argument::type('array'))->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withReadable(true)
                ->withSchema(['type' => 'string'])
        );
        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->isResourceClass(ParentAttributeDummy::class)->willReturn(true);
        $resourceClassResolverProphecy->isResourceClass(ChildAttributeDummy::class)->willReturn(true);

        $definitionNameFactory = new DefinitionNameFactory();

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceMetadataFactoryProphecy->reveal(),
            propertyNameCollectionFactory: $propertyNameCollectionFactoryProphecy->reveal(),
            propertyMetadataFactory: $propertyMetadataFactoryProphecy->reveal(),
            resourceClassResolver: $resourceClassResolverProphecy->reveal(),
            definitionNameFactory: $definitionNameFactory,
        );
        $resultSchema = $schemaFactory->buildSchema(ParentAttributeDummy::class, 'json', Schema::TYPE_OUTPUT, null, null, ['attributes' => $serializerAttributes, AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES => false]);

        $rootDefinitionKey = $resultSchema->getRootDefinitionKey();
        $definitions = $resultSchema->getDefinitions();

        $this->assertSame((new \ReflectionClass(ParentAttributeDummy::class))->getShortName().'-title_child.name', $rootDefinitionKey);
        $this->assertTrue(isset($definitions[$rootDefinitionKey]));
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]);
        $this->assertSame('object', $definitions[$rootDefinitionKey]['type']);
        $this->assertFalse($definitions[$rootDefinitionKey]['additionalProperties']);
        $this->assertArrayHasKey('properties', $definitions[$rootDefinitionKey]);
        $this->assertArrayHasKey('title', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['title']);
        $this->assertSame('string', $definitions[$rootDefinitionKey]['properties']['title']['type']);
        $this->assertArrayHasKey('child', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('$ref', $definitions[$rootDefinitionKey]['properties']['child']);
        $this->assertSame('#/definitions/ChildAttributeDummy-name', $definitions[$rootDefinitionKey]['properties']['child']['$ref']);

        $childDefinitionKey = 'ChildAttributeDummy-name';
        $this->assertTrue(isset($definitions[$childDefinitionKey]));
        $this->assertArrayHasKey('type', $definitions[$childDefinitionKey]);
        $this->assertSame('object', $definitions[$childDefinitionKey]['type']);
        $this->assertFalse($definitions[$childDefinitionKey]['additionalProperties']);
        $this->assertArrayHasKey('properties', $definitions[$childDefinitionKey]);
        $this->assertArrayHasKey('name', $definitions[$childDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$childDefinitionKey]['properties']['name']);
        $this->assertSame('string', $definitions[$childDefinitionKey]['properties']['name']['type']);
    }

    public function testBuildSchemaForAssociativeArray(): void
    {
        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create(NotAResource::class, Argument::cetera())->willReturn(new PropertyNameCollection(['foo', 'bar']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create(NotAResource::class, 'foo', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::list(Type::string()))
                ->withReadable(true)
                ->withSchema(['type' => 'array', 'items' => ['string', 'int']])
        );
        $propertyMetadataFactoryProphecy->create(NotAResource::class, 'bar', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::dict(Type::string()))
                ->withReadable(true)
                ->withSchema(['type' => 'object', 'additionalProperties' => 'string'])
        );

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->isResourceClass(NotAResource::class)->willReturn(false);

        $definitionNameFactory = new DefinitionNameFactory();

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceMetadataFactoryProphecy->reveal(),
            propertyNameCollectionFactory: $propertyNameCollectionFactoryProphecy->reveal(),
            propertyMetadataFactory: $propertyMetadataFactoryProphecy->reveal(),
            resourceClassResolver: $resourceClassResolverProphecy->reveal(),
            definitionNameFactory: $definitionNameFactory,
        );
        $resultSchema = $schemaFactory->buildSchema(NotAResource::class);

        $rootDefinitionKey = $resultSchema->getRootDefinitionKey();
        $definitions = $resultSchema->getDefinitions();

        $this->assertSame((new \ReflectionClass(NotAResource::class))->getShortName(), $rootDefinitionKey);
        $this->assertTrue(isset($definitions[$rootDefinitionKey]));
        $this->assertArrayHasKey('properties', $definitions[$rootDefinitionKey]);
        $this->assertArrayHasKey('foo', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['foo']);
        $this->assertArrayNotHasKey('additionalProperties', $definitions[$rootDefinitionKey]['properties']['foo']);
        $this->assertSame('array', $definitions[$rootDefinitionKey]['properties']['foo']['type']);
        $this->assertArrayHasKey('bar', $definitions[$rootDefinitionKey]['properties']);
        $this->assertArrayHasKey('type', $definitions[$rootDefinitionKey]['properties']['bar']);
        $this->assertArrayHasKey('additionalProperties', $definitions[$rootDefinitionKey]['properties']['bar']);
        $this->assertSame('object', $definitions[$rootDefinitionKey]['properties']['bar']['type']);
        $this->assertSame('string', $definitions[$rootDefinitionKey]['properties']['bar']['additionalProperties']);
    }

    public function testBuildSchemaDocumentsDiscriminatorMapSubtypes(): void
    {
        $schemaFactory = $this->createDiscriminatorSchemaFactory();
        $schema = $schemaFactory->buildSchema(DiscriminatedAnimal::class, 'json', Schema::TYPE_OUTPUT, null, new Schema(Schema::VERSION_OPENAPI));
        $definitions = $schema->getDefinitions();

        $base = $definitions['DiscriminatedAnimal'];
        $this->assertArrayNotHasKey('properties', $base);
        $this->assertSame([
            ['$ref' => '#/components/schemas/DiscriminatedCat'],
            ['$ref' => '#/components/schemas/DiscriminatedDog'],
        ], $base['oneOf']);
        $this->assertSame([
            'propertyName' => 'species',
            'mapping' => [
                'cat' => '#/components/schemas/DiscriminatedCat',
                'dog' => '#/components/schemas/DiscriminatedDog',
            ],
        ], $base['discriminator']);

        $cat = $definitions['DiscriminatedCat'];
        $this->assertSame(['lives', 'name', 'species'], array_keys($cat['properties']));
        $this->assertSame(['type' => 'string', 'enum' => ['cat']], $cat['properties']['species']);
        $this->assertSame(['species'], $cat['required']);
        $this->assertArrayNotHasKey('allOf', $cat);

        $dog = $definitions['DiscriminatedDog'];
        $this->assertSame(['goodBoy', 'name', 'species'], array_keys($dog['properties']));
        $this->assertSame(['type' => 'string', 'enum' => ['dog']], $dog['properties']['species']);
    }

    public function testBuildJsonSchemaDocumentsDiscriminatorMapSubtypesWithoutOpenApiDiscriminator(): void
    {
        $definitions = $this->createDiscriminatorSchemaFactory()->buildSchema(DiscriminatedAnimal::class)->getDefinitions();

        $this->assertSame([
            ['$ref' => '#/definitions/DiscriminatedCat'],
            ['$ref' => '#/definitions/DiscriminatedDog'],
        ], $definitions['DiscriminatedAnimal']['oneOf']);
        $this->assertArrayNotHasKey('discriminator', $definitions['DiscriminatedAnimal']);
        $this->assertSame(['type' => 'string', 'enum' => ['cat']], $definitions['DiscriminatedCat']['properties']['species']);
    }

    public function testBuildSchemaDocumentsClassDeclaredInItsOwnDiscriminatorMap(): void
    {
        $schemaFactory = $this->createDiscriminatorSchemaFactory();
        $schema = $schemaFactory->buildSchema(DiscriminatedGadget::class, 'json', Schema::TYPE_INPUT, null, new Schema(Schema::VERSION_OPENAPI), [AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES => false]);
        $definitions = $schema->getDefinitions();
        $rootDefinitionKey = $schema->getRootDefinitionKey();

        $base = $definitions[$rootDefinitionKey];
        $this->assertArrayNotHasKey('properties', $base);
        $this->assertArrayNotHasKey('additionalProperties', $base);
        $this->assertSame([
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'name' => ['type' => 'string'],
                'kind' => ['type' => 'string', 'enum' => ['gadget']],
            ],
            'required' => ['kind'],
        ], json_decode(json_encode($base['oneOf'][0]), true));
        $this->assertSame(['$ref' => '#/components/schemas/DiscriminatedPhone'], $base['oneOf'][1]);
        $this->assertSame('#/components/schemas/'.$rootDefinitionKey, $base['discriminator']['mapping']['gadget']);

        $phone = $definitions['DiscriminatedPhone'];
        $this->assertSame(['type' => 'string', 'enum' => ['phone']], $phone['properties']['kind']);
        $this->assertFalse($phone['additionalProperties']);
    }

    public function testBuildSchemaDoesNotRequireTheTypePropertyOfTheDefaultType(): void
    {
        $definitions = $this->createDiscriminatorSchemaFactory()->buildSchema(DiscriminatedVehicle::class, 'json', Schema::TYPE_INPUT)->getDefinitions();

        $this->assertSame(['type' => 'string', 'enum' => ['car']], $definitions['DiscriminatedCar']['properties']['vehicleType']);
        $this->assertArrayHasKey('wheels', $definitions['DiscriminatedCar']['properties']);
        $this->assertNotContains('vehicleType', $definitions['DiscriminatedCar']['required'] ?? []);
        $this->assertContains('vehicleType', $definitions['DiscriminatedBike']['required']);
    }

    public function testBuildSchemaNormalizesTheTypePropertyName(): void
    {
        $schema = $this->createDiscriminatorSchemaFactory(nameConverter: new CamelCaseToSnakeCaseNameConverter())->buildSchema(DiscriminatedVehicle::class, 'json', Schema::TYPE_INPUT, null, new Schema(Schema::VERSION_OPENAPI));
        $definitions = $schema->getDefinitions();

        $this->assertSame('vehicle_type', $definitions['DiscriminatedVehicle']['discriminator']['propertyName']);
        $this->assertArrayHasKey('vehicle_type', $definitions['DiscriminatedBike']['properties']);
        $this->assertContains('vehicle_type', $definitions['DiscriminatedBike']['required']);
    }

    public function testBuildSchemaWithoutClassDiscriminatorResolverIgnoresDiscriminatorMap(): void
    {
        $schemaFactory = $this->createDiscriminatorSchemaFactory(false);
        $definitions = $schemaFactory->buildSchema(DiscriminatedAnimal::class)->getDefinitions();

        $this->assertSame(['DiscriminatedAnimal'], array_keys($definitions->getArrayCopy()));
        $this->assertArrayNotHasKey('oneOf', $definitions['DiscriminatedAnimal']);
        $this->assertArrayNotHasKey('discriminator', $definitions['DiscriminatedAnimal']);
    }

    public function testBuildSchemaIgnoresDiscriminatorMapForResourceNotBeingAClass(): void
    {
        /** @var class-string $resourceClass */
        $resourceClass = 'DynamicFaq'; // @phpstan-ignore varTag.nativeType

        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection(['name']));
        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->method('create')->willReturn((new ApiProperty())->withNativeType(Type::string())->withReadable(true)->withWritable(true)->withSchema(['type' => 'string']));
        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(false);

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            resourceClassResolver: $resourceClassResolver,
            definitionNameFactory: new DefinitionNameFactory(),
            classDiscriminatorResolver: new ClassDiscriminatorFromClassMetadata(new ClassMetadataFactory(new AttributeLoader())),
        );

        $definitions = $schemaFactory->buildSchema($resourceClass)->getDefinitions();

        $this->assertArrayHasKey('name', $definitions['DynamicFaq']['properties']);
        $this->assertArrayNotHasKey('discriminator', $definitions['DynamicFaq']);
    }

    private function createDiscriminatorSchemaFactory(bool $withClassDiscriminatorResolver = true, ?NameConverterInterface $nameConverter = null): SchemaFactory
    {
        $propertyNames = [
            DiscriminatedAnimal::class => ['name'],
            DiscriminatedCat::class => ['lives', 'name'],
            DiscriminatedDog::class => ['goodBoy', 'name'],
            DiscriminatedGadget::class => ['name'],
            DiscriminatedPhone::class => ['name', 'number'],
            DiscriminatedVehicle::class => ['wheels'],
            DiscriminatedCar::class => ['wheels'],
            DiscriminatedBike::class => ['wheels'],
        ];
        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactory->method('create')->willReturnCallback(static fn (string $class): PropertyNameCollection => new PropertyNameCollection($propertyNames[$class]));

        $schemas = ['name' => [Type::string(), 'string'], 'lives' => [Type::int(), 'integer'], 'number' => [Type::string(), 'string'], 'goodBoy' => [Type::bool(), 'boolean'], 'wheels' => [Type::int(), 'integer']];
        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->method('create')->willReturnCallback(static fn (string $class, string $property): ApiProperty => (new ApiProperty())->withNativeType($schemas[$property][0])->withReadable(true)->withWritable(true)->withSchema(['type' => $schemas[$property][1]]));

        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(false);

        return new SchemaFactory(
            resourceMetadataFactory: $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            resourceClassResolver: $resourceClassResolver,
            nameConverter: $nameConverter,
            definitionNameFactory: new DefinitionNameFactory(),
            classDiscriminatorResolver: $withClassDiscriminatorResolver ? new ClassDiscriminatorFromClassMetadata(new ClassMetadataFactory(new AttributeLoader())) : null,
        );
    }

    public function testPartialUpdateRequiredPropertiesUseDistinctDefinitions(): void
    {
        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create(NotAResource::class)->willReturn(new ResourceMetadataCollection(NotAResource::class));

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create(NotAResource::class, Argument::cetera())->willReturn(new PropertyNameCollection(['foo']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create(NotAResource::class, 'foo', Argument::cetera())->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withReadable(true)
                ->withWritable(true)
                ->withRequired(true)
                ->withSchema(['type' => 'string'])
        );

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->isResourceClass(NotAResource::class)->willReturn(true);

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceMetadataFactoryProphecy->reveal(),
            propertyNameCollectionFactory: $propertyNameCollectionFactoryProphecy->reveal(),
            propertyMetadataFactory: $propertyMetadataFactoryProphecy->reveal(),
            resourceClassResolver: $resourceClassResolverProphecy->reveal(),
        );

        $postSchema = $schemaFactory->buildSchema(
            NotAResource::class,
            'jsonld',
            Schema::TYPE_INPUT,
            new Post(class: NotAResource::class, shortName: 'RequiredResource'),
        );
        $postDefinitionKey = $postSchema->getRootDefinitionKey();

        $partialPutSchema = new Schema(Schema::VERSION_OPENAPI);
        $partialPutSchema->setDefinitions($postSchema->getDefinitions());
        $partialPutSchema = $schemaFactory->buildSchema(
            NotAResource::class,
            'jsonld',
            Schema::TYPE_INPUT,
            new Put(class: NotAResource::class, shortName: 'RequiredResource', extraProperties: ['standard_put' => false]),
            $partialPutSchema,
        );
        $partialPutDefinitionKey = $partialPutSchema->getRootDefinitionKey();

        $standardPutSchema = $schemaFactory->buildSchema(
            NotAResource::class,
            'jsonld',
            Schema::TYPE_INPUT,
            new Put(class: NotAResource::class, shortName: 'RequiredResource'),
        );
        $standardPutDefinitionKey = $standardPutSchema->getRootDefinitionKey();

        self::assertSame('RequiredResource.jsonld', $postDefinitionKey);
        self::assertSame('RequiredResource.jsonld.partial', $partialPutDefinitionKey);
        self::assertSame('RequiredResource.jsonld', $standardPutDefinitionKey);
        self::assertNotSame($postDefinitionKey, $partialPutDefinitionKey);
        self::assertSame(['foo'], $postSchema->getDefinitions()[$postDefinitionKey]['required']);
        self::assertArrayNotHasKey('required', $partialPutSchema->getDefinitions()[$partialPutDefinitionKey]);
        self::assertSame(['foo'], $standardPutSchema->getDefinitions()[$standardPutDefinitionKey]['required']);

        $patchSchema = $schemaFactory->buildSchema(
            NotAResource::class,
            'json',
            Schema::TYPE_INPUT,
            new Patch(class: NotAResource::class, shortName: 'RequiredResource'),
        );

        self::assertSame('RequiredResource.jsonMergePatch', $patchSchema->getRootDefinitionKey());
        self::assertArrayNotHasKey('required', $patchSchema->getDefinitions()[$patchSchema->getRootDefinitionKey()]);
    }

    /**
     * @see https://github.com/api-platform/core/issues/8453
     */
    public function testBuildSchemaKeepsPropertyMetadataAlongsideASingleReference(): void
    {
        $properties = $this->buildPropertiesWithReference('child', (new ApiProperty())
            ->withNativeType(Type::object(GenericChild::class))
            ->withDescription('The child.')
            ->withSchema(['description' => 'The child.', 'type' => Schema::UNKNOWN_TYPE]));

        $this->assertSame([
            'description' => 'The child.',
            '$ref' => '#/definitions/GenericChild',
        ], $properties['child']->getArrayCopy());
    }

    /**
     * @see https://github.com/api-platform/core/issues/8453
     */
    public function testBuildSchemaKeepsPropertyMetadataAlongsideANullableReference(): void
    {
        $properties = $this->buildPropertiesWithReference('child', (new ApiProperty())
            ->withNativeType(Type::nullable(Type::object(GenericChild::class)))
            ->withDescription('The child.')
            ->withDefault('default_child')
            ->withExample('example_child')
            ->withSchema(['description' => 'The child.', 'default' => 'default_child', 'example' => 'example_child', 'type' => Schema::UNKNOWN_TYPE]));

        $this->assertSame([
            'description' => 'The child.',
            'default' => 'default_child',
            'example' => 'example_child',
            'anyOf' => [
                ['$ref' => '#/definitions/GenericChild'],
                ['type' => 'null'],
            ],
        ], $properties['child']->getArrayCopy());
    }

    /**
     * @see https://github.com/api-platform/core/issues/8453
     */
    public function testBuildSchemaKeepsPropertyMetadataAlongsideACollectionOfReferences(): void
    {
        $properties = $this->buildPropertiesWithReference('child', (new ApiProperty())
            ->withNativeType(Type::list(Type::object(GenericChild::class)))
            ->withDescription('The children.')
            ->withWritable(false)
            ->withSchema(['description' => 'The children.', 'readOnly' => true, 'maxItems' => 1, 'type' => 'array', 'items' => ['type' => Schema::UNKNOWN_TYPE]]));

        $this->assertSame([
            'description' => 'The children.',
            'readOnly' => true,
            'maxItems' => 1,
            'type' => 'array',
            'items' => ['$ref' => '#/definitions/GenericChild'],
        ], $properties['child']->getArrayCopy());
    }

    /**
     * An intersection carries its unresolved type in an allOf, which must not survive next to the references.
     *
     * @see https://github.com/api-platform/core/issues/8453
     */
    public function testBuildSchemaKeepsPropertyMetadataAlongsideAnIntersectionOfReferences(): void
    {
        $properties = $this->buildPropertiesWithReference('child', (new ApiProperty())
            ->withNativeType(Type::intersection(Type::object(GenericChild::class), Type::object(Serializable::class)))
            ->withDescription('The child.')
            ->withSchema(['description' => 'The child.', 'allOf' => [['type' => Schema::UNKNOWN_TYPE], ['type' => Schema::UNKNOWN_TYPE]]]));

        $this->assertSame([
            'description' => 'The child.',
            'allOf' => [
                ['$ref' => '#/definitions/GenericChild'],
                ['$ref' => '#/definitions/Serializable'],
            ],
        ], $properties['child']->getArrayCopy());
    }

    public function testBuildSchemaUsesAnyOfForAUnionOfReferences(): void
    {
        $properties = $this->buildPropertiesWithReference('child', (new ApiProperty())
            ->withNativeType(Type::union(Type::object(GenericChild::class), Type::object(Serializable::class)))
            ->withDescription('The child.')
            ->withSchema(['description' => 'The child.', 'anyOf' => [['type' => Schema::UNKNOWN_TYPE], ['type' => Schema::UNKNOWN_TYPE]]]));

        $this->assertSame([
            'description' => 'The child.',
            'anyOf' => [
                ['$ref' => '#/definitions/GenericChild'],
                ['$ref' => '#/definitions/Serializable'],
            ],
        ], $properties['child']->getArrayCopy());
    }

    /**
     * Builds the schema of a non-resource class holding a single property typed after another class.
     *
     * @return array<string, \ArrayObject<string, mixed>>
     */
    private function buildPropertiesWithReference(string $propertyName, ApiProperty $propertyMetadata): array
    {
        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactory->method('create')->willReturnCallback(
            static fn (string $class): PropertyNameCollection => new PropertyNameCollection(
                NotAResource::class === $class ? [$propertyName] : ['property'],
            ),
        );

        $childPropertyMetadata = (new ApiProperty())
            ->withNativeType(Type::string())
            ->withReadable(true)
            ->withSchema(['type' => 'string']);

        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->method('create')->willReturnCallback(
            static fn (string $class): ApiProperty => NotAResource::class === $class
                ? $propertyMetadata->withReadable(true)
                : $childPropertyMetadata,
        );

        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(false);

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            resourceClassResolver: $resourceClassResolver,
            definitionNameFactory: new DefinitionNameFactory(),
        );

        $schema = $schemaFactory->buildSchema(NotAResource::class);

        return $schema->getDefinitions()[$schema->getRootDefinitionKey()]['properties'];
    }
}
