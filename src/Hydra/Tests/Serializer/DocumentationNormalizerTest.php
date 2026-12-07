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

namespace ApiPlatform\Hydra\Tests\Serializer;

use ApiPlatform\Documentation\Documentation;
use ApiPlatform\Hydra\Serializer\DocumentationNormalizer;
use ApiPlatform\Hydra\Tests\Fixtures\CustomConverter;
use ApiPlatform\JsonLd\ContextBuilder;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Property\PropertyNameCollection;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\SubtypeResolver;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorMapping;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorResolverInterface;
use Symfony\Component\TypeInfo\Type;

use const ApiPlatform\JsonLd\HYDRA_CONTEXT;

/**
 * @author Amrouche Hamza <hamza.simperfit@gmail.com>
 */
class DocumentationNormalizerTest extends TestCase
{
    use ProphecyTrait;

    #[IgnoreDeprecations]
    public function testNormalize(): void
    {
        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create('dummy')->shouldBeCalled()->willReturn(new ResourceMetadataCollection('dummy', [
            (new ApiResource())->withShortName('dummy')->withDescription('dummy')->withTypes(['#dummy'])->withOperations(new Operations([
                'get' => (new Get())->withHydraContext(['hydra:foo' => 'bar', 'hydra:title' => 'foobar'])->withTypes(['#dummy'])->withShortName('dummy'),
                'put' => (new Put())->withShortName('dummy'),
                'get_collection' => (new GetCollection())->withShortName('dummy'),
                'post' => (new Post())->withShortName('dummy'),
            ])),
            (new ApiResource())->withShortName('relatedDummy')->withOperations(new Operations(['get' => (new Get())->withTypes(['#relatedDummy'])->withShortName('relatedDummy')])),
        ]));
        $resourceMetadataFactoryProphecy->create('relatedDummy')->shouldBeCalled()->willReturn(new ResourceMetadataCollection('relatedDummy', [
            (new ApiResource())->withShortName('relatedDummy')->withOperations(new Operations(['get' => (new Get())->withShortName('relatedDummy')])),
        ]));

        $this->doTestNormalize($resourceMetadataFactoryProphecy->reveal());
    }

    private function doTestNormalize($resourceMetadataFactory = null): void
    {
        $title = 'Test Api';
        $desc = 'test ApiGerard';
        $version = '0.0.0';
        $documentation = new Documentation(new ResourceNameCollection(['dummy' => 'dummy']), $title, $desc, $version);

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create('dummy', [])->shouldBeCalled()->willReturn(new PropertyNameCollection(['name', 'description', 'nameConverted', 'relatedDummy', 'iri']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create('dummy', 'name', Argument::type('array'))->shouldBeCalled()->willReturn(
            (new ApiProperty())->withNativeType(Type::string())->withDescription('name')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true)
        );
        $propertyMetadataFactoryProphecy->create('dummy', 'description', Argument::type('array'))->shouldBeCalled()->willReturn(
            (new ApiProperty())->withNativeType(Type::string())->withDescription('description')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true)->withJsonldContext(['@type' => '@id'])
        );
        $propertyMetadataFactoryProphecy->create('dummy', 'nameConverted', Argument::type('array'))->shouldBeCalled()->willReturn(
            (new ApiProperty())->withNativeType(Type::string())->withDescription('name converted')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true)
        );
        $propertyMetadataFactoryProphecy->create('dummy', 'relatedDummy', Argument::type('array'))->shouldBeCalled()->willReturn((new ApiProperty())->withNativeType(Type::collection(Type::object('dummy'), Type::object('relatedDummy')))->withDescription('This is a name.')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true)); // @phpstan-ignore-line
        $propertyMetadataFactoryProphecy->create('dummy', 'iri', Argument::type('array'))->shouldBeCalled()->willReturn((new ApiProperty())->withIris(['https://schema.org/Dummy']));

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->getResourceClass(null, Argument::type('string'))->willReturnArgument(1);
        $resourceClassResolverProphecy->isResourceClass(Argument::type('string'))->willReturn(true);

        $urlGenerator = $this->prophesize(UrlGeneratorInterface::class);
        $urlGenerator->generate('api_entrypoint')->willReturn('/')->shouldBeCalledTimes(1);
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'])->willReturn('/doc')->shouldBeCalledTimes(1);

        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'], 0)->willReturn('/doc')->shouldBeCalledTimes(1);

        $documentationNormalizer = new DocumentationNormalizer(
            $resourceMetadataFactory,
            $propertyNameCollectionFactoryProphecy->reveal(),
            $propertyMetadataFactoryProphecy->reveal(),
            $resourceClassResolverProphecy->reveal(),
            $urlGenerator->reveal(),
            new CustomConverter()
        );

        $expected = [
            '@context' => [
                HYDRA_CONTEXT,
                [
                    '@vocab' => '/doc#',
                    'schema' => 'https://schema.org/',
                    'domain' => [
                        '@id' => 'rdfs:domain',
                        '@type' => '@id',
                    ],
                    'range' => [
                        '@id' => 'rdfs:range',
                        '@type' => '@id',
                    ],
                    'subClassOf' => [
                        '@id' => 'rdfs:subClassOf',
                        '@type' => '@id',
                    ],
                ],
            ],
            '@id' => '/doc',
            '@type' => 'hydra:ApiDocumentation',
            'hydra:title' => 'Test Api',
            'hydra:description' => 'test ApiGerard',
            'hydra:supportedClass' => [
                [
                    '@id' => '#dummy',
                    '@type' => 'hydra:Class',
                    'hydra:title' => 'dummy',
                    'hydra:description' => 'dummy',
                    'hydra:supportedProperty' => [
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#dummy/name',
                                '@type' => 'rdf:Property',
                                'label' => 'name',
                                'domain' => '#dummy',
                                'range' => 'xsd:string',
                            ],
                            'hydra:title' => 'name',
                            'hydra:required' => false,
                            'hydra:readable' => true,
                            'hydra:writeable' => true,
                            'hydra:description' => 'name',
                        ],
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#dummy/description',
                                '@type' => 'rdf:Property',
                                'label' => 'description',
                                'domain' => '#dummy',
                                'range' => '@id',
                            ],
                            'hydra:title' => 'description',
                            'hydra:required' => false,
                            'hydra:readable' => true,
                            'hydra:writeable' => true,
                            'hydra:description' => 'description',
                        ],
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#dummy/name_converted',
                                '@type' => 'rdf:Property',
                                'label' => 'name_converted',
                                'domain' => '#dummy',
                                'range' => 'xsd:string',
                            ],
                            'hydra:title' => 'name_converted',
                            'hydra:required' => false,
                            'hydra:readable' => true,
                            'hydra:writeable' => true,
                            'hydra:description' => 'name converted',
                        ],
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#dummy/relatedDummy',
                                '@type' => 'rdf:Property',
                                'label' => 'relatedDummy',
                                'domain' => '#dummy',
                                'range' => '#relatedDummy',
                            ],
                            'hydra:title' => 'relatedDummy',
                            'hydra:required' => false,
                            'hydra:readable' => true,
                            'hydra:writeable' => true,
                            'hydra:description' => 'This is a name.',
                        ],
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => 'https://schema.org/Dummy',
                                '@type' => 'rdf:Property',
                                'label' => 'iri',
                                'domain' => '#dummy',
                            ],
                            'hydra:title' => 'iri',
                            'hydra:required' => null,
                            'hydra:readable' => null,
                            'hydra:writeable' => false,
                        ],
                    ],

                    'hydra:supportedOperation' => [
                        [
                            '@type' => ['hydra:Operation', 'schema:FindAction'],
                            'hydra:method' => 'GET',
                            'hydra:title' => 'foobar',
                            'returns' => 'dummy',
                            'hydra:foo' => 'bar',
                            'hydra:description' => 'Retrieves a dummy resource.',
                        ],
                        [
                            '@type' => ['hydra:Operation', 'schema:ReplaceAction'],
                            'expects' => 'dummy',
                            'hydra:method' => 'PUT',
                            'hydra:title' => 'putdummy',
                            'hydra:description' => 'Replaces the dummy resource.',
                            'returns' => 'dummy',
                        ],
                    ],
                ],
                [
                    '@id' => '#relatedDummy',
                    '@type' => 'hydra:Class',
                    'hydra:title' => 'relatedDummy',
                    'hydra:supportedProperty' => [
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#relatedDummy/name',
                                '@type' => 'rdf:Property',
                                'label' => 'name',
                                'domain' => '#relatedDummy',
                                'range' => 'xsd:string',
                            ],
                            'hydra:title' => 'name',
                            'hydra:required' => false,
                            'hydra:readable' => true,
                            'hydra:writeable' => true,
                            'hydra:description' => 'name',
                        ],
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#relatedDummy/description',
                                '@type' => 'rdf:Property',
                                'label' => 'description',
                                'domain' => '#relatedDummy',
                                'range' => '@id',
                            ],
                            'hydra:title' => 'description',
                            'hydra:required' => false,
                            'hydra:readable' => true,
                            'hydra:writeable' => true,
                            'hydra:description' => 'description',
                        ],
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#relatedDummy/name_converted',
                                '@type' => 'rdf:Property',
                                'label' => 'name_converted',
                                'domain' => '#relatedDummy',
                                'range' => 'xsd:string',
                            ],
                            'hydra:title' => 'name_converted',
                            'hydra:required' => false,
                            'hydra:readable' => true,
                            'hydra:writeable' => true,
                            'hydra:description' => 'name converted',
                        ],
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#relatedDummy/relatedDummy',
                                '@type' => 'rdf:Property',
                                'label' => 'relatedDummy',
                                'domain' => '#relatedDummy',
                                'range' => '#relatedDummy',
                            ],
                            'hydra:title' => 'relatedDummy',
                            'hydra:required' => false,
                            'hydra:readable' => true,
                            'hydra:writeable' => true,
                            'hydra:description' => 'This is a name.',
                        ],
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => 'https://schema.org/Dummy',
                                '@type' => 'rdf:Property',
                                'label' => 'iri',
                                'domain' => '#relatedDummy',
                            ],
                            'hydra:title' => 'iri',
                            'hydra:required' => null,
                            'hydra:readable' => null,
                            'hydra:writeable' => false,
                        ],
                    ],
                    'hydra:supportedOperation' => [
                        [
                            '@type' => ['hydra:Operation', 'schema:FindAction'],
                            'hydra:method' => 'GET',
                            'hydra:title' => 'getrelatedDummy',
                            'hydra:description' => 'Retrieves a relatedDummy resource.',
                            'returns' => 'relatedDummy',
                        ],
                    ],
                ],
                [
                    '@id' => '#Entrypoint',
                    '@type' => 'hydra:Class',
                    'hydra:title' => 'Entrypoint',
                    'hydra:supportedProperty' => [
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#Entrypoint/dummy',
                                '@type' => 'hydra:Link',
                                'domain' => '#Entrypoint',
                                'owl:maxCardinality' => 1,
                                'range' => 'hydra:Collection',
                                'hydra:memberAssertion' => [
                                    'hydra:property' => ['@id' => 'rdf:type'],
                                    'hydra:object' => ['@id' => '#dummy'],
                                ],
                                'hydra:supportedOperation' => [
                                    [
                                        '@type' => ['hydra:Operation', 'schema:FindAction'],
                                        'hydra:method' => 'GET',
                                        'hydra:title' => 'getdummyCollection',
                                        'hydra:description' => 'Retrieves the collection of dummy resources.',
                                        'returns' => 'hydra:Collection',
                                    ],
                                    [
                                        '@type' => ['hydra:Operation', 'schema:CreateAction'],
                                        'expects' => 'dummy',
                                        'hydra:method' => 'POST',
                                        'hydra:title' => 'postdummy',
                                        'hydra:description' => 'Creates a dummy resource.',
                                        'returns' => 'dummy',
                                    ],
                                ],
                            ],
                            'hydra:title' => 'getdummyCollection',
                            'hydra:description' => 'The collection of dummy resources',
                            'hydra:readable' => true,
                            'hydra:writeable' => false,
                        ],
                    ],
                    'hydra:supportedOperation' => [
                        '@type' => 'hydra:Operation',
                        'hydra:method' => 'GET',
                        'hydra:title' => 'index',
                        'hydra:description' => 'The API Entrypoint.',
                        'hydra:returns' => 'Entrypoint',
                    ],
                ],
                [
                    '@id' => '#ConstraintViolationList',
                    '@type' => 'hydra:Class',
                    'hydra:title' => 'ConstraintViolationList',
                    'hydra:description' => 'A constraint violation List.',
                    'hydra:supportedProperty' => [
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#ConstraintViolationList/propertyPath',
                                '@type' => 'rdf:Property',
                                'rdfs:label' => 'propertyPath',
                                'domain' => '#ConstraintViolationList',
                                'range' => 'xsd:string',
                            ],
                            'hydra:title' => 'propertyPath',
                            'hydra:description' => 'The property path of the violation',
                            'hydra:readable' => true,
                            'hydra:writeable' => false,
                        ],
                        [
                            '@type' => 'hydra:SupportedProperty',
                            'hydra:property' => [
                                '@id' => '#ConstraintViolationList/message',
                                '@type' => 'rdf:Property',
                                'rdfs:label' => 'message',
                                'domain' => '#ConstraintViolationList',
                                'range' => 'xsd:string',
                            ],
                            'hydra:title' => 'message',
                            'hydra:description' => 'The message associated with the violation',
                            'hydra:readable' => true,
                            'hydra:writeable' => false,
                        ],
                    ],
                ],
            ],
            'hydra:entrypoint' => '/',
        ];

        $this->assertEquals($expected, $documentationNormalizer->normalize($documentation));
        $this->assertTrue($documentationNormalizer->supportsNormalization($documentation, 'jsonld'));
        $this->assertFalse($documentationNormalizer->supportsNormalization($documentation, 'hal'));
        $this->assertEmpty($documentationNormalizer->getSupportedTypes('json'));
        $this->assertSame([Documentation::class => true], $documentationNormalizer->getSupportedTypes($documentationNormalizer::FORMAT));
    }

    public function testNormalizeInputOutputClass(): void
    {
        $title = 'Test Api';
        $desc = 'test ApiGerard';
        $version = '0.0.0';
        $documentation = new Documentation(new ResourceNameCollection(['dummy' => 'dummy']), $title, $desc, $version);

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create('inputClass', Argument::type('array'))->shouldBeCalled()->willReturn(new PropertyNameCollection(['a', 'b']));
        $propertyNameCollectionFactoryProphecy->create('outputClass', Argument::type('array'))->shouldBeCalled()->willReturn(new PropertyNameCollection(['c', 'd']));
        $propertyNameCollectionFactoryProphecy->create('dummy', Argument::type('array'))->shouldBeCalled()->willReturn(new PropertyNameCollection([]));

        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create('dummy')->shouldBeCalled()->willReturn(new ResourceMetadataCollection('dummy', [
            (new ApiResource())->withShortName('dummy')->withDescription('dummy')->withTypes(['#dummy'])->withOperations(new Operations([
                'get' => (new Get())->withTypes(['#dummy'])->withShortName('dummy')->withInput(['class' => 'inputClass'])->withOutput(['class' => 'outputClass']),
                'put' => (new Put())->withShortName('dummy')->withInput(['class' => null])->withOutput(['class' => 'outputClass']),
                'get_collection' => (new GetCollection())->withShortName('dummy')->withInput(['class' => 'inputClass'])->withOutput(['class' => 'outputClass']),
                'post' => (new Post())->withShortName('dummy')->withOutput(['class' => null])->withInput(['class' => 'inputClass']),
            ])),
        ]));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create('inputClass', 'a', Argument::type('array'))->shouldBeCalled()->willReturn((new ApiProperty())->withNativeType(Type::string())->withDescription('a')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true));
        $propertyMetadataFactoryProphecy->create('inputClass', 'b', Argument::type('array'))->shouldBeCalled()->willReturn((new ApiProperty())->withNativeType(Type::string())->withDescription('b')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true));
        $propertyMetadataFactoryProphecy->create('outputClass', 'c', Argument::type('array'))->shouldBeCalled()->willReturn((new ApiProperty())->withNativeType(Type::string())->withDescription('c')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true));
        $propertyMetadataFactoryProphecy->create('outputClass', 'd', Argument::type('array'))->shouldBeCalled()->willReturn((new ApiProperty())->withNativeType(Type::string())->withDescription('d')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true));

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->getResourceClass(null, Argument::type('string'))->willReturnArgument(1);
        $resourceClassResolverProphecy->isResourceClass(Argument::type('string'))->willReturn(true);

        $urlGenerator = $this->prophesize(UrlGeneratorInterface::class);
        $urlGenerator->generate('api_entrypoint')->willReturn('/')->shouldBeCalledTimes(1);
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'])->willReturn('/doc')->shouldBeCalledTimes(1);
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'], 0)->willReturn('/doc')->shouldBeCalledTimes(1);

        $documentationNormalizer = new DocumentationNormalizer(
            $resourceMetadataFactoryProphecy->reveal(),
            $propertyNameCollectionFactoryProphecy->reveal(),
            $propertyMetadataFactoryProphecy->reveal(),
            $resourceClassResolverProphecy->reveal(),
            $urlGenerator->reveal()
        );

        $expected = [
            '@id' => '#dummy',
            '@type' => 'hydra:Class',
            'hydra:title' => 'dummy',
            'hydra:supportedProperty' => [
                [
                    '@type' => 'hydra:SupportedProperty',
                    'hydra:property' => [
                        '@id' => '#dummy/a',
                        '@type' => 'rdf:Property',
                        'label' => 'a',
                        'domain' => '#dummy',
                        'range' => 'xsd:string',
                    ],
                    'hydra:title' => 'a',
                    'hydra:required' => false,
                    'hydra:readable' => true,
                    'hydra:writeable' => true,
                    'hydra:description' => 'a',
                ],
                [
                    '@type' => 'hydra:SupportedProperty',
                    'hydra:property' => [
                        '@id' => '#dummy/b',
                        '@type' => 'rdf:Property',
                        'label' => 'b',
                        'domain' => '#dummy',
                        'range' => 'xsd:string',
                    ],
                    'hydra:title' => 'b',
                    'hydra:required' => false,
                    'hydra:readable' => true,
                    'hydra:writeable' => true,
                    'hydra:description' => 'b',
                ],
                [
                    '@type' => 'hydra:SupportedProperty',
                    'hydra:property' => [
                        '@id' => '#dummy/c',
                        '@type' => 'rdf:Property',
                        'label' => 'c',
                        'domain' => '#dummy',
                        'range' => 'xsd:string',
                    ],
                    'hydra:title' => 'c',
                    'hydra:required' => false,
                    'hydra:readable' => true,
                    'hydra:writeable' => true,
                    'hydra:description' => 'c',
                ],
                [
                    '@type' => 'hydra:SupportedProperty',
                    'hydra:property' => [
                        '@id' => '#dummy/d',
                        '@type' => 'rdf:Property',
                        'label' => 'd',
                        'domain' => '#dummy',
                        'range' => 'xsd:string',
                    ],
                    'hydra:title' => 'd',
                    'hydra:required' => false,
                    'hydra:readable' => true,
                    'hydra:writeable' => true,
                    'hydra:description' => 'd',
                ],
            ],
            'hydra:supportedOperation' => [
                [
                    '@type' => [
                        'hydra:Operation',
                        'schema:FindAction',
                    ],
                    'hydra:method' => 'GET',
                    'hydra:title' => 'getdummy',
                    'hydra:description' => 'Retrieves a dummy resource.',
                    'returns' => 'dummy',
                ],
                [
                    '@type' => [
                        'hydra:Operation',
                        'schema:ReplaceAction',
                    ],
                    'expects' => 'owl:Nothing',
                    'hydra:method' => 'PUT',
                    'hydra:title' => 'putdummy',
                    'hydra:description' => 'Replaces the dummy resource.',
                    'returns' => 'dummy',
                ],
            ],
            'hydra:description' => 'dummy',
        ];

        $doc = $documentationNormalizer->normalize($documentation);
        $this->assertEquals($expected, $doc['hydra:supportedClass'][0]);
    }

    public function testHasHydraContext(): void
    {
        $title = 'Test Api';
        $desc = 'test ApiGerard';
        $version = '0.0.0';
        $documentation = new Documentation(new ResourceNameCollection(['dummy' => 'dummy']), $title, $desc, $version);

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create('dummy', Argument::type('array'))->shouldBeCalled()->willReturn(new PropertyNameCollection(['name']));

        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create('dummy')->shouldBeCalled()->willReturn(new ResourceMetadataCollection('dummy', [
            (new ApiResource())->withShortName('dummy')->withDescription('dummy')->withTypes(['#dummy'])->withOperations(new Operations([
                'get' => (new Get())->withTypes(['#dummy'])->withShortName('dummy')->withInput(['class' => 'inputClass'])->withOutput(['class' => 'outputClass']),
            ])),
        ]));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create('dummy', 'name', Argument::type('array'))->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withDescription('b')
                ->withReadable(true)
                ->withWritable(true)
                ->withJsonldContext([
                    'hydra:property' => [
                        '@type' => 'https://schema.org/Enumeration',
                    ],
                ])
        );

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->getResourceClass(null, Argument::type('string'))->willReturnArgument(1);
        $resourceClassResolverProphecy->isResourceClass(Argument::type('string'))->willReturn(true);

        $urlGenerator = $this->prophesize(UrlGeneratorInterface::class);
        $urlGenerator->generate('api_entrypoint')->willReturn('/')->shouldBeCalledTimes(1);
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'])->willReturn('/doc')->shouldBeCalledTimes(1);
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'], 0)->willReturn('/doc')->shouldBeCalledTimes(1);

        $documentationNormalizer = new DocumentationNormalizer(
            $resourceMetadataFactoryProphecy->reveal(),
            $propertyNameCollectionFactoryProphecy->reveal(),
            $propertyMetadataFactoryProphecy->reveal(),
            $resourceClassResolverProphecy->reveal(),
            $urlGenerator->reveal()
        );

        $this->assertEquals([
            '@id' => '#dummy/name',
            '@type' => 'https://schema.org/Enumeration',
            'label' => 'name',
            'domain' => '#dummy',
            'range' => 'xsd:string',
        ], $documentationNormalizer->normalize($documentation)['hydra:supportedClass'][0]['hydra:supportedProperty'][0]['hydra:property']);
    }

    public function testNormalizeWithoutPrefix(): void
    {
        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create('dummy')->shouldBeCalled()->willReturn(new ResourceMetadataCollection('dummy', [
            (new ApiResource())->withShortName('dummy')->withDescription('dummy')->withTypes(['#dummy'])->withOperations(new Operations([
                'get' => (new Get())->withHydraContext(['foo' => 'bar', 'title' => 'foobar'])->withTypes(['#dummy'])->withShortName('dummy'),
                'put' => (new Put())->withShortName('dummy'),
                'get_collection' => (new GetCollection())->withShortName('dummy'),
                'post' => (new Post())->withShortName('dummy'),
            ])),
            (new ApiResource())->withShortName('relatedDummy')->withOperations(new Operations(['get' => (new Get())->withTypes(['#relatedDummy'])->withShortName('relatedDummy')])),
        ]));
        $resourceMetadataFactoryProphecy->create('relatedDummy')->shouldBeCalled()->willReturn(new ResourceMetadataCollection('relatedDummy', [
            (new ApiResource())->withShortName('relatedDummy')->withOperations(new Operations(['get' => (new Get())->withShortName('relatedDummy')])),
        ]));

        $title = 'Test Api';
        $desc = 'test ApiGerard';
        $version = '0.0.0';
        $documentation = new Documentation(new ResourceNameCollection(['dummy' => 'dummy']), $title, $desc, $version);

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create('dummy', [])->shouldBeCalled()->willReturn(new PropertyNameCollection(['name', 'description', 'nameConverted', 'relatedDummy', 'iri']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create('dummy', 'name', Argument::type('array'))->shouldBeCalled()->willReturn(
            (new ApiProperty())->withNativeType(Type::string())->withDescription('name')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true)
        );
        $propertyMetadataFactoryProphecy->create('dummy', 'description', Argument::type('array'))->shouldBeCalled()->willReturn(
            (new ApiProperty())->withNativeType(Type::string())->withDescription('description')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true)->withJsonldContext(['@type' => '@id'])
        );
        $propertyMetadataFactoryProphecy->create('dummy', 'nameConverted', Argument::type('array'))->shouldBeCalled()->willReturn(
            (new ApiProperty())->withNativeType(Type::string())->withDescription('name converted')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true)
        );
        $propertyMetadataFactoryProphecy->create('dummy', 'relatedDummy', Argument::type('array'))->shouldBeCalled()->willReturn((new ApiProperty())->withNativeType(Type::collection(Type::object('dummy'), Type::object('relatedDummy')))->withDescription('This is a name.')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true)); // @phpstan-ignore-line
        $propertyMetadataFactoryProphecy->create('dummy', 'iri', Argument::type('array'))->shouldBeCalled()->willReturn((new ApiProperty())->withIris(['https://schema.org/Dummy']));

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->getResourceClass(null, Argument::type('string'))->willReturnArgument(1);
        $resourceClassResolverProphecy->isResourceClass(Argument::type('string'))->willReturn(true);

        $urlGenerator = $this->prophesize(UrlGeneratorInterface::class);
        $urlGenerator->generate('api_entrypoint')->willReturn('/')->shouldBeCalledTimes(1);
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'])->willReturn('/doc')->shouldBeCalledTimes(1);

        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'], 0)->willReturn('/doc')->shouldBeCalledTimes(1);

        $documentationNormalizer = new DocumentationNormalizer(
            $resourceMetadataFactoryProphecy->reveal(),
            $propertyNameCollectionFactoryProphecy->reveal(),
            $propertyMetadataFactoryProphecy->reveal(),
            $resourceClassResolverProphecy->reveal(),
            $urlGenerator->reveal(),
            new CustomConverter()
        );

        $expected = [
            '@context' => [
                HYDRA_CONTEXT,
                [
                    '@vocab' => '/doc#',
                    'schema' => 'https://schema.org/',
                    'domain' => [
                        '@id' => 'rdfs:domain',
                        '@type' => '@id',
                    ],
                    'range' => [
                        '@id' => 'rdfs:range',
                        '@type' => '@id',
                    ],
                    'subClassOf' => [
                        '@id' => 'rdfs:subClassOf',
                        '@type' => '@id',
                    ],
                ],
            ],
            '@id' => '/doc',
            '@type' => 'ApiDocumentation',
            'title' => 'Test Api',
            'description' => 'test ApiGerard',
            'supportedClass' => [
                [
                    '@id' => '#dummy',
                    '@type' => 'Class',
                    'title' => 'dummy',
                    'description' => 'dummy',
                    'supportedProperty' => [
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#dummy/name',
                                '@type' => 'rdf:Property',
                                'label' => 'name',
                                'domain' => '#dummy',
                                'range' => 'xsd:string',
                            ],
                            'title' => 'name',
                            'required' => false,
                            'readable' => true,
                            'writeable' => true,
                            'description' => 'name',
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#dummy/description',
                                '@type' => 'rdf:Property',
                                'label' => 'description',
                                'domain' => '#dummy',
                                'range' => '@id',
                            ],
                            'title' => 'description',
                            'required' => false,
                            'readable' => true,
                            'writeable' => true,
                            'description' => 'description',
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#dummy/name_converted',
                                '@type' => 'rdf:Property',
                                'label' => 'name_converted',
                                'domain' => '#dummy',
                                'range' => 'xsd:string',
                            ],
                            'title' => 'name_converted',
                            'required' => false,
                            'readable' => true,
                            'writeable' => true,
                            'description' => 'name converted',
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#dummy/relatedDummy',
                                '@type' => 'rdf:Property',
                                'label' => 'relatedDummy',
                                'domain' => '#dummy',
                                'range' => '#relatedDummy',
                            ],
                            'title' => 'relatedDummy',
                            'required' => false,
                            'readable' => true,
                            'writeable' => true,
                            'description' => 'This is a name.',
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => 'https://schema.org/Dummy',
                                '@type' => 'rdf:Property',
                                'label' => 'iri',
                                'domain' => '#dummy',
                            ],
                            'title' => 'iri',
                            'required' => null,
                            'readable' => null,
                            'writeable' => false,
                        ],
                    ],

                    'supportedOperation' => [
                        [
                            '@type' => ['Operation', 'schema:FindAction'],
                            'method' => 'GET',
                            'title' => 'foobar',
                            'returns' => 'dummy',
                            'foo' => 'bar',
                            'description' => 'Retrieves a dummy resource.',
                        ],
                        [
                            '@type' => ['Operation', 'schema:ReplaceAction'],
                            'expects' => 'dummy',
                            'method' => 'PUT',
                            'title' => 'putdummy',
                            'description' => 'Replaces the dummy resource.',
                            'returns' => 'dummy',
                        ],
                    ],
                ],
                [
                    '@id' => '#relatedDummy',
                    '@type' => 'Class',
                    'title' => 'relatedDummy',
                    'supportedProperty' => [
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#relatedDummy/name',
                                '@type' => 'rdf:Property',
                                'label' => 'name',
                                'domain' => '#relatedDummy',
                                'range' => 'xsd:string',
                            ],
                            'title' => 'name',
                            'required' => false,
                            'readable' => true,
                            'writeable' => true,
                            'description' => 'name',
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#relatedDummy/description',
                                '@type' => 'rdf:Property',
                                'label' => 'description',
                                'domain' => '#relatedDummy',
                                'range' => '@id',
                            ],
                            'title' => 'description',
                            'required' => false,
                            'readable' => true,
                            'writeable' => true,
                            'description' => 'description',
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#relatedDummy/name_converted',
                                '@type' => 'rdf:Property',
                                'label' => 'name_converted',
                                'domain' => '#relatedDummy',
                                'range' => 'xsd:string',
                            ],
                            'title' => 'name_converted',
                            'required' => false,
                            'readable' => true,
                            'writeable' => true,
                            'description' => 'name converted',
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#relatedDummy/relatedDummy',
                                '@type' => 'rdf:Property',
                                'label' => 'relatedDummy',
                                'domain' => '#relatedDummy',
                                'range' => '#relatedDummy',
                            ],
                            'title' => 'relatedDummy',
                            'required' => false,
                            'readable' => true,
                            'writeable' => true,
                            'description' => 'This is a name.',
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => 'https://schema.org/Dummy',
                                '@type' => 'rdf:Property',
                                'label' => 'iri',
                                'domain' => '#relatedDummy',
                            ],
                            'title' => 'iri',
                            'required' => null,
                            'readable' => null,
                            'writeable' => false,
                        ],
                    ],
                    'supportedOperation' => [
                        [
                            '@type' => ['Operation', 'schema:FindAction'],
                            'method' => 'GET',
                            'title' => 'getrelatedDummy',
                            'description' => 'Retrieves a relatedDummy resource.',
                            'returns' => 'relatedDummy',
                        ],
                    ],
                ],
                [
                    '@id' => '#Entrypoint',
                    '@type' => 'Class',
                    'title' => 'Entrypoint',
                    'supportedProperty' => [
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#Entrypoint/dummy',
                                '@type' => 'Link',
                                'domain' => '#Entrypoint',
                                'owl:maxCardinality' => 1,
                                'range' => 'hydra:Collection',
                                'memberAssertion' => [
                                    'property' => ['@id' => 'rdf:type'],
                                    'object' => ['@id' => '#dummy'],
                                ],
                                'supportedOperation' => [
                                    [
                                        '@type' => ['Operation', 'schema:FindAction'],
                                        'method' => 'GET',
                                        'title' => 'getdummyCollection',
                                        'description' => 'Retrieves the collection of dummy resources.',
                                        'returns' => 'Collection',
                                    ],
                                    [
                                        '@type' => ['Operation', 'schema:CreateAction'],
                                        'expects' => 'dummy',
                                        'method' => 'POST',
                                        'title' => 'postdummy',
                                        'description' => 'Creates a dummy resource.',
                                        'returns' => 'dummy',
                                    ],
                                ],
                            ],
                            'title' => 'getdummyCollection',
                            'description' => 'The collection of dummy resources',
                            'readable' => true,
                            'writeable' => false,
                        ],
                    ],
                    'supportedOperation' => [
                        '@type' => 'Operation',
                        'method' => 'GET',
                        'title' => 'index',
                        'description' => 'The API Entrypoint.',
                        'returns' => 'Entrypoint',
                    ],
                ],
                [
                    '@id' => '#ConstraintViolationList',
                    '@type' => 'Class',
                    'title' => 'ConstraintViolationList',
                    'description' => 'A constraint violation List.',
                    'supportedProperty' => [
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#ConstraintViolationList/propertyPath',
                                '@type' => 'rdf:Property',
                                'rdfs:label' => 'propertyPath',
                                'domain' => '#ConstraintViolationList',
                                'range' => 'xsd:string',
                            ],
                            'title' => 'propertyPath',
                            'description' => 'The property path of the violation',
                            'readable' => true,
                            'writeable' => false,
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#ConstraintViolationList/message',
                                '@type' => 'rdf:Property',
                                'rdfs:label' => 'message',
                                'domain' => '#ConstraintViolationList',
                                'range' => 'xsd:string',
                            ],
                            'title' => 'message',
                            'description' => 'The message associated with the violation',
                            'readable' => true,
                            'writeable' => false,
                        ],
                    ],
                ],
            ],
            'entrypoint' => '/',
        ];

        $this->assertEquals($expected, $documentationNormalizer->normalize($documentation, null, [ContextBuilder::HYDRA_CONTEXT_HAS_PREFIX => false]));
    }

    public function testNormalizeSubClassOfWithSchemaOrgTypes(): void
    {
        $title = 'Test Api';
        $desc = 'test ApiGerard';
        $version = '0.0.0';
        $documentation = new Documentation(new ResourceNameCollection(['dummy' => 'dummy']), $title, $desc, $version);

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create('dummy', Argument::any())->willReturn(new PropertyNameCollection([]));

        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create('dummy')->willReturn(new ResourceMetadataCollection('dummy', [
            (new ApiResource())->withShortName('AdminBook')->withTypes(['https://schema.org/Book'])->withOperations(new Operations([
                'get' => (new Get())->withShortName('AdminBook'),
            ])),
            (new ApiResource())->withShortName('Book')->withTypes(['https://schema.org/Book'])->withOperations(new Operations([
                'get' => (new Get())->withShortName('Book'),
                'get_collection' => (new GetCollection())->withShortName('Book'),
            ])),
        ]));

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->getResourceClass(null, Argument::type('string'))->willReturnArgument(1);
        $resourceClassResolverProphecy->isResourceClass(Argument::type('string'))->willReturn(true);

        $urlGenerator = $this->prophesize(UrlGeneratorInterface::class);
        $urlGenerator->generate('api_entrypoint')->willReturn('/');
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'])->willReturn('/doc');
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'], 0)->willReturn('/doc');

        $documentationNormalizer = new DocumentationNormalizer(
            $resourceMetadataFactoryProphecy->reveal(),
            $propertyNameCollectionFactoryProphecy->reveal(),
            $this->prophesize(PropertyMetadataFactoryInterface::class)->reveal(),
            $resourceClassResolverProphecy->reveal(),
            $urlGenerator->reveal()
        );

        $doc = $documentationNormalizer->normalize($documentation);

        // Both classes should have unique @id based on shortName
        $adminClass = $doc['hydra:supportedClass'][0];
        $bookClass = $doc['hydra:supportedClass'][1];

        $this->assertSame('#AdminBook', $adminClass['@id']);
        $this->assertSame('AdminBook', $adminClass['hydra:title']);
        $this->assertSame('https://schema.org/Book', $adminClass['subClassOf']);

        $this->assertSame('#Book', $bookClass['@id']);
        $this->assertSame('Book', $bookClass['hydra:title']);
        $this->assertSame('https://schema.org/Book', $bookClass['subClassOf']);
    }

    public function testNormalizeSubClassOfWithMultipleTypes(): void
    {
        $title = 'Test Api';
        $desc = 'test';
        $version = '0.0.0';
        $documentation = new Documentation(new ResourceNameCollection(['dummy' => 'dummy']), $title, $desc, $version);

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create('dummy', Argument::any())->willReturn(new PropertyNameCollection([]));

        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create('dummy')->willReturn(new ResourceMetadataCollection('dummy', [
            (new ApiResource())->withShortName('Product')->withTypes(['https://schema.org/Product', 'https://schema.org/Offer'])->withOperations(new Operations([
                'get' => (new Get())->withShortName('Product'),
            ])),
        ]));

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->getResourceClass(null, Argument::type('string'))->willReturnArgument(1);
        $urlGenerator = $this->prophesize(UrlGeneratorInterface::class);
        $urlGenerator->generate('api_entrypoint')->willReturn('/');
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'])->willReturn('/doc');
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'], 0)->willReturn('/doc');

        $documentationNormalizer = new DocumentationNormalizer(
            $resourceMetadataFactoryProphecy->reveal(),
            $propertyNameCollectionFactoryProphecy->reveal(),
            $this->prophesize(PropertyMetadataFactoryInterface::class)->reveal(),
            $resourceClassResolverProphecy->reveal(),
            $urlGenerator->reveal()
        );

        $doc = $documentationNormalizer->normalize($documentation);
        $class = $doc['hydra:supportedClass'][0];

        $this->assertSame('#Product', $class['@id']);
        // Multiple types should be an array
        $this->assertSame(['https://schema.org/Product', 'https://schema.org/Offer'], $class['subClassOf']);
    }

    public function testNormalizeSubresourceCollectionIsLinkedFromParentPropertyUriTemplate(): void
    {
        $classes = $this->normalizeBookReviewsDocumentation(
            (new ApiProperty())->withNativeType(Type::collection(Type::object('Book'), Type::object('Review')))->withUriTemplate('/books/{bookId}/reviews{._format}')->withReadable(true)->withWritable(false)->withReadableLink(false), // @phpstan-ignore-line
            ['Review' => self::bookReviewsOperations()],
        );

        $this->assertSame(['#Entrypoint/book'], $this->entrypointPropertyIds($classes));

        $reviews = $classes['#Book']['hydra:supportedProperty'][0]['hydra:property'];
        $this->assertSame('#Book/reviews', $reviews['@id']);
        $this->assertSame('hydra:Link', $reviews['@type']);
        $this->assertEquals([
            [
                '@type' => ['hydra:Operation', 'schema:FindAction'],
                'hydra:method' => 'GET',
                'hydra:title' => 'getReviewCollection',
                'hydra:description' => 'Retrieves the collection of Review resources.',
                'returns' => 'hydra:Collection',
            ],
            [
                '@type' => ['hydra:Operation', 'schema:CreateAction'],
                'expects' => 'Review',
                'hydra:method' => 'POST',
                'hydra:title' => 'postReview',
                'hydra:description' => 'Creates a Review resource.',
                'returns' => 'Review',
            ],
        ], $reviews['hydra:supportedOperation']);
    }

    public function testNormalizeSubresourceCollectionStaysInEntrypointWithoutPropertyUriTemplate(): void
    {
        $classes = $this->normalizeBookReviewsDocumentation(
            (new ApiProperty())->withNativeType(Type::collection(Type::object('Book'), Type::object('Review')))->withReadable(true)->withWritable(false)->withReadableLink(false), // @phpstan-ignore-line
            ['Review' => self::bookReviewsOperations()],
        );

        $this->assertSame(['#Entrypoint/book', '#Entrypoint/review'], $this->entrypointPropertyIds($classes));
        $this->assertArrayNotHasKey('hydra:supportedOperation', $classes['#Book']['hydra:supportedProperty'][0]['hydra:property']);
    }

    public function testNormalizeTopLevelCollectionLinkedFromPropertyStaysInEntrypoint(): void
    {
        $classes = $this->normalizeBookReviewsDocumentation(
            (new ApiProperty())->withNativeType(Type::collection(Type::object('Book'), Type::object('Review')))->withUriTemplate('/reviews{._format}')->withReadable(true)->withWritable(false)->withReadableLink(false), // @phpstan-ignore-line
            ['Review' => [
                'get' => (new Get())->withShortName('Review'),
                'get_collection' => (new GetCollection(uriTemplate: '/reviews{._format}'))->withShortName('Review'),
            ]],
        );

        $this->assertSame(['#Entrypoint/book', '#Entrypoint/review'], $this->entrypointPropertyIds($classes));
        $this->assertSame(['GET'], array_column($classes['#Entrypoint']['hydra:supportedProperty'][1]['hydra:property']['hydra:supportedOperation'], 'hydra:method'));
        $this->assertSame(['GET'], array_column($classes['#Book']['hydra:supportedProperty'][0]['hydra:property']['hydra:supportedOperation'], 'hydra:method'));
    }

    public function testNormalizeSubresourceOperationOfAnotherResourceStaysInEntrypoint(): void
    {
        $classes = $this->normalizeBookReviewsDocumentation(
            (new ApiProperty())->withNativeType(Type::collection(Type::object('Book'), Type::object('Review')))->withUriTemplate('/books/{bookId}/reviews{._format}')->withReadable(true)->withWritable(false)->withReadableLink(false), // @phpstan-ignore-line
            [
                'Review' => [
                    'get' => (new Get())->withShortName('Review'),
                    'get_collection' => (new GetCollection(uriTemplate: '/books/{bookId}/reviews{._format}', uriVariables: ['bookId' => new Link(fromClass: 'Book', toProperty: 'book')]))->withShortName('Review'),
                ],
                'ReviewInput' => [
                    'post' => (new Post(uriTemplate: '/books/{bookId}/reviews{._format}', uriVariables: ['bookId' => new Link(fromClass: 'Book', toProperty: 'book')]))->withShortName('ReviewInput'),
                ],
            ],
        );

        $this->assertSame(['#Entrypoint/book', '#Entrypoint/reviewInput'], $this->entrypointPropertyIds($classes));
        $this->assertSame(['GET'], array_column($classes['#Book']['hydra:supportedProperty'][0]['hydra:property']['hydra:supportedOperation'], 'hydra:method'));
    }

    public function testNormalizeUnreadablePropertyUriTemplateIsNotLinked(): void
    {
        $classes = $this->normalizeBookReviewsDocumentation(
            (new ApiProperty())->withNativeType(Type::collection(Type::object('Book'), Type::object('Review')))->withUriTemplate('/books/{bookId}/reviews{._format}')->withReadable(false)->withWritable(true)->withReadableLink(false), // @phpstan-ignore-line
            ['Review' => self::bookReviewsOperations()],
        );

        $this->assertSame(['#Entrypoint/book', '#Entrypoint/review'], $this->entrypointPropertyIds($classes));
        $this->assertArrayNotHasKey('hydra:supportedOperation', $classes['#Book']['hydra:supportedProperty'][0]['hydra:property']);
    }

    public function testNormalizePropertyUriTemplateKeepsJsonldContextType(): void
    {
        $classes = $this->normalizeBookReviewsDocumentation(
            (new ApiProperty())->withNativeType(Type::collection(Type::object('Book'), Type::object('Review')))->withUriTemplate('/books/{bookId}/reviews{._format}')->withJsonldContext(['hydra:property' => ['@type' => 'rdf:Property']])->withReadable(true)->withWritable(false)->withReadableLink(false), // @phpstan-ignore-line
            ['Review' => self::bookReviewsOperations()],
        );

        $reviews = $classes['#Book']['hydra:supportedProperty'][0]['hydra:property'];
        $this->assertSame('rdf:Property', $reviews['@type']);
        $this->assertSame(['GET', 'POST'], array_column($reviews['hydra:supportedOperation'], 'hydra:method'));
    }

    /**
     * @return array<string, Operation>
     */
    private static function bookReviewsOperations(): array
    {
        return [
            'get' => (new Get())->withShortName('Review'),
            'get_collection' => (new GetCollection(uriTemplate: '/books/{bookId}/reviews{._format}', uriVariables: ['bookId' => new Link(fromClass: 'Book', toProperty: 'book')]))->withShortName('Review'),
            'post' => (new Post(uriTemplate: '/books/{bookId}/reviews{._format}', uriVariables: ['bookId' => new Link(fromClass: 'Book', toProperty: 'book')]))->withShortName('Review'),
        ];
    }

    /**
     * @param array<string, array<string, Operation>> $resources
     *
     * @return array<string, array<string, mixed>>
     */
    private function normalizeBookReviewsDocumentation(ApiProperty $reviews, array $resources): array
    {
        $resourceNames = ['Book' => 'Book'] + array_combine(array_keys($resources), array_keys($resources));
        $documentation = new Documentation(new ResourceNameCollection($resourceNames), 'Test Api', 'test', '0.0.0');

        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create('Book')->willReturn(new ResourceMetadataCollection('Book', [
            (new ApiResource())->withShortName('Book')->withOperations(new Operations([
                'get_collection' => (new GetCollection())->withShortName('Book'),
            ])),
        ]));

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create('Book', [])->willReturn(new PropertyNameCollection(['reviews']));

        foreach ($resources as $shortName => $operations) {
            $resourceMetadataFactoryProphecy->create($shortName)->willReturn(new ResourceMetadataCollection($shortName, [
                (new ApiResource())->withShortName($shortName)->withOperations(new Operations($operations)),
            ]));
            $propertyNameCollectionFactoryProphecy->create($shortName, [])->willReturn(new PropertyNameCollection([]));
        }

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create('Book', 'reviews', Argument::type('array'))->willReturn($reviews);

        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->getResourceClass(null, Argument::type('string'))->willReturnArgument(1);
        $resourceClassResolverProphecy->isResourceClass(Argument::type('string'))->willReturn(true);

        $urlGenerator = $this->prophesize(UrlGeneratorInterface::class);
        $urlGenerator->generate('api_entrypoint')->willReturn('/');
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'])->willReturn('/doc');
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'], 0)->willReturn('/doc');

        $documentationNormalizer = new DocumentationNormalizer(
            $resourceMetadataFactoryProphecy->reveal(),
            $propertyNameCollectionFactoryProphecy->reveal(),
            $propertyMetadataFactoryProphecy->reveal(),
            $resourceClassResolverProphecy->reveal(),
            $urlGenerator->reveal(),
        );

        $classes = [];
        foreach ($documentationNormalizer->normalize($documentation)['hydra:supportedClass'] as $class) {
            $classes[$class['@id']] = $class;
        }

        return $classes;
    }

    /**
     * @param array<string, array<string, mixed>> $classes
     *
     * @return list<string>
     */
    private function entrypointPropertyIds(array $classes): array
    {
        return array_map(static fn (array $property): string => $property['hydra:property']['@id'], $classes['#Entrypoint']['hydra:supportedProperty']);
    }

    public function testNormalizeNoEntrypointAndHideHydraOperation(): void
    {
        $title = 'Test Api';
        $desc = 'test ApiGerard';
        $version = '0.0.0';
        $documentation = new Documentation(new ResourceNameCollection(['dummy' => 'dummy']), $title, $desc, $version);

        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create('dummy')->willReturn(new ResourceMetadataCollection('dummy', [
            (new ApiResource())->withHideHydraOperation(true)->withOperations(new Operations([
                'get' => new Get(),
            ])),
        ]));
        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $resourceClassResolverProphecy = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolverProphecy->getResourceClass(null, Argument::type('string'))->willReturnArgument(1);
        $urlGenerator = $this->prophesize(UrlGeneratorInterface::class);
        $urlGenerator->generate('api_doc', ['_format' => 'jsonld'], Argument::any())->willReturn('/doc');

        $documentationNormalizer = new DocumentationNormalizer(
            $resourceMetadataFactoryProphecy->reveal(),
            $propertyNameCollectionFactoryProphecy->reveal(),
            $propertyMetadataFactoryProphecy->reveal(),
            $resourceClassResolverProphecy->reveal(),
            $urlGenerator->reveal(),
            new CustomConverter(),
            [],
            false,
        );

        $expected = [
            '@context' => [
                HYDRA_CONTEXT,
                [
                    '@vocab' => '/doc#',
                    'schema' => 'https://schema.org/',
                    'domain' => [
                        '@id' => 'rdfs:domain',
                        '@type' => '@id',
                    ],
                    'range' => [
                        '@id' => 'rdfs:range',
                        '@type' => '@id',
                    ],
                    'subClassOf' => [
                        '@id' => 'rdfs:subClassOf',
                        '@type' => '@id',
                    ],
                ],
            ],
            '@id' => '/doc',
            '@type' => 'ApiDocumentation',
            'title' => 'Test Api',
            'description' => 'test ApiGerard',
            'supportedClass' => [
                [
                    '@id' => '#ConstraintViolationList',
                    '@type' => 'Class',
                    'title' => 'ConstraintViolationList',
                    'description' => 'A constraint violation List.',
                    'supportedProperty' => [
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#ConstraintViolationList/propertyPath',
                                '@type' => 'rdf:Property',
                                'rdfs:label' => 'propertyPath',
                                'domain' => '#ConstraintViolationList',
                                'range' => 'xsd:string',
                            ],
                            'title' => 'propertyPath',
                            'description' => 'The property path of the violation',
                            'readable' => true,
                            'writeable' => false,
                        ],
                        [
                            '@type' => 'SupportedProperty',
                            'property' => [
                                '@id' => '#ConstraintViolationList/message',
                                '@type' => 'rdf:Property',
                                'rdfs:label' => 'message',
                                'domain' => '#ConstraintViolationList',
                                'range' => 'xsd:string',
                            ],
                            'title' => 'message',
                            'description' => 'The message associated with the violation',
                            'readable' => true,
                            'writeable' => false,
                        ],
                    ],
                ],
            ],
        ];

        $this->assertEquals($expected, $documentationNormalizer->normalize($documentation, null, [ContextBuilder::HYDRA_CONTEXT_HAS_PREFIX => false]));
    }

    public function testNormalizeWithStringGroups(): void
    {
        $title = 'Test Api';
        $desc = 'test';
        $version = '0.0.0';
        $documentation = new Documentation(new ResourceNameCollection(['dummy' => 'dummy']), $title, $desc, $version);

        $propertyNameCollectionFactory = $this->createMock(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactory->expects($this->once())->method('create')->with('dummy', $this->isArray())->willReturn(new PropertyNameCollection(['name']));

        $propertyMetadataFactory = $this->createMock(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->expects($this->once())->method('create')->with('dummy', 'name', $this->isArray())->willReturn(
            (new ApiProperty())->withNativeType(Type::string())->withDescription('name')->withReadable(true)->withWritable(true)->withReadableLink(true)->withWritableLink(true)
        );

        $resourceMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactory->expects($this->once())->method('create')->with('dummy')->willReturn(new ResourceMetadataCollection('dummy', [
            (new ApiResource())
                ->withShortName('dummy')
                ->withOperations(new Operations([
                    'get' => (new Get())->withShortName('dummy'),
                ]))
                ->withNormalizationContext(['groups' => 'read'])
                ->withDenormalizationContext(['groups' => 'write']),
        ]));

        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(false);

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnMap([
            ['api_entrypoint', '/'],
            ['api_doc', ['_format' => 'jsonld'], '/doc'],
            ['api_doc', ['_format' => 'jsonld'], 0, '/doc'],
        ]);

        $documentationNormalizer = new DocumentationNormalizer(
            $resourceMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $resourceClassResolver,
            $urlGenerator
        );

        $doc = $documentationNormalizer->normalize($documentation);

        $this->assertSame('#dummy', $doc['hydra:supportedClass'][0]['@id']);
        $this->assertNotEmpty($doc['hydra:supportedClass'][0]['hydra:supportedProperty']);
    }

    public function testSubtypesAreDocumentedAsSubclasses(): void
    {
        $resourceNames = new ResourceNameCollection([HydraDiscriminatedVehicle::class, HydraDiscriminatedBus::class]);
        $documentation = new Documentation($resourceNames, 'Test Api', 'test', '0.0.0');

        $propertyNames = [
            HydraDiscriminatedVehicle::class => ['name'],
            HydraDiscriminatedCar::class => ['name', 'doors'],
            HydraDiscriminatedTruck::class => ['name', 'payload'],
            HydraDiscriminatedHeavyTruck::class => ['name', 'payload', 'axles'],
            HydraDiscriminatedBus::class => ['name', 'seats'],
        ];
        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactory->method('create')->willReturnCallback(static fn (string $class): PropertyNameCollection => new PropertyNameCollection($propertyNames[$class]));

        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->method('create')->willReturn((new ApiProperty())->withNativeType(Type::string())->withReadable(true)->withWritable(true));

        $resourceMetadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactory->method('create')->willReturnCallback(static function (string $class): ResourceMetadataCollection {
            $shortName = HydraDiscriminatedBus::class === $class ? 'HydraDiscriminatedBus' : 'HydraDiscriminatedVehicle';

            return new ResourceMetadataCollection($class, [(new ApiResource())->withShortName($shortName)->withOperations(new Operations(['get' => (new Get())->withShortName($shortName)]))]);
        });

        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(false);

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/doc');

        $mappings = [
            HydraDiscriminatedVehicle::class => new ClassDiscriminatorMapping('kind', ['car' => HydraDiscriminatedCar::class, 'truck' => HydraDiscriminatedTruck::class, 'bus' => HydraDiscriminatedBus::class]),
            HydraDiscriminatedTruck::class => new ClassDiscriminatorMapping('size', ['heavy' => HydraDiscriminatedHeavyTruck::class]),
        ];
        $classDiscriminatorResolver = $this->createStub(ClassDiscriminatorResolverInterface::class);
        $classDiscriminatorResolver->method('getMappingForClass')->willReturnCallback(static fn (string $class): ?ClassDiscriminatorMapping => $mappings[$class] ?? null);

        $resourceNameCollectionFactory = $this->createStub(ResourceNameCollectionFactoryInterface::class);
        $resourceNameCollectionFactory->method('create')->willReturn($resourceNames);
        $subtypeResolver = new SubtypeResolver($classDiscriminatorResolver, $resourceNameCollectionFactory, $resourceMetadataFactory);

        $documentationNormalizer = new DocumentationNormalizer($resourceMetadataFactory, $propertyNameCollectionFactory, $propertyMetadataFactory, $resourceClassResolver, $urlGenerator, null, [], true, $subtypeResolver);

        $classes = array_values(array_filter($documentationNormalizer->normalize($documentation)['hydra:supportedClass'], static fn (array $class): bool => str_starts_with($class['@id'], '#HydraDiscriminated')));
        $properties = static fn (array $class): array => array_column(array_column($class['hydra:supportedProperty'], 'hydra:property'), '@id');

        $this->assertSame(['#HydraDiscriminatedVehicle', '#HydraDiscriminatedBus', '#HydraDiscriminatedCar', '#HydraDiscriminatedTruck', '#HydraDiscriminatedHeavyTruck'], array_column($classes, '@id'));

        // The type property of a map is supported by the class declaring the map
        $this->assertSame(['#HydraDiscriminatedVehicle/name', '#HydraDiscriminatedVehicle/kind'], $properties($classes[0]));

        // A subtype that is a resource keeps its own class
        $this->assertSame('#HydraDiscriminatedVehicle', $classes[1]['subClassOf']);

        $this->assertSame('#HydraDiscriminatedVehicle', $classes[2]['subClassOf']);
        $this->assertSame(['#HydraDiscriminatedCar/doors'], $properties($classes[2]));

        $this->assertSame('#HydraDiscriminatedVehicle', $classes[3]['subClassOf']);
        $this->assertSame(['#HydraDiscriminatedTruck/payload', '#HydraDiscriminatedTruck/size'], $properties($classes[3]));

        $this->assertSame('#HydraDiscriminatedTruck', $classes[4]['subClassOf']);
        $this->assertSame(['#HydraDiscriminatedHeavyTruck/axles'], $properties($classes[4]));
    }
}

class HydraDiscriminatedVehicle
{
}

class HydraDiscriminatedCar extends HydraDiscriminatedVehicle
{
}

class HydraDiscriminatedTruck extends HydraDiscriminatedVehicle
{
}

class HydraDiscriminatedHeavyTruck extends HydraDiscriminatedTruck
{
}

class HydraDiscriminatedBus extends HydraDiscriminatedVehicle
{
}
