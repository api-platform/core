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

namespace ApiPlatform\Tests\JsonLd\Serializer;

use ApiPlatform\JsonLd\ContextBuilderInterface;
use ApiPlatform\JsonLd\Serializer\ItemNormalizer;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Operation\Factory\OperationMetadataFactoryInterface;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Property\PropertyNameCollection;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ViewResolverFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Resource\ViewResolver;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\SinglePassOutput\SinglePassBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\SinglePassOutput\SinglePassBookOutput;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\Dummy;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * @author Kévin Dunglas <dunglas@gmail.com>
 */
class ItemNormalizerTest extends TestCase
{
    use ProphecyTrait;

    public function testNormalize(): void
    {
        $dummy = new Dummy();
        $dummy->setName('hello');

        $resourceMetadataCollectionFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactoryProphecy->create(Dummy::class)->willReturn(new ResourceMetadataCollection('Dummy', [
            (new ApiResource())
                ->withShortName('Dummy')
                ->withOperations(new Operations(['get' => (new Get())->withShortName('Dummy')])),
        ]));
        $propertyNameCollection = new PropertyNameCollection(['name']);
        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create(Dummy::class, Argument::any())->willReturn($propertyNameCollection);

        $propertyMetadata = (new ApiProperty())->withReadable(true);
        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create(Dummy::class, 'name', Argument::type('array'))->willReturn($propertyMetadata);

        $iriConverterProphecy = $this->prophesize(IriConverterInterface::class);
        $iriConverterProphecy->getIriFromResource($dummy, UrlGeneratorInterface::ABS_PATH, null, Argument::any())->willReturn('/dummies/1988');

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->getResourceClass($dummy, null)->willReturn(Dummy::class);
        $resourceClassResolverProphecy->getResourceClass(null, Dummy::class)->willReturn(Dummy::class);
        $resourceClassResolverProphecy->getResourceClass($dummy, Dummy::class)->willReturn(Dummy::class);
        $resourceClassResolverProphecy->getResourceClass(null, Dummy::class)->willReturn(Dummy::class);
        $resourceClassResolverProphecy->isResourceClass(Dummy::class)->willReturn(true);

        $serializerProphecy = $this->prophesize(SerializerInterface::class);
        $serializerProphecy->willImplement(NormalizerInterface::class);
        $serializerProphecy->normalize('hello', null, Argument::type('array'))->willReturn('hello');
        $contextBuilderProphecy = $this->prophesize(ContextBuilderInterface::class);
        $contextBuilderProphecy->getResourceContextUri(Dummy::class)->willReturn('/contexts/Dummy');

        $normalizer = new ItemNormalizer(
            $resourceMetadataCollectionFactoryProphecy->reveal(),
            $propertyNameCollectionFactoryProphecy->reveal(),
            $propertyMetadataFactoryProphecy->reveal(),
            $iriConverterProphecy->reveal(),
            $resourceClassResolverProphecy->reveal(),
            $contextBuilderProphecy->reveal(),
            null,
            null,
            null,
            []
        );
        $normalizer->setSerializer($serializerProphecy->reveal());

        $expected = [
            '@context' => '/contexts/Dummy',
            '@id' => '/dummies/1988',
            '@type' => 'Dummy',
            'name' => 'hello',
        ];
        $this->assertEquals($expected, $normalizer->normalize($dummy));
    }

    public function testCollectedOutputViewIsNormalizedInASinglePass(): void
    {
        $itemOperation = new Get(uriTemplate: '/single_pass_books/{id}', class: SinglePassBook::class, shortName: 'SinglePassBook', output: ['class' => SinglePassBookOutput::class, 'name' => 'SinglePassBookOutput'], name: 'single_pass_book_get');

        $resourceMetadataCollectionFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactory->method('create')->willReturnCallback(static fn (string $class): ResourceMetadataCollection => SinglePassBookOutput::class === $class
            ? new ResourceMetadataCollection($class, [
                (new ApiResource(class: $class, shortName: 'SinglePassBookOutput'))->withOperations(new Operations([
                    'single_pass_book_output_genid' => new NotExposed(class: $class, shortName: 'SinglePassBookOutput', uriTemplate: '/.well-known/genid/{id}', name: 'single_pass_book_output_genid'),
                ])),
            ], collected: true)
            : new ResourceMetadataCollection($class, [
                (new ApiResource(class: $class, shortName: 'SinglePassBook'))->withOperations(new Operations(['single_pass_book_get' => $itemOperation])),
            ]));

        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection(['id', 'title']));

        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->method('create')->willReturn((new ApiProperty())->withReadable(true));

        $iriConverter = $this->createMock(IriConverterInterface::class);
        $iriConverter->expects($this->once())->method('getIriFromResource')->willReturn('/single_pass_books/1');

        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(true);
        $resourceClassResolver->method('getResourceClass')->willReturnCallback(static fn (mixed $value, ?string $class = null): string => \is_object($value) ? $value::class : $class);

        $contextBuilder = $this->createStub(ContextBuilderInterface::class);
        $contextBuilder->method('getResourceContextUri')->willReturn('/contexts/SinglePassBook');

        $operationMetadataFactory = $this->createStub(OperationMetadataFactoryInterface::class);
        $operationMetadataFactory->method('create')->willReturn($itemOperation);

        $output = ['class' => SinglePassBookOutput::class, 'name' => 'SinglePassBookOutput'];
        $view = new Post(uriTemplate: '/single_pass_book_outputs', class: SinglePassBook::class, shortName: 'SinglePassBook', output: $output, itemUriTemplate: '/single_pass_books/{id}');

        $viewResolverFactory = $this->createStub(ViewResolverFactoryInterface::class);
        $viewResolverFactory->method('create')->willReturn(new ViewResolver([$itemOperation, $view]));

        $serializer = self::createStubForIntersectionOfInterfaces([SerializerInterface::class, NormalizerInterface::class]);
        $serializer->method('normalize')->willReturnArgument(0);

        $normalizer = new ItemNormalizer(
            $resourceMetadataCollectionFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $iriConverter,
            $resourceClassResolver,
            $contextBuilder,
            operationMetadataFactory: $operationMetadataFactory,
            viewResolverFactory: $viewResolverFactory,
        );
        $normalizer->setSerializer($serializer);

        $this->assertSame(
            ['@context' => '/contexts/SinglePassBook', '@id' => '/single_pass_books/1', '@type' => 'SinglePassBook', 'id' => 1, 'title' => 'Dune'],
            $normalizer->normalize(new SinglePassBookOutput(1, 'Dune'), ItemNormalizer::FORMAT, [
                'operation' => $view,
                'output' => $output,
                'resource_class' => SinglePassBook::class,
                'item_uri_template' => '/single_pass_books/{id}',
            ]),
        );
    }
}
