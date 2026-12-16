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

namespace ApiPlatform\Metadata\Tests\Property\Factory;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Property\Factory\BlankNodePropertyMetadataFactory;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Property\PropertyNameCollection;
use ApiPlatform\Metadata\Resource\Factory\LinkFactory;
use ApiPlatform\Metadata\Resource\Factory\NotExposedOperationResourceMetadataCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\Dummy;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\RelatedDummy;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\RelationChain\ChainHead;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\RelationChain\ChainMiddle;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\RelationChain\ChainTail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\TypeInfo\Type;

final class BlankNodePropertyMetadataFactoryTest extends TestCase
{
    public static function provideRelations(): iterable
    {
        yield 'blank node' => [new ApiProperty(nativeType: Type::nullable(Type::object(RelatedDummy::class))), true, new ApiProperty(nativeType: Type::nullable(Type::object(RelatedDummy::class)), readableLink: true, writableLink: true, genId: false)];
        yield 'collection of blank nodes' => [new ApiProperty(nativeType: Type::list(Type::object(RelatedDummy::class))), true, new ApiProperty(nativeType: Type::list(Type::object(RelatedDummy::class)), readableLink: true, writableLink: true, genId: false)];
        yield 'explicit values win' => [new ApiProperty(nativeType: Type::object(RelatedDummy::class), readableLink: false, genId: true), true, new ApiProperty(nativeType: Type::object(RelatedDummy::class), readableLink: false, writableLink: true, genId: true)];
        yield 'identified resource' => [new ApiProperty(nativeType: Type::object(RelatedDummy::class)), false, new ApiProperty(nativeType: Type::object(RelatedDummy::class))];
        yield 'scalar' => [new ApiProperty(nativeType: Type::string()), true, new ApiProperty(nativeType: Type::string())];
    }

    #[DataProvider('provideRelations')]
    public function testCreate(ApiProperty $decorated, bool $blankNode, ApiProperty $expected): void
    {
        $decoratedFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $decoratedFactory->method('create')->willReturn($decorated);

        $resourceMetadataCollectionFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactory->method('create')->willReturn($this->createResourceMetadataCollection($blankNode));

        $factory = new BlankNodePropertyMetadataFactory($decoratedFactory, $this->createResourceClassResolver(), static fn (): ResourceMetadataCollectionFactoryInterface => $resourceMetadataCollectionFactory);

        $this->assertEquals($expected, $factory->create(Dummy::class, 'related'));
    }

    public function testRelationCycleDoesNotRecurse(): void
    {
        $decoratedFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $decoratedFactory->method('create')->willReturn(new ApiProperty(nativeType: Type::object(RelatedDummy::class)));

        $resourceMetadataCollectionFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $factory = new BlankNodePropertyMetadataFactory($decoratedFactory, $this->createResourceClassResolver(), static fn (): ResourceMetadataCollectionFactoryInterface => $resourceMetadataCollectionFactory);
        $resourceMetadataCollectionFactory->expects($this->once())->method('create')->willReturnCallback(function () use ($factory): ResourceMetadataCollection {
            $this->assertNull($factory->create(Dummy::class, 'related')->getGenId());

            return $this->createResourceMetadataCollection(true);
        });

        $this->assertFalse($factory->create(Dummy::class, 'related')->getGenId());
    }

    public function testResourceBuildDoesNotResolveNestedBlankNodes(): void
    {
        $nextClasses = [ChainHead::class => ChainMiddle::class, ChainMiddle::class => ChainTail::class, ChainTail::class => ChainHead::class];

        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection(['next']));

        $decoratedFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $decoratedFactory->method('create')->willReturnCallback(static fn (string $resourceClass): ApiProperty => new ApiProperty(nativeType: Type::object($nextClasses[$resourceClass])));

        $resourceClassResolver = $this->createResourceClassResolver();

        $innerResourceFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $innerResourceFactory->method('create')->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => new ResourceMetadataCollection($resourceClass, [
            (new ApiResource(class: $resourceClass))->withOperations(new Operations(['collection' => new GetCollection(class: $resourceClass)])),
        ]));

        $probe = new class implements ResourceMetadataCollectionFactoryInterface {
            public ResourceMetadataCollectionFactoryInterface $decorated;
            public int $depth = 0;
            public int $maxDepth = 0;

            public function create(string $resourceClass): ResourceMetadataCollection
            {
                $this->maxDepth = max($this->maxDepth, ++$this->depth);
                try {
                    return $this->decorated->create($resourceClass);
                } finally {
                    --$this->depth;
                }
            }
        };

        $blankNodeFactory = new BlankNodePropertyMetadataFactory($decoratedFactory, $resourceClassResolver, static fn (): ResourceMetadataCollectionFactoryInterface => $probe);

        $probe->decorated = new NotExposedOperationResourceMetadataCollectionFactory(new LinkFactory($propertyNameCollectionFactory, $blankNodeFactory, $resourceClassResolver), $innerResourceFactory);

        $blankNodeFactory->create(ChainHead::class, 'next');

        $this->assertSame(1, $probe->maxDepth);
    }

    private function createResourceClassResolver(): ResourceClassResolverInterface
    {
        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(true);
        $resourceClassResolver->method('getResourceClass')->willReturnArgument(1);

        return $resourceClassResolver;
    }

    private function createResourceMetadataCollection(bool $blankNode): ResourceMetadataCollection
    {
        $operation = $blankNode ? (new NotExposed())->withUriTemplate(NotExposedOperationResourceMetadataCollectionFactory::$skolemUriTemplate) : new Get(uriTemplate: '/related_dummies/{id}');

        return new ResourceMetadataCollection(RelatedDummy::class, [(new ApiResource())->withOperations(new Operations(['item' => $operation]))]);
    }
}
