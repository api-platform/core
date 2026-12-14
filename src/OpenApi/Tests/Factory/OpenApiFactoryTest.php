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

namespace ApiPlatform\OpenApi\Tests\Factory;

use ApiPlatform\JsonSchema\DefinitionNameFactory;
use ApiPlatform\JsonSchema\Schema;
use ApiPlatform\JsonSchema\SchemaFactory;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Error as ErrorOperation;
use ApiPlatform\Metadata\ErrorResource;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\HeaderParameter;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\OpenApiParameterFilterInterface;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Parameter as MetadataParameter;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Property\PropertyNameCollection;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use ApiPlatform\OpenApi\Attributes\Webhook;
use ApiPlatform\OpenApi\Factory\OpenApiFactory;
use ApiPlatform\OpenApi\Model;
use ApiPlatform\OpenApi\Model\Components;
use ApiPlatform\OpenApi\Model\ExternalDocumentation;
use ApiPlatform\OpenApi\Model\Info;
use ApiPlatform\OpenApi\Model\MediaType;
use ApiPlatform\OpenApi\Model\OAuthFlow;
use ApiPlatform\OpenApi\Model\OAuthFlows;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use ApiPlatform\OpenApi\Model\SecurityScheme;
use ApiPlatform\OpenApi\Model\Server;
use ApiPlatform\OpenApi\Model\Tag;
use ApiPlatform\OpenApi\OpenApi;
use ApiPlatform\OpenApi\Options;
use ApiPlatform\OpenApi\Tests\Fixtures\Dummy;
use ApiPlatform\OpenApi\Tests\Fixtures\DummyErrorResource;
use ApiPlatform\OpenApi\Tests\Fixtures\DummyFilter;
use ApiPlatform\OpenApi\Tests\Fixtures\Issue6872\Diamond;
use ApiPlatform\OpenApi\Tests\Fixtures\OutputDto;
use ApiPlatform\State\ApiResource\Error;
use ApiPlatform\State\Pagination\PaginationOptions;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\WithParameter;
use ApiPlatform\Validator\Exception\ValidationException;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Container\ContainerInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter;
use Symfony\Component\TypeInfo\Type;

class OpenApiFactoryTest extends TestCase
{
    use ProphecyTrait;

    private const OPERATION_FORMATS = [
        'input_formats' => ['jsonld' => ['application/ld+json']],
        'output_formats' => ['jsonld' => ['application/ld+json']],
    ];

    public function testInvoke(): void
    {
        $baseOperation = (new HttpOperation())->withTypes(['http://schema.example.com/Dummy'])->withInputFormats(self::OPERATION_FORMATS['input_formats'])->withOutputFormats(self::OPERATION_FORMATS['output_formats'])->withClass(Dummy::class)->withOutput([
            'class' => OutputDto::class,
        ])->withPaginationClientItemsPerPage(true)->withShortName('Dummy')->withDescription('This is a dummy');

        $dummyResourceWebhook = (new ApiResource())->withOperations(new Operations([
            'dummy webhook' => (new Get())->withUriTemplate('/dummy/{id}')->withShortName('short')->withOpenapi(new Webhook('first webhook')),
            'an other dummy webhook' => (new Post())->withUriTemplate('/dummies')->withShortName('short something')->withOpenapi(new Webhook('happy webhook', new Model\PathItem(post: new Operation(
                summary: 'well...',
                description: 'I dont\'t know what to say',
            )))),
        ]));

        $dummyResource = (new ApiResource())->withOperations(
            new Operations([
                'ignored' => new NotExposed(),
                'ignoredWithUriTemplate' => (new NotExposed())->withUriTemplate('/dummies/{id}'),
                'getDummyItem' => (new Get())->withUriTemplate('/dummies/{id}')->withOperation($baseOperation)->withUriVariables(['id' => (new Link())->withFromClass(Dummy::class)->withIdentifiers(['id'])]),
                'putDummyItem' => (new Put())->withUriTemplate('/dummies/{id}')->withOperation($baseOperation)->withUriVariables(['id' => (new Link())->withFromClass(Dummy::class)->withIdentifiers(['id'])]),
                'deleteDummyItem' => (new Delete())->withUriTemplate('/dummies/{id}')->withOperation($baseOperation)->withUriVariables(['id' => (new Link())->withFromClass(Dummy::class)->withIdentifiers(['id'])]),
                'customDummyItem' => (new HttpOperation())->withMethod('HEAD')->withUriTemplate('/foo/{id}')->withOperation($baseOperation)->withUriVariables(['id' => (new Link())->withFromClass(Dummy::class)->withIdentifiers(['id'])])->withOpenapi(new OpenApiOperation(
                    tags: ['Dummy', 'Profile'],
                    responses: [
                        '202' => new OpenApiResponse(
                            description: 'Success',
                            content: new \ArrayObject([
                                'application/json' => [
                                    'schema' => ['$ref' => '#/components/schemas/Dummy'],
                                ],
                            ]),
                            headers: new \ArrayObject([
                                'Foo' => ['description' => 'A nice header', 'schema' => ['type' => 'integer']],
                            ]),
                            links: new \ArrayObject([
                                'Foo' => ['$ref' => '#/components/schemas/Dummy'],
                            ]),
                        ),
                        '205' => new OpenApiResponse(),
                    ],
                    description: 'Custom description',
                    externalDocs: new ExternalDocumentation(
                        description: 'See also',
                        url: 'http://schema.example.com/Dummy',
                    ),
                    parameters: [
                        new Parameter(
                            name: 'param',
                            in: 'path',
                            description: 'Test parameter',
                            required: true,
                        ),
                        new Parameter(
                            name: 'id',
                            in: 'path',
                            description: 'Replace parameter',
                            required: true,
                            schema: ['type' => 'string', 'format' => 'uuid'],
                        ),
                    ],
                    requestBody: new RequestBody(
                        description: 'Custom request body',
                        content: new \ArrayObject([
                            'multipart/form-data' => [
                                'schema' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'file' => [
                                            'type' => 'string',
                                            'format' => 'binary',
                                        ],
                                    ],
                                ],
                            ],
                        ]),
                        required: true,
                    ),
                    extensionProperties: ['x-visibility' => 'hide'],
                )),
                'custom-http-verb' => (new HttpOperation())->withMethod('TEST')->withOperation($baseOperation),
                'withRoutePrefix' => (new GetCollection())->withUriTemplate('/dummies')->withRoutePrefix('/prefix')->withOperation($baseOperation),
                'formatsDummyItem' => (new Put())->withOperation($baseOperation)->withUriTemplate('/formatted/{id}')->withUriVariables(['id' => (new Link())->withFromClass(Dummy::class)->withIdentifiers(['id'])])->withInputFormats(['json' => ['application/json'], 'csv' => ['text/csv']])->withOutputFormats(['json' => ['application/json'], 'csv' => ['text/csv']]),
                'getDummyCollection' => (new GetCollection())->withUriTemplate('/dummies')->withOpenapi(new OpenApiOperation(
                    parameters: [
                        new Parameter(
                            name: 'page',
                            in: 'query',
                            description: 'Test modified collection page number',
                            required: false,
                            schema: ['type' => 'integer', 'default' => 1],
                        ),
                    ],
                ))->withOperation($baseOperation),
                'postDummyCollection' => (new Post())->withUriTemplate('/dummies')->withOperation($baseOperation),
                // Filtered
                'filteredDummyCollection' => (new GetCollection())->withUriTemplate('/filtered')->withFilters(['f1', 'f2', 'f3', 'f4', 'f5'])->withOperation($baseOperation),
                // Paginated
                'paginatedDummyCollection' => (new GetCollection())->withUriTemplate('/paginated')
                    ->withPaginationClientEnabled(true)
                    ->withPaginationClientItemsPerPage(true)
                    ->withPaginationClientPartial(true)
                    ->withPaginationItemsPerPage(20)
                    ->withPaginationMaximumItemsPerPage(80)
                    ->withOperation($baseOperation),
                'postDummyCollectionWithRequestBody' => (new Post())->withUriTemplate('/dummiesRequestBody')->withOperation($baseOperation)->withOpenapi(new OpenApiOperation(
                    requestBody: new RequestBody(
                        description: 'List of Ids',
                        content: new \ArrayObject([
                            'application/json' => [
                                'schema' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'ids' => [
                                            'type' => 'array',
                                            'items' => ['type' => 'string'],
                                            'example' => [
                                                '1e677e04-d461-4389-bedc-6d1b665cc9d6',
                                                '01111b43-f53a-4d50-8639-148850e5da19',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ]),
                    ),
                )),
                'postDummyCollectionWithRequestBodyWithoutContent' => (new Post())->withUriTemplate('/dummiesRequestBodyWithoutContent')->withOperation($baseOperation)->withOpenapi(new OpenApiOperation(
                    requestBody: new RequestBody(
                        description: 'Extended description for the new Dummy resource',
                    ),
                )),
                'putDummyItemWithResponse' => (new Put())->withUriTemplate('/dummyitems/{id}')->withOperation($baseOperation)->withOpenapi(new OpenApiOperation(
                    responses: [
                        '200' => new OpenApiResponse(
                            description: 'Success',
                            content: new \ArrayObject([
                                'application/json' => [
                                    'schema' => ['$ref' => '#/components/schemas/Dummy'],
                                ],
                            ]),
                            headers: new \ArrayObject([
                                'API_KEY' => ['description' => 'Api Key', 'schema' => ['type' => 'string']],
                            ]),
                            links: new \ArrayObject([
                                'link' => ['$ref' => '#/components/schemas/Dummy'],
                            ]),
                        ),
                        '400' => new OpenApiResponse(
                            description: 'Error',
                        ),
                    ],
                )),
                'getDummyItemImageCollection' => (new GetCollection())->withUriTemplate('/dummyitems/{id}/images')->withOperation($baseOperation)->withOpenapi(new OpenApiOperation(
                    responses: [
                        '200' => new OpenApiResponse(
                            description: 'Success',
                            content: new \ArrayObject([]),
                        ),
                    ],
                )),
                'postDummyItemWithResponse' => (new Post())->withUriTemplate('/dummyitems')->withOperation($baseOperation)->withOpenapi(new OpenApiOperation(
                    responses: [
                        '201' => new OpenApiResponse(
                            description: 'Created',
                            content: new \ArrayObject([
                                'application/json' => [
                                    'schema' => ['$ref' => '#/components/schemas/Dummy'],
                                ],
                            ]),
                            headers: new \ArrayObject([
                                'API_KEY' => ['description' => 'Api Key', 'schema' => ['type' => 'string']],
                            ]),
                            links: new \ArrayObject([
                                'link' => ['$ref' => '#/components/schemas/Dummy'],
                            ]),
                        ),
                        '400' => new OpenApiResponse(
                            description: 'Error',
                        ),
                    ],
                )),
                'postDummyItemWithEmptyResponse' => (new Post())->withUriTemplate('/dummyitems/noresponse')->withOperation($baseOperation)->withOpenapi(new OpenApiOperation(
                    responses: [
                        '201' => new OpenApiResponse(
                            description: '',
                            content: new \ArrayObject(),
                            headers: new \ArrayObject(),
                            links: new \ArrayObject(),
                        ),
                        '400' => new OpenApiResponse(),
                    ],
                    requestBody: new RequestBody(''),
                )),
                'postDummyItemWithoutInput' => (new Post())->withUriTemplate('/dummyitem/noinput')->withOperation($baseOperation)->withInput(false),
                'postDummyItemWithoutOutput' => (new Post())->withUriTemplate('/dummyitem/nooutput')->withOperation($baseOperation)->withOutput(false),
                'getDummyCollectionWithErrors' => (new GetCollection())->withUriTemplate('erroredDummies')->withErrors([DummyErrorResource::class])->withOperation($baseOperation),
            ])
        );

        $baseOperation = (new HttpOperation())->withTypes(['http://schema.example.com/Dummy'])->withInputFormats(self::OPERATION_FORMATS['input_formats'])->withOutputFormats(self::OPERATION_FORMATS['output_formats'])->withClass(Dummy::class)->withShortName('Parameter')->withDescription('This is a dummy');
        $parameterResource = (new ApiResource())->withOperations(new Operations([
            'uriVariableSchema' => (new Get(uriTemplate: '/uri_variable_uuid/{id}', uriVariables: ['id' => new Link(schema: ['type' => 'string', 'format' => 'uuid'], description: 'hello', required: true, openApi: new Parameter('id', 'path'))]))->withOperation($baseOperation),
            'parameters' => (new Put(uriTemplate: '/parameters', parameters: [
                'foo' => new HeaderParameter(description: 'hi', schema: ['type' => 'string', 'format' => 'uuid']),
            ]))->withOperation($baseOperation),
        ]));

        $diamondResource = (new ApiResource())
            ->withOperations(new Operations([
                'getDiamondCollection' => (new GetCollection(uriTemplate: '/diamonds'))
                    ->withSecurity("is_granted('ROLE_USER')")
                    ->withOperation($baseOperation),
                'putDiamond' => (new Put(uriTemplate: '/diamond/{id}'))
                    ->withOperation($baseOperation),
            ]));

        $resourceNameCollectionFactoryProphecy = $this->prophesize(ResourceNameCollectionFactoryInterface::class);
        $resourceNameCollectionFactoryProphecy->create()->shouldBeCalled()->willReturn(new ResourceNameCollection([Dummy::class, WithParameter::class, Diamond::class]));

        $resourceCollectionMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactoryProphecy->create(Dummy::class)->shouldBeCalled()->willReturn(new ResourceMetadataCollection(Dummy::class, [$dummyResource, $dummyResourceWebhook]));
        $resourceCollectionMetadataFactoryProphecy->create(DummyErrorResource::class)->shouldBeCalled()->willReturn(new ResourceMetadataCollection(DummyErrorResource::class, [new ErrorResource(operations: [new ErrorOperation(name: 'err', description: 'nice one!')])]));
        $resourceCollectionMetadataFactoryProphecy->create(WithParameter::class)->shouldBeCalled()->willReturn(new ResourceMetadataCollection(WithParameter::class, [$parameterResource]));
        $resourceCollectionMetadataFactoryProphecy->create(Diamond::class)->shouldBeCalled()->willReturn(new ResourceMetadataCollection(Diamond::class, [$diamondResource]));
        $resourceCollectionMetadataFactoryProphecy->create(Error::class)->shouldBeCalled()->willReturn(new ResourceMetadataCollection(Error::class, []));
        $resourceCollectionMetadataFactoryProphecy->create(ValidationException::class)->shouldBeCalled()->willReturn(new ResourceMetadataCollection(ValidationException::class, []));
        $resourceCollectionMetadataFactoryProphecy->create(\DateTime::class)->willReturn(new ResourceMetadataCollection(\DateTime::class, []));
        $resourceCollectionMetadataFactoryProphecy->create(OutputDto::class)->willReturn(new ResourceMetadataCollection(OutputDto::class, []));

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create(Dummy::class, Argument::any())->shouldBeCalled()->willReturn(new PropertyNameCollection(['id', 'name', 'description', 'dummyDate', 'enum']));
        $propertyNameCollectionFactoryProphecy->create(DummyErrorResource::class, Argument::any())->shouldBeCalled()->willReturn(new PropertyNameCollection(['type', 'title', 'status', 'detail', 'instance']));
        $propertyNameCollectionFactoryProphecy->create(OutputDto::class, Argument::any())->shouldBeCalled()->willReturn(new PropertyNameCollection(['id', 'name', 'description', 'dummyDate', 'enum']));
        $propertyNameCollectionFactoryProphecy->create(Error::class, Argument::any())->shouldBeCalled()->willReturn(new PropertyNameCollection(['type', 'title', 'status', 'detail', 'instance']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create(Dummy::class, 'id', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::int())
                ->withDescription('This is an id.')
                ->withReadable(true)
                ->withWritable(false)
                ->withIdentifier(true)
                ->withSchema(['type' => 'integer', 'readOnly' => true, 'description' => 'This is an id.'])
        );
        $propertyMetadataFactoryProphecy->create(Dummy::class, 'name', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withDescription('This is a name.')
                ->withReadable(true)
                ->withWritable(true)
                ->withReadableLink(true)
                ->withWritableLink(true)
                ->withRequired(false)
                ->withIdentifier(false)
                ->withSchema(['minLength' => 3, 'maxLength' => 20, 'pattern' => '^dummyPattern$', 'description' => 'This is a name.', 'type' => 'string'])
        );
        $propertyMetadataFactoryProphecy->create(Dummy::class, 'description', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withDescription('This is an initializable but not writable property.')
                ->withReadable(true)
                ->withWritable(false)
                ->withReadableLink(true)
                ->withWritableLink(true)
                ->withRequired(false)
                ->withIdentifier(false)
                ->withInitializable(true)
                ->withSchema(['type' => 'string', 'description' => 'This is an initializable but not writable property.'])
        );
        $propertyMetadataFactoryProphecy->create(Dummy::class, 'dummyDate', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::nullable(Type::object(\DateTime::class)))
                ->withDescription('This is a \DateTimeInterface object.')
                ->withReadable(true)
                ->withWritable(true)
                ->withReadableLink(true)
                ->withWritableLink(true)
                ->withRequired(false)
                ->withIdentifier(false)
                ->withSchema(['type' => ['string', 'null'], 'description' => 'This is a \DateTimeInterface object.', 'format' => 'date-time'])
        );
        $propertyMetadataFactoryProphecy->create(Dummy::class, 'enum', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withDescription('This is an enum.')
                ->withReadable(true)
                ->withWritable(true)
                ->withReadableLink(true)
                ->withWritableLink(true)
                ->withRequired(false)
                ->withIdentifier(false)
                ->withSchema(['type' => 'string', 'description' => 'This is an enum.'])
                ->withOpenapiContext(['type' => 'string', 'enum' => ['one', 'two'], 'example' => 'one'])
        );
        $propertyMetadataFactoryProphecy->create(OutputDto::class, 'id', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::int())
                ->withDescription('This is an id.')
                ->withReadable(true)
                ->withWritable(false)
                ->withIdentifier(true)
                ->withSchema(['type' => 'integer', 'description' => 'This is an id.', 'readOnly' => true])
        );
        $propertyMetadataFactoryProphecy->create(OutputDto::class, 'name', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withDescription('This is a name.')
                ->withReadable(true)
                ->withWritable(true)
                ->withReadableLink(true)
                ->withWritableLink(true)
                ->withRequired(false)
                ->withIdentifier(false)
                ->withSchema(['type' => 'string', 'description' => 'This is a name.', 'minLength' => 3, 'maxLength' => 20, 'pattern' => '^dummyPattern$'])
        );
        $propertyMetadataFactoryProphecy->create(OutputDto::class, 'description', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withDescription('This is an initializable but not writable property.')
                ->withReadable(true)
                ->withWritable(false)
                ->withReadableLink(true)
                ->withWritableLink(true)
                ->withInitializable(true)
                ->withSchema(['type' => 'string', 'description' => 'This is an initializable but not writable property.'])
        );
        $propertyMetadataFactoryProphecy->create(OutputDto::class, 'dummyDate', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::nullable(Type::object(\DateTime::class)))
                ->withDescription('This is a \DateTimeInterface object.')
                ->withReadable(true)
                ->withWritable(true)
                ->withReadableLink(true)
                ->withWritableLink(true)
                ->withSchema(['type' => ['string', 'null'], 'format' => 'date-time', 'description' => 'This is a \DateTimeInterface object.'])
        );
        $propertyMetadataFactoryProphecy->create(OutputDto::class, 'enum', Argument::any())->shouldBeCalled()->willReturn(
            (new ApiProperty())
                ->withNativeType(Type::string())
                ->withDescription('This is an enum.')
                ->withReadable(true)
                ->withWritable(true)
                ->withReadableLink(true)
                ->withWritableLink(true)
                ->withSchema(['type' => 'string', 'description' => 'This is an enum.'])
                ->withOpenapiContext(['type' => 'string', 'enum' => ['one', 'two'], 'example' => 'one'])
        );

        foreach ([DummyErrorResource::class, Error::class] as $cl) {
            $propertyMetadataFactoryProphecy->create($cl, 'type', Argument::any())->shouldBeCalled()->willReturn(
                (new ApiProperty())
                    ->withNativeType(Type::string())
                    ->withDescription('This is an error type.')
                    ->withReadable(true)
                    ->withWritable(false)
                    ->withReadableLink(true)
                    ->withWritableLink(true)
                    ->withInitializable(true)
                    ->withSchema(['type' => 'string', 'description' => 'This is an error type.'])
            );
            $propertyMetadataFactoryProphecy->create($cl, 'title', Argument::any())->shouldBeCalled()->willReturn(
                (new ApiProperty())
                    ->withNativeType(Type::string())
                    ->withDescription('This is an error title.')
                    ->withReadable(true)
                    ->withWritable(false)
                    ->withReadableLink(true)
                    ->withWritableLink(true)
                    ->withInitializable(true)
                    ->withSchema(['type' => 'string', 'description' => 'This is an error title.'])
            );
            $propertyMetadataFactoryProphecy->create($cl, 'status', Argument::any())->shouldBeCalled()->willReturn(
                (new ApiProperty())
                    ->withNativeType(Type::int())
                    ->withDescription('This is an error status.')
                    ->withReadable(true)
                    ->withWritable(false)
                    ->withIdentifier(true)
                    ->withSchema(['type' => 'integer', 'description' => 'This is an error status.', 'readOnly' => true])
            );
            $propertyMetadataFactoryProphecy->create($cl, 'detail', Argument::any())->shouldBeCalled()->willReturn(
                (new ApiProperty())
                    ->withNativeType(Type::string())
                    ->withDescription('This is an error detail.')
                    ->withReadable(true)
                    ->withWritable(false)
                    ->withReadableLink(true)
                    ->withWritableLink(true)
                    ->withInitializable(true)
                    ->withSchema(['type' => 'string', 'description' => 'This is an error detail.'])
            );
            $propertyMetadataFactoryProphecy->create($cl, 'instance', Argument::any())->shouldBeCalled()->willReturn(
                (new ApiProperty())
                    ->withNativeType(Type::string())
                    ->withDescription('This is an error instance.')
                    ->withReadable(true)
                    ->withWritable(false)
                    ->withReadableLink(true)
                    ->withWritableLink(true)
                    ->withInitializable(true)
                    ->withSchema(['type' => 'string', 'description' => 'This is an error instance.'])
            );
        }

        $filterLocatorProphecy = $this->prophesize(ContainerInterface::class);
        $filters = [
            'f1' => new DummyFilter(['name' => [
                'property' => 'name',
                'type' => 'string',
                'required' => true,
                'strategy' => 'exact',
                'openapi' => new Parameter(in: 'query', name: 'name', example: 'bar', deprecated: true, allowReserved: true, explode: true),
            ]]),
            'f2' => new DummyFilter(['ha' => [
                'property' => 'foo',
                'type' => 'int',
                'required' => false,
                'strategy' => 'partial',
            ]]),
            'f3' => new DummyFilter(['toto' => [
                'property' => 'name',
                'type' => 'array',
                'is_collection' => true,
                'required' => true,
                'strategy' => 'exact',
            ]]),
            'f4' => new DummyFilter(['order[name]' => [
                'property' => 'name',
                'type' => 'string',
                'required' => false,
                'schema' => [
                    'type' => 'string',
                    'enum' => ['asc', 'desc'],
                ],
            ]]),
        ];

        foreach ($filters as $filterId => $filter) {
            $filterLocatorProphecy->has($filterId)->willReturn(true)->shouldBeCalled();
            $filterLocatorProphecy->get($filterId)->willReturn($filter)->shouldBeCalled();
        }

        $filterLocatorProphecy->has('f5')->willReturn(false)->shouldBeCalled();

        $resourceCollectionMetadataFactory = $resourceCollectionMetadataFactoryProphecy->reveal();
        $propertyNameCollectionFactory = $propertyNameCollectionFactoryProphecy->reveal();

        $propertyMetadataFactory = $propertyMetadataFactoryProphecy->reveal();

        $definitionNameFactory = new DefinitionNameFactory();

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: $definitionNameFactory,
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactoryProphecy->reveal(),
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            $filterLocatorProphecy->reveal(),
            [],
            new Options('Test API', 'This is a test API.', '1.2.3', true, 'oauth2', 'authorizationCode', '/oauth/v2/token', '/oauth/v2/auth', '/oauth/v2/refresh', ['scope param'], [
                'header' => [
                    'type' => 'header',
                    'name' => 'Authorization',
                ],
                'query' => [
                    'type' => 'query',
                    'name' => 'key',
                ],
            ], null, null, null, null, null, null, true, true, [
                'bearer' => [
                    'scheme' => 'bearer',
                    'bearerFormat' => 'JWT',
                ],
                'basic' => [
                    'scheme' => 'basic',
                ],
            ]),
            new PaginationOptions(true, 'page', true, 'itemsPerPage', true, 'pagination'),
            null,
            ['json' => ['application/problem+json']]
        );

        $dummySchema = new Schema('openapi');
        $dummySchema->setDefinitions(new \ArrayObject([
            'type' => 'object',
            'description' => 'This is a dummy',
            'externalDocs' => ['url' => 'http://schema.example.com/Dummy'],
            'properties' => [
                'id' => new \ArrayObject([
                    'type' => 'integer',
                    'description' => 'This is an id.',
                    'readOnly' => true,
                ]),
                'name' => new \ArrayObject([
                    'type' => 'string',
                    'description' => 'This is a name.',
                    'minLength' => 3,
                    'maxLength' => 20,
                    'pattern' => '^dummyPattern$',
                ]),
                'description' => new \ArrayObject([
                    'type' => 'string',
                    'description' => 'This is an initializable but not writable property.',
                ]),
                'dummy_date' => new \ArrayObject([
                    'type' => ['string', 'null'],
                    'description' => 'This is a \DateTimeInterface object.',
                    'format' => 'date-time',
                ]),
                'enum' => new \ArrayObject([
                    'type' => 'string',
                    'enum' => ['one', 'two'],
                    'example' => 'one',
                    'description' => 'This is an enum.',
                ]),
            ],
        ]));
        $dummyErrorSchema = new Schema('openapi');
        $dummyErrorSchema->setDefinitions(new \ArrayObject([
            'type' => 'object',
            'description' => 'nice one!',
            'properties' => [
                'type' => new \ArrayObject([
                    'type' => 'string',
                    'description' => 'This is an error type.',
                ]),
                'title' => new \ArrayObject([
                    'type' => 'string',
                    'description' => 'This is an error title.',
                ]),
                'status' => new \ArrayObject([
                    'type' => 'integer',
                    'description' => 'This is an error status.',
                    'readOnly' => true,
                ]),
                'detail' => new \ArrayObject([
                    'type' => 'string',
                    'description' => 'This is an error detail.',
                ]),
                'instance' => new \ArrayObject([
                    'type' => 'string',
                    'description' => 'This is an error instance.',
                ]),
            ],
        ]));
        $errorSchema = clone $dummyErrorSchema->getDefinitions();
        unset($errorSchema['description']);

        $openApi = $factory(['base_url' => '/app_dev.php/']);

        $this->assertInstanceOf(OpenApi::class, $openApi);
        $this->assertEquals($openApi->getInfo(), new Info('Test API', '1.2.3', 'This is a test API.'));
        $this->assertEquals($openApi->getServers(), [new Server('/app_dev.php/')]);

        $webhooks = $openApi->getWebhooks();
        $this->assertCount(2, $webhooks);

        $firstOperationWebhook = $webhooks['first webhook'];
        $secondOperationWebhook = $webhooks['happy webhook'];
        $this->assertSame('dummy webhook', $firstOperationWebhook->getGet()->getOperationId());
        $this->assertSame('an other dummy webhook', $secondOperationWebhook->getPost()->getOperationId());
        $this->assertSame('I dont\'t know what to say', $secondOperationWebhook->getPost()->getDescription());
        $this->assertSame('well...', $secondOperationWebhook->getPost()->getSummary());

        $components = $openApi->getComponents();
        $this->assertInstanceOf(Components::class, $components);

        $parameterSchema = $dummySchema->getDefinitions();
        $this->assertEquals($components->getSchemas(), new \ArrayObject([
            'Dummy' => $dummySchema->getDefinitions(),
            'Dummy.OutputDto' => $dummySchema->getDefinitions(),
            'Dummy.OutputDto.csv' => $dummySchema->getDefinitions(),
            'Dummy.jsonld' => $dummySchema->getDefinitions(),
            'Dummy.csv' => $dummySchema->getDefinitions(),
            'Dummy.OutputDto.jsonld' => $dummySchema->getDefinitions(),
            'Parameter.jsonld' => $parameterSchema,
            'DummyErrorResource' => $dummyErrorSchema->getDefinitions(),
            'Error' => $errorSchema,
        ]));

        $this->assertEquals($components->getSecuritySchemes(), new \ArrayObject([
            'oauth' => new SecurityScheme('oauth2', 'OAuth 2.0 authorization code Grant', null, null, null, null, new OAuthFlows(null, null, null, new OAuthFlow('/oauth/v2/auth', '/oauth/v2/token', '/oauth/v2/refresh', new \ArrayObject(['scope param'])))),
            'header' => new SecurityScheme('apiKey', 'Value for the Authorization header parameter.', 'Authorization', 'header'),
            'query' => new SecurityScheme('apiKey', 'Value for the key query parameter.', 'key', 'query'),
            'bearer' => new SecurityScheme('http', 'Value for the http bearer parameter.', null, null, 'bearer', 'JWT'),
            'basic' => new SecurityScheme('http', 'Value for the http basic parameter.', null, null, 'basic', null),
        ]));

        $this->assertEquals([
            ['oauth' => []],
            ['header' => []],
            ['query' => []],
            ['bearer' => []],
            ['basic' => []],
        ], $openApi->getSecurity());

        $paths = $openApi->getPaths();
        $dummiesPath = $paths->getPath('/dummies');
        $this->assertNotNull($dummiesPath);
        foreach (['Put', 'Head', 'Trace', 'Delete', 'Options', 'Patch'] as $method) {
            $this->assertNull($dummiesPath->{'get'.$method}());
        }

        $this->assertEquals(new Operation(
            'getDummyCollection',
            ['Dummy'],
            [
                '200' => new Response('Dummy collection', new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject([
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'],
                    ])),
                ])),
            ],
            'Retrieves the collection of Dummy resources.',
            'Retrieves the collection of Dummy resources.',
            null,
            [
                new Parameter('page', 'query', 'Test modified collection page number', false, false, null, [
                    'type' => 'integer',
                    'default' => 1,
                ]),
                new Parameter('itemsPerPage', 'query', 'The number of items per page', false, false, null, [
                    'type' => 'integer',
                    'default' => 30,
                    'minimum' => 0,
                ]),
                new Parameter('pagination', 'query', 'Enable or disable pagination', false, false, null, [
                    'type' => 'boolean',
                ]),
            ]
        ), $dummiesPath->getGet());

        $this->assertEquals(new Operation(
            'postDummyCollection',
            ['Dummy'],
            [
                '201' => new Response(
                    'Dummy resource created',
                    new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'])),
                    ]),
                    null,
                    new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '400' => new Response(
                    'Invalid input',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
            ],
            'Creates a Dummy resource.',
            'Creates a Dummy resource.',
            null,
            [],
            new RequestBody(
                'The new Dummy resource',
                new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.jsonld'])),
                ]),
                true
            )
        ), $dummiesPath->getPost());

        $dummyPath = $paths->getPath('/dummies/{id}');
        $this->assertNotNull($dummyPath);
        foreach (['Post', 'Head', 'Trace', 'Options', 'Patch'] as $method) {
            $this->assertNull($dummyPath->{'get'.$method}());
        }

        $this->assertEquals(new Operation(
            'getDummyItem',
            ['Dummy'],
            [
                '200' => new Response(
                    'Dummy resource',
                    new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'])),
                    ])
                ),
                '404' => new Response(
                    'Not found',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
            ],
            'Retrieves a Dummy resource.',
            'Retrieves a Dummy resource.',
            null,
            [new Parameter('id', 'path', 'Dummy identifier', true, false, false, ['type' => 'integer'])]
        ), $dummyPath->getGet());

        $this->assertEquals(new Operation(
            'putDummyItem',
            ['Dummy'],
            [
                '200' => new Response(
                    'Dummy resource updated',
                    new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'])),
                    ]),
                    null,
                    new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
                '400' => new Response(
                    'Invalid input',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
                '404' => new Response(
                    'Not found',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
            ],
            'Replaces the Dummy resource.',
            'Replaces the Dummy resource.',
            null,
            [new Parameter('id', 'path', 'Dummy identifier', true, false, false, ['type' => 'integer'])],
            new RequestBody(
                'The updated Dummy resource',
                new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.jsonld'])),
                ]),
                true
            )
        ), $dummyPath->getPut());

        $this->assertEquals(new Operation(
            'deleteDummyItem',
            ['Dummy'],
            [
                '204' => new Response('Dummy resource deleted'),
                '404' => new Response(
                    'Not found',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
            ],
            'Removes the Dummy resource.',
            'Removes the Dummy resource.',
            null,
            [new Parameter('id', 'path', 'Dummy identifier', true, false, false, ['type' => 'integer'])]
        ), $dummyPath->getDelete());

        $customPath = $paths->getPath('/foo/{id}');
        $this->assertEquals(new Operation(
            'customDummyItem',
            ['Dummy', 'Profile'],
            [
                '202' => new Response('Success', new \ArrayObject([
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/Dummy'],
                    ],
                ]), new \ArrayObject([
                    'Foo' => ['description' => 'A nice header', 'schema' => ['type' => 'integer']],
                ]), new \ArrayObject([
                    'Foo' => ['$ref' => '#/components/schemas/Dummy'],
                ])),
                '205' => new Response(),
                '404' => new Response(
                    'Not found',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
            ],
            'Dummy',
            'Custom description',
            new ExternalDocumentation('See also', 'http://schema.example.com/Dummy'),
            [new Parameter('param', 'path', 'Test parameter', true), new Parameter('id', 'path', 'Replace parameter', true, false, false, ['type' => 'string', 'format' => 'uuid'])],
            new RequestBody('Custom request body', new \ArrayObject([
                'multipart/form-data' => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'file' => [
                                'type' => 'string',
                                'format' => 'binary',
                            ],
                        ],
                    ],
                ],
            ]), true),
            null,
            false,
            null,
            null,
            ['x-visibility' => 'hide']
        ), $customPath->getHead());

        $prefixPath = $paths->getPath('/prefix/dummies');
        $this->assertNotNull($prefixPath);

        $formattedPath = $paths->getPath('/formatted/{id}');
        $this->assertEquals(new Operation(
            'formatsDummyItem',
            ['Dummy'],
            [
                '200' => new Response(
                    'Dummy resource updated',
                    new \ArrayObject([
                        'application/json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.OutputDto'])),
                        'text/csv' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.OutputDto.csv'])),
                    ]),
                    null,
                    new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
                '400' => new Response(
                    'Invalid input',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
                '404' => new Response(
                    'Not found',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$request.path.id']), null, 'This is a dummy')])
                ),
            ],
            'Replaces the Dummy resource.',
            'Replaces the Dummy resource.',
            null,
            [new Parameter('id', 'path', 'Dummy identifier', true, false, false, ['type' => 'integer'])],
            new RequestBody(
                'The updated Dummy resource',
                new \ArrayObject([
                    'application/json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy'])),
                    'text/csv' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.csv'])),
                ]),
                true
            )
        ), $formattedPath->getPut());

        $filteredPath = $paths->getPath('/filtered');
        $this->assertEquals(new Operation(
            'filteredDummyCollection',
            ['Dummy'],
            [
                '200' => new Response('Dummy collection', new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject([
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'],
                    ])),
                ])),
            ],
            'Retrieves the collection of Dummy resources.',
            'Retrieves the collection of Dummy resources.',
            null,
            [
                new Parameter('page', 'query', 'The collection page number', false, false, null, [
                    'type' => 'integer',
                    'default' => 1,
                    'minimum' => 1,
                ]),
                new Parameter('itemsPerPage', 'query', 'The number of items per page', false, false, null, [
                    'type' => 'integer',
                    'default' => 30,
                    'minimum' => 0,
                ]),
                new Parameter('pagination', 'query', 'Enable or disable pagination', false, false, null, [
                    'type' => 'boolean',
                ]),
                new Parameter('name', 'query', '', true, true, null, [
                    'type' => 'string',
                ], 'form', true, true, 'bar'),
                new Parameter('ha', 'query', '', false, false, null, [
                    'type' => 'integer',
                ], 'form', false),
                new Parameter('toto', 'query', '', true, false, null, [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ], 'deepObject', true),
                new Parameter('order[name]', 'query', '', false, false, null, [
                    'type' => 'string',
                    'enum' => ['asc', 'desc'],
                ], 'form', false),
            ],
        ), $filteredPath->getGet());

        $paginatedPath = $paths->getPath('/paginated');
        $this->assertEquals(new Operation(
            'paginatedDummyCollection',
            ['Dummy'],
            [
                '200' => new Response('Dummy collection', new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject([
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'],
                    ])),
                ])),
            ],
            'Retrieves the collection of Dummy resources.',
            'Retrieves the collection of Dummy resources.',
            null,
            [
                new Parameter('page', 'query', 'The collection page number', false, false, null, [
                    'type' => 'integer',
                    'default' => 1,
                    'minimum' => 1,
                ]),
                new Parameter('itemsPerPage', 'query', 'The number of items per page', false, false, null, [
                    'type' => 'integer',
                    'default' => 20,
                    'minimum' => 0,
                    'maximum' => 80,
                ]),
                new Parameter('pagination', 'query', 'Enable or disable pagination', false, false, null, [
                    'type' => 'boolean',
                ]),
                new Parameter('partial', 'query', 'Enable or disable partial pagination', false, false, true, [
                    'type' => 'boolean',
                ]),
            ]
        ), $paginatedPath->getGet());

        $requestBodyPath = $paths->getPath('/dummiesRequestBody');
        $this->assertEquals(new Operation(
            'postDummyCollectionWithRequestBody',
            ['Dummy'],
            [
                '201' => new Response(
                    'Dummy resource created',
                    new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'])),
                    ]),
                    null,
                    new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '400' => new Response(
                    'Invalid input',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
            ],
            'Creates a Dummy resource.',
            'Creates a Dummy resource.',
            null,
            [],
            new RequestBody(
                'List of Ids',
                new \ArrayObject([
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'ids' => [
                                    'type' => 'array',
                                    'items' => ['type' => 'string'],
                                    'example' => [
                                        '1e677e04-d461-4389-bedc-6d1b665cc9d6',
                                        '01111b43-f53a-4d50-8639-148850e5da19',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]),
                false
            ),
        ), $requestBodyPath->getPost());

        $requestBodyPath = $paths->getPath('/dummiesRequestBodyWithoutContent');
        $this->assertEquals(new Operation(
            'postDummyCollectionWithRequestBodyWithoutContent',
            ['Dummy'],
            [
                '201' => new Response(
                    'Dummy resource created',
                    new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'])),
                    ]),
                    null,
                    new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '400' => new Response(
                    'Invalid input',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
            ],
            'Creates a Dummy resource.',
            'Creates a Dummy resource.',
            null,
            [],
            new RequestBody(
                'Extended description for the new Dummy resource',
                new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.jsonld'])),
                ]),
                false
            ),
        ), $requestBodyPath->getPost());

        $dummyItemPath = $paths->getPath('/dummyitems/{id}');
        $this->assertEquals(new Operation(
            'putDummyItemWithResponse',
            ['Dummy'],
            [
                '200' => new Response(
                    'Success',
                    new \ArrayObject([
                        'application/json' => [
                            'schema' => ['$ref' => '#/components/schemas/Dummy'],
                        ],
                    ]),
                    new \ArrayObject([
                        'API_KEY' => ['description' => 'Api Key', 'schema' => ['type' => 'string']],
                    ]),
                    new \ArrayObject([
                        'link' => ['$ref' => '#/components/schemas/Dummy'],
                    ])
                ),
                '400' => new Response(
                    'Error',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '404' => new Response(
                    'Not found',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
            ],
            'Replaces the Dummy resource.',
            'Replaces the Dummy resource.',
            null,
            [],
            new RequestBody(
                'The updated Dummy resource',
                new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.jsonld'])),
                ]),
                true
            ),
        ), $dummyItemPath->getPut());

        $dummyItemPath = $paths->getPath('/dummyitems');
        $this->assertEquals(new Operation(
            'postDummyItemWithResponse',
            ['Dummy'],
            [
                '201' => new Response(
                    'Created',
                    new \ArrayObject([
                        'application/json' => [
                            'schema' => ['$ref' => '#/components/schemas/Dummy'],
                        ],
                    ]),
                    new \ArrayObject([
                        'API_KEY' => ['description' => 'Api Key', 'schema' => ['type' => 'string']],
                    ]),
                    new \ArrayObject([
                        'link' => ['$ref' => '#/components/schemas/Dummy'],
                    ])
                ),
                '400' => new Response(
                    'Error',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
            ],
            'Creates a Dummy resource.',
            'Creates a Dummy resource.',
            null,
            [],
            new RequestBody(
                'The new Dummy resource',
                new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.jsonld'])),
                ]),
                true
            ),
        ), $dummyItemPath->getPost());

        $dummyItemPath = $paths->getPath('/dummyitems/{id}/images');

        $this->assertEquals(new Operation(
            'getDummyItemImageCollection',
            ['Dummy'],
            [
                '200' => new Response(
                    'Success',
                    content: new \ArrayObject([]),
                ),
            ],
            'Retrieves the collection of Dummy resources.',
            'Retrieves the collection of Dummy resources.',
            null,
            [
                new Parameter('page', 'query', 'The collection page number', false, false, null, [
                    'type' => 'integer',
                    'default' => 1,
                    'minimum' => 1,
                ]),
                new Parameter('itemsPerPage', 'query', 'The number of items per page', false, false, null, [
                    'type' => 'integer',
                    'default' => 30,
                    'minimum' => 0,
                ]),
                new Parameter('pagination', 'query', 'Enable or disable pagination', false, false, null, [
                    'type' => 'boolean',
                ]),
            ]
        ), $dummyItemPath->getGet());

        $emptyReponsePath = $paths->getPath('/dummyitems/noresponse');
        $this->assertEquals(new Operation(
            'postDummyItemWithEmptyResponse',
            ['Dummy'],
            [
                '201' => new Response(
                    '',
                    new \ArrayObject(),
                    new \ArrayObject(),
                    new \ArrayObject()
                ),
                '400' => new Response(
                    'Invalid input',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
            ],
            'Creates a Dummy resource.',
            'Creates a Dummy resource.',
            null,
            [],
            new RequestBody(
                '',
                content: new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.jsonld'])),
                ]),
            ),
        ), $emptyReponsePath->getPost());

        $emptyRequestBodyPath = $paths->getPath('/dummyitem/noinput');
        $this->assertEquals(new Operation(
            'postDummyItemWithoutInput',
            ['Dummy'],
            [
                '201' => new Response(
                    'Dummy resource created',
                    new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'])),
                    ]),
                    null,
                    new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '400' => new Response(
                    'Invalid input',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
            ],
            'Creates a Dummy resource.',
            'Creates a Dummy resource.',
            null,
            [],
            null
        ), $emptyRequestBodyPath->getPost());

        $emptyResponsePath = $paths->getPath('/dummyitem/nooutput');
        $this->assertEquals(new Operation(
            'postDummyItemWithoutOutput',
            ['Dummy'],
            [
                '201' => new Response(
                    'Dummy resource created',
                    new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject([])),
                    ]),
                    null,
                    new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '400' => new Response(
                    'Invalid input',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
                '422' => new Response(
                    'Unprocessable entity',
                    content: new \ArrayObject(['application/problem+json' => new MediaType(schema: new \ArrayObject(['$ref' => '#/components/schemas/Error']))]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
            ],
            'Creates a Dummy resource.',
            'Creates a Dummy resource.',
            null,
            [],
            new RequestBody(
                'The new Dummy resource',
                content: new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/Dummy.jsonld'])),
                ]),
                required: true
            )
        ), $emptyResponsePath->getPost());

        $parameter = $paths->getPath('/uri_variable_uuid/{id}')->getGet()->getParameters()[0];
        $this->assertEquals(['type' => 'string', 'format' => 'uuid'], $parameter->getSchema());

        $parameter = $paths->getPath('/parameters')->getPut()->getParameters()[0];
        $this->assertEquals(['type' => 'string', 'format' => 'uuid'], $parameter->getSchema());
        $this->assertEquals('header', $parameter->getIn());
        $this->assertEquals('hi', $parameter->getDescription());

        $this->assertEquals(new Operation(
            'getDummyCollectionWithErrors',
            ['Dummy'],
            [
                '200' => new Response('Dummy collection', new \ArrayObject([
                    'application/ld+json' => new MediaType(new \ArrayObject([
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/Dummy.OutputDto.jsonld'],
                    ])),
                ])),
                '418' => new Response(
                    'A Teapot Exception',
                    new \ArrayObject([
                        'application/problem+json' => new MediaType(new \ArrayObject([
                            '$ref' => '#/components/schemas/DummyErrorResource',
                        ])),
                    ]),
                    links: new \ArrayObject(['getDummyItem' => new Model\Link('getDummyItem', new \ArrayObject(['id' => '$response.body#/id']), null, 'This is a dummy')])
                ),
            ],
            'Retrieves the collection of Dummy resources.',
            'Retrieves the collection of Dummy resources.',
            null,
            [
                new Parameter('page', 'query', 'The collection page number', false, false, null, [
                    'type' => 'integer',
                    'default' => 1,
                    'minimum' => 1,
                ]),
                new Parameter('itemsPerPage', 'query', 'The number of items per page', false, false, null, [
                    'type' => 'integer',
                    'default' => 30,
                    'minimum' => 0,
                ]),
                new Parameter('pagination', 'query', 'Enable or disable pagination', false, false, null, [
                    'type' => 'boolean',
                ]),
            ],
        ), $paths->getPath('/erroredDummies')->getGet());

        $diamondsGetPath = $paths->getPath('/diamonds');
        $diamondGetOperation = $diamondsGetPath->getGet();
        $diamondGetResponses = $diamondGetOperation->getResponses();

        $this->assertNotNull($diamondGetOperation);
        $this->assertArrayHasKey('403', $diamondGetResponses);
        $this->assertSame('Forbidden', $diamondGetResponses['403']->getDescription());

        $diamondsPutPath = $paths->getPath('/diamond/{id}');
        $diamondPutOperation = $diamondsPutPath->getPut();
        $diamondPutResponses = $diamondPutOperation->getResponses();

        $this->assertNotNull($diamondPutOperation);
        $this->assertArrayNotHasKey('403', $diamondPutResponses);
    }

    public function testOperationTagsAcceptTagObjects(): void
    {
        $resourceNameCollectionFactory = $this->createMock(ResourceNameCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $propertyNameCollectionFactory = $this->createMock(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactory = $this->createMock(PropertyMetadataFactoryInterface::class);

        $candidateTag = new Tag(name: 'Candidate', description: 'Some description');
        $resourceCollectionMetadata = new ResourceMetadataCollection(Dummy::class, [(new ApiResource(operations: [
            (new Get())->withUriTemplate('/dummies/{id}')->withOpenapi(new OpenApiOperation(tags: [$candidateTag]))->withShortName('Dummy')->withName('api_dummies_get')->withRouteName('api_dummies_get'),
            (new GetCollection())->withUriTemplate('/dummies')->withOpenapi(new OpenApiOperation(tags: ['Plain', $candidateTag]))->withShortName('Dummy')->withName('api_dummies_get_collection')->withRouteName('api_dummies_get_collection'),
        ]))->withClass(Dummy::class)->withDescription('Dummy description')]);

        $resourceCollectionMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => Dummy::class === $resourceClass ? $resourceCollectionMetadata : new ResourceMetadataCollection($resourceClass, []));
        $resourceNameCollectionFactory->method('create')->willReturn(new ResourceNameCollection([Dummy::class]));
        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection([]));

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: new DefinitionNameFactory(),
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactory,
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            null,
            [],
            new Options('Test API', 'This is a test API.', '1.2.3'),
            new PaginationOptions(),
            null,
            ['json' => ['application/problem+json']]
        );

        $openApi = $factory->__invoke();
        $paths = $openApi->getPaths();

        $this->assertSame(['Candidate'], $paths->getPath('/dummies/{id}')->getGet()->getTags());
        $this->assertSame(['Plain', 'Candidate'], $paths->getPath('/dummies')->getGet()->getTags());

        $tags = [];
        foreach ($openApi->getTags() as $tag) {
            $tags[$tag->getName()] = $tag->getDescription();
        }
        $this->assertSame(['Candidate' => 'Some description', 'Plain' => 'Dummy description'], $tags);
    }

    public function testGetExtensionPropertiesWithFalseValue(): void
    {
        $resourceNameCollectionFactory = $this->createMock(ResourceNameCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $propertyNameCollectionFactory = $this->createMock(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactory = $this->createMock(PropertyMetadataFactoryInterface::class);
        $definitionNameFactory = new DefinitionNameFactory();

        $resourceCollectionMetadata = new ResourceMetadataCollection(Dummy::class, [(new ApiResource(operations: [
            (new Get())->withOpenapi(true)->withShortName('Dummy')->withName('api_dummies_get_collection')->withRouteName('api_dummies_get_collection'),
        ]))->withClass(Dummy::class)]);

        $resourceCollectionMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => match ($resourceClass) {
                default => new ResourceMetadataCollection($resourceClass, []),
                Dummy::class => $resourceCollectionMetadata,
            });

        $resourceNameCollectionFactory->expects($this->once())
            ->method('create')
            ->willReturn(new ResourceNameCollection([Dummy::class]));

        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection([]));

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: $definitionNameFactory,
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactory,
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            null,
            [],
            new Options('Test API', 'This is a test API.', '1.2.3'),
            new PaginationOptions(),
            null,
            ['json' => ['application/problem+json']]
        );

        $openApi = $factory->__invoke();
    }

    public function testMetadataParameterInOpenApiOperationParametersThrows(): void
    {
        $resourceNameCollectionFactory = $this->createMock(ResourceNameCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $propertyNameCollectionFactory = $this->createMock(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactory = $this->createMock(PropertyMetadataFactoryInterface::class);
        $definitionNameFactory = new DefinitionNameFactory();

        $resourceCollectionMetadata = new ResourceMetadataCollection(Dummy::class, [(new ApiResource(operations: [
            (new GetCollection())
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('api_dummies_get_collection')
                ->withUriTemplate('/dummies')
                ->withOpenapi(new Operation(parameters: [new QueryParameter(key: 'bar')])),
        ]))->withClass(Dummy::class)]);

        $resourceCollectionMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => match ($resourceClass) {
                default => new ResourceMetadataCollection($resourceClass, []),
                Dummy::class => $resourceCollectionMetadata,
            });

        $resourceNameCollectionFactory->expects($this->once())
            ->method('create')
            ->willReturn(new ResourceNameCollection([Dummy::class]));

        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection([]));

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: $definitionNameFactory,
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactory,
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            null,
            [],
            new Options('Test API', 'This is a test API.', '1.2.3'),
            new PaginationOptions(),
            null,
            ['json' => ['application/problem+json']]
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(Parameter::class);

        $factory->__invoke();
    }

    public function testForbiddenResponseForEverySecurityOption(): void
    {
        $resourceNameCollectionFactory = $this->createStub(ResourceNameCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->method('create')->willReturn(new ApiProperty());

        $post = (new Post())->withClass(Dummy::class)->withShortName('Dummy')->withInputFormats(self::OPERATION_FORMATS['input_formats'])->withOutputFormats(self::OPERATION_FORMATS['output_formats']);
        $resourceCollectionMetadata = new ResourceMetadataCollection(Dummy::class, [(new ApiResource(operations: [
            'postDenormalize' => $post->withName('post_denormalize')->withUriTemplate('/post-denormalize')->withSecurityPostDenormalize('is_granted("ROLE_ADMIN")'),
            'postValidation' => $post->withName('post_validation')->withUriTemplate('/post-validation')->withSecurityPostValidation('is_granted("ROLE_ADMIN")'),
            'parameter' => $post->withName('parameter')->withUriTemplate('/parameter')->withParameters(['q' => new QueryParameter(key: 'q', security: 'is_granted("ROLE_ADMIN")')]),
            'policy' => $post->withName('policy')->withUriTemplate('/policy')->withPolicy('create'),
            'link' => $post->withName('link')->withUriTemplate('/link/{id}')->withUriVariables(['id' => new Link(fromClass: Dummy::class, identifiers: ['id'], security: 'is_granted("ROLE_ADMIN")')]),
            'noSecurity' => $post->withName('no_security')->withUriTemplate('/no-security'),
        ]))->withClass(Dummy::class)]);

        $resourceCollectionMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => match ($resourceClass) {
                default => new ResourceMetadataCollection($resourceClass, []),
                Dummy::class => $resourceCollectionMetadata,
            });
        $resourceNameCollectionFactory->method('create')->willReturn(new ResourceNameCollection([Dummy::class]));
        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection([]));

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: new DefinitionNameFactory(),
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactory,
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            null,
            [],
            new Options('Test API', 'This is a test API.', '1.2.3'),
            new PaginationOptions(),
            null,
            ['json' => ['application/problem+json']]
        );

        $paths = $factory->__invoke()->getPaths();

        $this->assertArrayHasKey('403', $paths->getPath('/post-denormalize')->getPost()->getResponses());
        $this->assertArrayHasKey('403', $paths->getPath('/post-validation')->getPost()->getResponses());
        $this->assertArrayHasKey('403', $paths->getPath('/parameter')->getPost()->getResponses());
        $this->assertArrayHasKey('403', $paths->getPath('/policy')->getPost()->getResponses());
        $this->assertArrayHasKey('403', $paths->getPath('/link/{id}')->getPost()->getResponses());
        $this->assertArrayNotHasKey('403', $paths->getPath('/no-security')->getPost()->getResponses());
    }

    public function testStringFilterWithUserDescriptionOverridesFilterDescription(): void
    {
        $filterLocator = $this->createStub(ContainerInterface::class);
        $filterLocator->method('has')->willReturnMap([['f1', true]]);
        $filterLocator->method('get')->willReturnMap([['f1', new DummyFilter([
            'name' => ['property' => 'name', 'type' => 'string', 'required' => true, 'strategy' => 'exact'],
        ])]]);

        $parameters = $this->getGeneratedQueryParameters(
            ['name' => new QueryParameter(filter: 'f1', description: 'User description wins')],
            $filterLocator,
        );

        $this->assertSame('User description wins', $this->getParameterByName($parameters, 'name')->getDescription());
    }

    public function testStringFilterWithUserOpenApiOverridesFilterOpenApi(): void
    {
        $filterLocator = $this->createStub(ContainerInterface::class);
        $filterLocator->method('has')->willReturnMap([['f2', true]]);
        $filterLocator->method('get')->willReturnMap([['f2', new DummyFilter([
            'name' => ['property' => 'name', 'type' => 'string'],
        ])]]);

        $parameters = $this->getGeneratedQueryParameters(
            ['name' => new QueryParameter(filter: 'f2', openApi: new Parameter(name: 'name', in: 'query', description: 'User OpenApi description', deprecated: true, example: 'foo'))],
            $filterLocator,
        );

        $parameter = $this->getParameterByName($parameters, 'name');
        $this->assertSame('User OpenApi description', $parameter->getDescription());
        $this->assertTrue($parameter->getDeprecated());
        $this->assertSame('foo', $parameter->getExample());
        $this->assertSame(['type' => 'string'], $parameter->getSchema());
    }

    public function testStringFilterNotImplementingFilterInterfaceIsSkipped(): void
    {
        $filter = new class implements OpenApiParameterFilterInterface {
            public function getOpenApiParameters(MetadataParameter $parameter): Parameter|array|null
            {
                return null;
            }
        };

        $filterLocator = $this->createMock(ContainerInterface::class);
        $filterLocator->expects($this->atLeastOnce())->method('has')->with('f3notfilterinterface')->willReturn(true);
        $filterLocator->expects($this->atLeastOnce())->method('get')->with('f3notfilterinterface')->willReturn($filter);

        $parameters = $this->getGeneratedQueryParameters(
            ['name' => new QueryParameter(filter: 'f3notfilterinterface', openApi: new Parameter(name: 'name', in: 'query', description: 'From user openApi'))],
            $filterLocator,
        );

        $this->assertSame('From user openApi', $this->getParameterByName($parameters, 'name')->getDescription());
    }

    public function testFilterInstanceWithUserMetadataStillHonoured(): void
    {
        $parameters = $this->getGeneratedQueryParameters([
            'foo' => new QueryParameter(
                filter: new DummyFilter(['foo' => ['property' => 'foo', 'type' => 'string']]),
                description: 'Instance filter description',
                openApi: new Parameter(name: 'foo', in: 'query', description: 'Instance filter openapi override'),
            ),
        ], null);

        $this->assertSame('Instance filter openapi override', $this->getParameterByName($parameters, 'foo')->getDescription());
    }

    public function testStringFilterFanOutOnlyOverridesTheMatchingGeneratedParameter(): void
    {
        $filterLocator = $this->createStub(ContainerInterface::class);
        $filterLocator->method('has')->willReturnMap([['f4fanout', true]]);
        $filterLocator->method('get')->willReturnMap([['f4fanout', new DummyFilter([
            'name' => ['property' => 'name', 'type' => 'string'],
            'description' => ['property' => 'description', 'type' => 'string'],
        ])]]);

        $parameters = $this->getGeneratedQueryParameters(
            ['order[name]' => new QueryParameter(filter: 'f4fanout', property: 'name', description: 'Fan-out matched description')],
            $filterLocator,
        );

        $this->assertSame('Fan-out matched description', $this->getParameterByName($parameters, 'order[name]')->getDescription());
        $this->assertSame('', $this->getParameterByName($parameters, 'description')->getDescription());
    }

    public function testStringFilterWithoutUserMetadataIsUnchanged(): void
    {
        $filterLocator = $this->createStub(ContainerInterface::class);
        $filterLocator->method('has')->willReturnMap([['f5nometa', true]]);
        $filterLocator->method('get')->willReturnMap([['f5nometa', new DummyFilter([
            'name' => ['property' => 'name', 'type' => 'string'],
        ])]]);

        $parameters = $this->getGeneratedQueryParameters(
            ['name' => new QueryParameter(filter: 'f5nometa')],
            $filterLocator,
        );

        $parameter = $this->getParameterByName($parameters, 'name');
        $this->assertSame('', $parameter->getDescription());
        $this->assertSame(['type' => 'string'], $parameter->getSchema());
    }

    /**
     * Fan-out with no name match: a generic, non property-templated QueryParameter cannot be matched to any of the
     * filter's generated parameter names, so its user metadata is silently ignored. See OpenApiFactoryTest report.
     */
    public function testStringFilterFanOutWithNoMatchLeavesGeneratedParametersUntouched(): void
    {
        $filterLocator = $this->createStub(ContainerInterface::class);
        $filterLocator->method('has')->willReturnMap([['f6nomatch', true]]);
        $filterLocator->method('get')->willReturnMap([['f6nomatch', new DummyFilter([
            'name' => ['property' => 'name', 'type' => 'string'],
            'description' => ['property' => 'description', 'type' => 'string'],
        ])]]);

        $parameters = $this->getGeneratedQueryParameters(
            ['search' => new QueryParameter(filter: 'f6nomatch', description: 'Should NOT apply, no matching name')],
            $filterLocator,
        );

        $this->assertSame('', $this->getParameterByName($parameters, 'name')->getDescription());
        $this->assertSame('', $this->getParameterByName($parameters, 'description')->getDescription());
    }

    public function testFilterlessArrayQueryParameterHonoursCastToArray(): void
    {
        $resourceNameCollectionFactory = $this->createMock(ResourceNameCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $propertyNameCollectionFactory = $this->createMock(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactory = $this->createMock(PropertyMetadataFactoryInterface::class);
        $definitionNameFactory = new DefinitionNameFactory();

        $arraySchema = ['type' => 'array', 'items' => ['type' => 'string']];

        $resourceCollectionMetadata = new ResourceMetadataCollection(Dummy::class, [(new ApiResource(operations: [
            'castTrue' => (new GetCollection(paginationEnabled: false))
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('cast_true')
                ->withUriTemplate('/cast-true')
                ->withParameters(['ids' => new QueryParameter(key: 'ids', schema: $arraySchema, castToArray: true)]),
            'castFalse' => (new GetCollection(paginationEnabled: false))
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('cast_false')
                ->withUriTemplate('/cast-false')
                ->withParameters(['ids' => new QueryParameter(key: 'ids', schema: $arraySchema, castToArray: false)]),
            'castNull' => (new GetCollection(paginationEnabled: false))
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('cast_null')
                ->withUriTemplate('/cast-null')
                ->withParameters(['ids' => new QueryParameter(key: 'ids', schema: $arraySchema)]),
            'scalarQuery' => (new GetCollection(paginationEnabled: false))
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('scalar_query')
                ->withUriTemplate('/scalar-query')
                ->withParameters(['name' => new QueryParameter(key: 'name', schema: ['type' => 'string'])]),
            'arrayHeader' => (new GetCollection(paginationEnabled: false))
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('array_header')
                ->withUriTemplate('/array-header')
                ->withParameters(['ids' => new HeaderParameter(key: 'ids', schema: $arraySchema)]),
            'linkParameterGuard' => (new GetCollection(paginationEnabled: false))
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('link_parameter_guard')
                ->withUriTemplate('/link-parameter-guard')
                ->withParameters(['foobar' => new QueryParameter(key: 'foobar', schema: $arraySchema, openApi: [
                    new Parameter(name: 'foobar', in: 'query', schema: $arraySchema),
                    new Parameter(name: 'foobar[]', in: 'query', style: 'deepObject', explode: true, schema: $arraySchema),
                ])]),
        ]))->withClass(Dummy::class)]);

        $resourceCollectionMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => match ($resourceClass) {
                default => new ResourceMetadataCollection($resourceClass, []),
                Dummy::class => $resourceCollectionMetadata,
            });

        $resourceNameCollectionFactory->method('create')->willReturn(new ResourceNameCollection([Dummy::class]));

        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection([]));

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: $definitionNameFactory,
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactory,
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            null,
            [],
            new Options('Test API', 'This is a test API.', '1.2.3'),
            new PaginationOptions(),
            null,
            ['json' => ['application/problem+json']]
        );

        $openApi = $factory->__invoke();

        $castTrueParameters = $openApi->getPaths()->getPath('/cast-true')->getGet()->getParameters();
        $this->assertCount(1, $castTrueParameters);
        $this->assertSame('ids[]', $castTrueParameters[0]->getName());
        $this->assertTrue($castTrueParameters[0]->canExplode());
        $this->assertSame('form', $castTrueParameters[0]->getStyle());
        $this->assertSame($arraySchema, $castTrueParameters[0]->getSchema());

        $castFalseParameters = $openApi->getPaths()->getPath('/cast-false')->getGet()->getParameters();
        $this->assertCount(1, $castFalseParameters);
        $this->assertSame('ids', $castFalseParameters[0]->getName());
        $this->assertSame($arraySchema, $castFalseParameters[0]->getSchema());

        $castNullParameters = $openApi->getPaths()->getPath('/cast-null')->getGet()->getParameters();
        $this->assertCount(1, $castNullParameters);
        $this->assertSame('ids[]', $castNullParameters[0]->getName());
        $this->assertTrue($castNullParameters[0]->canExplode());
        $this->assertSame('form', $castNullParameters[0]->getStyle());
        $this->assertSame($arraySchema, $castNullParameters[0]->getSchema());

        $scalarQueryParameters = $openApi->getPaths()->getPath('/scalar-query')->getGet()->getParameters();
        $this->assertCount(1, $scalarQueryParameters);
        $this->assertSame('name', $scalarQueryParameters[0]->getName());
        $this->assertSame(['type' => 'string'], $scalarQueryParameters[0]->getSchema());

        $arrayHeaderParameters = $openApi->getPaths()->getPath('/array-header')->getGet()->getParameters();
        $this->assertCount(1, $arrayHeaderParameters);
        $this->assertSame('ids', $arrayHeaderParameters[0]->getName());
        $this->assertSame('header', $arrayHeaderParameters[0]->getIn());
        $this->assertSame($arraySchema, $arrayHeaderParameters[0]->getSchema());

        $linkParameterGuardParameters = $openApi->getPaths()->getPath('/link-parameter-guard')->getGet()->getParameters();
        $this->assertCount(1, array_filter($linkParameterGuardParameters, static fn (Parameter $parameter): bool => 'foobar' === $parameter->getName()));
        $this->assertCount(1, array_filter($linkParameterGuardParameters, static fn (Parameter $parameter): bool => 'foobar[]' === $parameter->getName()));
    }

    public function testPageParameterHasAMinimum(): void
    {
        $page = $this->getParameterByName($this->getGeneratedQueryParameters([], null), 'page');

        $this->assertSame(['type' => 'integer', 'default' => 1, 'minimum' => 1], $page->getSchema());
    }

    public function testFilterlessArrayQueryParameterWithBracketKeyIsNotSuffixedTwice(): void
    {
        $arraySchema = ['type' => 'array', 'items' => ['type' => 'string']];

        foreach ([null, true, false] as $castToArray) {
            $parameters = $this->getGeneratedQueryParameters(
                ['status[]' => new QueryParameter(key: 'status[]', schema: $arraySchema, castToArray: $castToArray)],
                null,
            );

            $statusParameters = array_values(array_filter($parameters, static fn (Parameter $parameter): bool => str_starts_with($parameter->getName(), 'status')));

            $this->assertCount(1, $statusParameters, \sprintf('castToArray: %s', var_export($castToArray, true)));
            $this->assertSame('status[]', $statusParameters[0]->getName());
            $this->assertSame($arraySchema, $statusParameters[0]->getSchema());
            $this->assertCount(0, array_filter($parameters, static fn (Parameter $parameter): bool => 'status[][]' === $parameter->getName()));
        }
    }

    public function testQueryParameterDefaultIsDocumented(): void
    {
        $parameters = $this->getGeneratedQueryParameters([
            'itemsCount' => new QueryParameter(key: 'itemsCount', schema: ['type' => 'integer'], default: 10),
            'sort' => new QueryParameter(key: 'sort', default: 'asc'),
        ], null);

        $this->assertSame(['type' => 'integer', 'default' => 10], $this->getParameterByName($parameters, 'itemsCount')->getSchema());
        $this->assertSame(['type' => 'string', 'default' => 'asc'], $this->getParameterByName($parameters, 'sort')->getSchema());
    }

    public function testHeaderParameterDefaultIsDocumented(): void
    {
        $parameters = $this->getGeneratedQueryParameters([
            'X-Items-Count' => new HeaderParameter(key: 'X-Items-Count', schema: ['type' => 'integer'], default: 10),
        ], null);

        $parameter = $this->getParameterByName($parameters, 'X-Items-Count');
        $this->assertSame('header', $parameter->getIn());
        $this->assertSame(['type' => 'integer', 'default' => 10], $parameter->getSchema());
    }

    public function testParameterSchemaDefaultIsKept(): void
    {
        $parameters = $this->getGeneratedQueryParameters([
            'itemsCount' => new QueryParameter(key: 'itemsCount', schema: ['type' => 'integer', 'default' => 5], default: 10),
        ], null);

        $this->assertSame(['type' => 'integer', 'default' => 5], $this->getParameterByName($parameters, 'itemsCount')->getSchema());
    }

    public function testDeleteOperationWithDeserializeDocumentsRequestBody(): void
    {
        $resourceNameCollectionFactory = $this->createMock(ResourceNameCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $propertyNameCollectionFactory = $this->createMock(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactory = $this->createMock(PropertyMetadataFactoryInterface::class);
        $definitionNameFactory = new DefinitionNameFactory();

        $resourceCollectionMetadata = new ResourceMetadataCollection(Dummy::class, [(new ApiResource(operations: [
            'deleteWithBody' => (new Delete())
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('delete_with_body')
                ->withUriTemplate('/dummies/{id}')
                ->withInputFormats(self::OPERATION_FORMATS['input_formats'])
                ->withOutputFormats(self::OPERATION_FORMATS['output_formats'])
                ->withInput(['class' => OutputDto::class])
                ->withDeserialize(true),
            'deletePlain' => (new Delete())
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('delete_plain')
                ->withUriTemplate('/dummies/{id}/plain')
                ->withInputFormats(self::OPERATION_FORMATS['input_formats'])
                ->withOutputFormats(self::OPERATION_FORMATS['output_formats']),
        ]))->withClass(Dummy::class)]);

        $resourceCollectionMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => match ($resourceClass) {
                default => new ResourceMetadataCollection($resourceClass, []),
                Dummy::class => $resourceCollectionMetadata,
            });

        $resourceNameCollectionFactory->method('create')->willReturn(new ResourceNameCollection([Dummy::class]));

        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection([]));

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: $definitionNameFactory,
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactory,
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            null,
            [],
            new Options('Test API', 'This is a test API.', '1.2.3'),
            new PaginationOptions(),
            null,
            ['json' => ['application/problem+json']]
        );

        $openApi = $factory->__invoke();

        $deleteWithBody = $openApi->getPaths()->getPath('/dummies/{id}')->getDelete();
        $this->assertNotNull($deleteWithBody->getRequestBody());
        $content = $deleteWithBody->getRequestBody()->getContent();
        $schema = $content['application/ld+json']->getSchema();
        $this->assertNotEmpty($schema);
        $this->assertArrayHasKey('$ref', (array) $schema);
        $this->assertStringContainsString('OutputDto', $schema['$ref']);

        $deletePlain = $openApi->getPaths()->getPath('/dummies/{id}/plain')->getDelete();
        $this->assertNull($deletePlain->getRequestBody());

        $plainOperation = $resourceCollectionMetadata->getOperation('delete_plain');
        $plainInputSchema = $schemaFactory->buildSchema(Dummy::class, 'jsonld', Schema::TYPE_INPUT, $plainOperation);
        $this->assertArrayNotHasKey('$ref', $plainInputSchema->getArrayCopy(false));
        $this->assertCount(0, $plainInputSchema->getDefinitions());
    }

    public function testUriVariableAbsentFromPathIsSkipped(): void
    {
        $openApi = $this->createOpenApiForOperations([
            (new Get())
                ->withUriTemplate('/things/fixed/{id}')
                ->withUriVariables([
                    'kind' => new Link(fromClass: Dummy::class, identifiers: ['kind']),
                    'id' => new Link(fromClass: Dummy::class, identifiers: ['id']),
                ])
                ->withShortName('Dummy')
                ->withName('things_fixed_get'),
        ]);

        $parameters = $openApi->getPaths()->getPath('/things/fixed/{id}')->getGet()->getParameters();

        $this->assertSame(['id'], array_map(static fn (Parameter $parameter): string => $parameter->getName(), array_values(array_filter($parameters, static fn (Parameter $parameter): bool => 'path' === $parameter->getIn()))));
    }

    public function testUserDefinedUriTemplateIsDocumentedInsteadOfSharedRoutePathWhenOptedIn(): void
    {
        $routeCollection = new RouteCollection();
        $routeCollection->add('shared_route', new Route('/shared/{kind}'));
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($routeCollection);

        $operations = static fn (array $extraProperties): array => [
            (new Get())->withUriTemplate('/shared/a')->withRouteName('shared_route')->withShortName('Dummy')->withName('shared_a')->withExtraProperties($extraProperties),
            (new Get())->withUriTemplate('/shared/b')->withRouteName('shared_route')->withShortName('Dummy')->withName('shared_b')->withExtraProperties($extraProperties),
        ];

        $optedIn = $this->createOpenApiForOperations($operations(['user_defined_uri_template' => true, 'openapi_use_uri_template' => true]), $router);
        $this->assertSame(['/shared/a', '/shared/b'], array_keys($optedIn->getPaths()->getPaths()));

        $default = $this->createOpenApiForOperations($operations(['user_defined_uri_template' => true]), $router);
        $this->assertSame(['/shared/{kind}'], array_keys($default->getPaths()->getPaths()));
    }

    /**
     * @param HttpOperation[] $operations
     */
    private function createOpenApiForOperations(array $operations, ?RouterInterface $router = null): OpenApi
    {
        $resourceNameCollectionFactory = $this->createStub(ResourceNameCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->method('create')->willReturn(new ApiProperty());

        $resourceCollectionMetadata = new ResourceMetadataCollection(Dummy::class, [(new ApiResource(operations: $operations))->withClass(Dummy::class)]);

        $resourceCollectionMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => Dummy::class === $resourceClass ? $resourceCollectionMetadata : new ResourceMetadataCollection($resourceClass, []));
        $resourceNameCollectionFactory->method('create')->willReturn(new ResourceNameCollection([Dummy::class]));
        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection([]));

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: new DefinitionNameFactory(),
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactory,
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            null,
            [],
            new Options('Test API', 'This is a test API.', '1.2.3'),
            new PaginationOptions(),
            $router,
            ['json' => ['application/problem+json']]
        );

        return $factory->__invoke();
    }

    /**
     * @param Parameter[] $parameters
     */
    private function getParameterByName(array $parameters, string $name): Parameter
    {
        foreach ($parameters as $parameter) {
            if ($parameter->getName() === $name) {
                return $parameter;
            }
        }

        $this->fail(\sprintf('No OpenAPI parameter named "%s" was generated.', $name));
    }

    /**
     * @param array<string, MetadataParameter> $parameters
     *
     * @return Parameter[]
     */
    private function getGeneratedQueryParameters(array $parameters, ?ContainerInterface $filterLocator): array
    {
        $resourceNameCollectionFactory = $this->createMock(ResourceNameCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $propertyNameCollectionFactory = $this->createMock(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactory = $this->createMock(PropertyMetadataFactoryInterface::class);
        $definitionNameFactory = new DefinitionNameFactory();

        $resourceCollectionMetadata = new ResourceMetadataCollection(Dummy::class, [(new ApiResource(operations: [
            (new GetCollection())
                ->withClass(Dummy::class)
                ->withShortName('Dummy')
                ->withName('api_dummies_get_collection')
                ->withUriTemplate('/dummies')
                ->withParameters($parameters),
        ]))->withClass(Dummy::class)]);

        $resourceCollectionMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => match ($resourceClass) {
                default => new ResourceMetadataCollection($resourceClass, []),
                Dummy::class => $resourceCollectionMetadata,
            });

        $resourceNameCollectionFactory->expects($this->once())
            ->method('create')
            ->willReturn(new ResourceNameCollection([Dummy::class]));

        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection([]));

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: $definitionNameFactory,
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactory,
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            $filterLocator,
            [],
            new Options('Test API', 'This is a test API.', '1.2.3'),
            new PaginationOptions(),
            null,
            ['json' => ['application/problem+json']]
        );

        $openApi = $factory->__invoke();

        return $openApi->getPaths()->getPath('/dummies')->getGet()->getParameters() ?? [];
    }

    public function testInferUriVariableSchema(): void
    {
        $resourceNameCollectionFactory = $this->createStub(ResourceNameCollectionFactoryInterface::class);
        $resourceCollectionMetadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $definitionNameFactory = new DefinitionNameFactory();

        $resourceCollectionMetadata = new ResourceMetadataCollection(Dummy::class, [
            (new ApiResource(operations: [
                (new Get())
                    ->withClass(Dummy::class)
                    ->withShortName('Dummy')
                    ->withUriTemplate('/dummies/{id}')
                    ->withUriVariables([
                        'id' => (new Link())->withFromClass(Dummy::class)->withFromProperty('id')->withIdentifiers(['id']),
                    ]),
                (new Get())
                    ->withClass(Dummy::class)
                    ->withShortName('Dummy')
                    ->withUriTemplate('/dummies/uuid/{uuid}')
                    ->withUriVariables([
                        'uuid' => (new Link())->withFromClass(Dummy::class)->withFromProperty('uuid')->withIdentifiers(['uuid']),
                    ]),
                (new Get())
                    ->withClass(Dummy::class)
                    ->withShortName('Dummy')
                    ->withUriTemplate('/dummies/composite/{id}')
                    ->withUriVariables([
                        'id' => (new Link())->withFromClass(Dummy::class)->withFromProperty('id')->withIdentifiers(['id', 'other'])->withCompositeIdentifier(true),
                    ]),
                (new Get())
                    ->withClass(Dummy::class)
                    ->withShortName('Dummy')
                    ->withUriTemplate('/dummies/custom/{id}')
                    ->withUriVariables([
                        'id' => (new Link(schema: ['type' => 'number']))->withFromClass(Dummy::class)->withFromProperty('id')->withIdentifiers(['id']),
                    ]),
            ]))->withClass(Dummy::class),
        ]);

        $resourceCollectionMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => match ($resourceClass) {
                default => new ResourceMetadataCollection($resourceClass, []),
                Dummy::class => $resourceCollectionMetadata,
            });

        $resourceNameCollectionFactory
            ->method('create')
            ->willReturn(new ResourceNameCollection([Dummy::class]));

        $propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection(['id', 'uuid']));

        $propertyMetadataFactory
            ->method('create')
            ->willReturnCallback(static fn (string $resourceClass, string $property): ApiProperty => match ($property) {
                'id' => (new ApiProperty())->withIdentifier(true)->withSchema(['type' => 'integer', 'description' => 'Dummy ID', 'readOnly' => true]),
                'uuid' => (new ApiProperty())->withIdentifier(true)->withSchema(['type' => 'string', 'format' => 'uuid', 'description' => 'UUID']),
                default => new ApiProperty(),
            });

        $schemaFactory = new SchemaFactory(
            resourceMetadataFactory: $resourceCollectionMetadataFactory,
            propertyNameCollectionFactory: $propertyNameCollectionFactory,
            propertyMetadataFactory: $propertyMetadataFactory,
            nameConverter: new CamelCaseToSnakeCaseNameConverter(),
            definitionNameFactory: $definitionNameFactory,
        );

        $factory = new OpenApiFactory(
            $resourceNameCollectionFactory,
            $resourceCollectionMetadataFactory,
            $propertyNameCollectionFactory,
            $propertyMetadataFactory,
            $schemaFactory,
            null,
            [],
            new Options('Test API', 'This is a test API.', '1.2.3'),
            new PaginationOptions(),
            null,
            ['json' => ['application/problem+json']]
        );

        $openApi = $factory->__invoke();

        // Single integer identifier -> schema type: integer (type/format only)
        $idParam = $openApi->getPaths()->getPath('/dummies/{id}')->getGet()->getParameters()[0];
        $this->assertSame(['type' => 'integer'], $idParam->getSchema());

        // Single uuid identifier -> schema type: string, format: uuid
        $uuidParam = $openApi->getPaths()->getPath('/dummies/uuid/{uuid}')->getGet()->getParameters()[0];
        $this->assertSame(['type' => 'string', 'format' => 'uuid'], $uuidParam->getSchema());

        // Composite identifier -> schema type: string
        $compositeParam = $openApi->getPaths()->getPath('/dummies/composite/{id}')->getGet()->getParameters()[0];
        $this->assertSame(['type' => 'string'], $compositeParam->getSchema());

        // Custom schema on Link -> schema preserved
        $customParam = $openApi->getPaths()->getPath('/dummies/custom/{id}')->getGet()->getParameters()[0];
        $this->assertSame(['type' => 'number'], $customParam->getSchema());
    }
}
