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

namespace ApiPlatform\Tests\State;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Operation\Factory\OperationMetadataFactoryInterface;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Resource\Factory\NotExposedOperationResourceMetadataCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ViewResolverFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Resource\ViewResolver;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\State\Processor\RespondProcessor;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\RegisteredAccount;
use ApiPlatform\Tests\Fixtures\TestBundle\Dto\MappedOutputDto;
use ApiPlatform\Tests\Fixtures\TestBundle\Dto\OutputDto;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\Employee;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\MappedOutputEntity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class RespondProcessorTest extends TestCase
{
    use ProphecyTrait;

    public function testRedirectToOperation(): void
    {
        $canonicalUriTemplateRedirectingOperation = new Get(
            status: 302,
            class: Employee::class,
            extraProperties: [
                'canonical_uri_template' => '/canonical',
            ]
        );

        $alternateRedirectingResourceOperation = new Get(
            status: 308,
            class: Employee::class,
            extraProperties: [
                'is_alternate_resource_metadata' => true,
            ]
        );

        $alternateResourceOperation = new Get(
            class: Employee::class,
            extraProperties: [
                'is_alternate_resource_metadata' => true,
            ]
        );

        $operationMetadataFactory = $this->prophesize(OperationMetadataFactoryInterface::class);
        $operationMetadataFactory
            ->create('/canonical', Argument::type('array'))
            ->shouldBeCalledOnce()
            ->willReturn(new Get(uriTemplate: '/canonical'));

        $iriConverter = $this->prophesize(IriConverterInterface::class);
        $iriConverter
            ->getIriFromResource(Argument::cetera())
            ->will(static function (array $args): string {
                return ($args[2] ?? null)?->getUriTemplate() ?? '/default';
            });

        $respondProcessor = new RespondProcessor($iriConverter->reveal(), null, $operationMetadataFactory->reveal());

        $response = $respondProcessor->process('content', $canonicalUriTemplateRedirectingOperation, context: [
            'request' => new Request(),
            'original_data' => new Employee(),
        ]);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/canonical', $response->headers->get('Location'));

        $response = $respondProcessor->process('content', $alternateRedirectingResourceOperation, context: [
            'request' => new Request(),
            'original_data' => new Employee(),
        ]);

        $this->assertSame(308, $response->getStatusCode());
        $this->assertSame('/default', $response->headers->get('Location'));

        $response = $respondProcessor->process('content', $alternateResourceOperation, context: [
            'request' => new Request(),
            'original_data' => new Employee(),
        ]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($response->headers->get('Location'));
    }

    public function testAddsExceptionHeaders(): void
    {
        $operation = new Get();

        $respondProcessor = new RespondProcessor();
        $req = new Request();
        $req->attributes->set('exception', new TooManyRequestsHttpException(32));
        $response = $respondProcessor->process('content', new Get(), context: [
            'request' => $req,
        ]);

        $this->assertSame('32', $response->headers->get('retry-after'));
    }

    public function testAddsHeaders(): void
    {
        $operation = new Get(headers: ['foo' => 'bar']);

        $respondProcessor = new RespondProcessor();
        $req = new Request();
        $response = $respondProcessor->process('content', $operation, context: [
            'request' => $req,
        ]);

        $this->assertSame('bar', $response->headers->get('foo'));
    }

    public function testSunsetHeaderIsAnHttpDate(): void
    {
        $operation = new Get(sunset: '2050-07-01T10:00:00+02:00');

        $response = (new RespondProcessor())->process('content', $operation, context: [
            'request' => new Request(),
        ]);

        $this->assertSame('Fri, 01 Jul 2050 08:00:00 GMT', $response->headers->get('Sunset'));
    }

    public function testAddsLinkedDataPlatformHeaders(): void
    {
        $getOperation = new Get(uriTemplate: '/employees/{id}', class: Employee::class);
        $postOperation = new Post(uriTemplate: '/employees/{id}', class: Employee::class, outputFormats: ['jsonld' => ['application/ld+json']]);

        $resourceClassResolver = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolver->isResourceClass(Employee::class)->willReturn(true);

        $resourceMetadataCollectionFactory = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactory->create(Employee::class)->willReturn(new ResourceMetadataCollection(Employee::class, [
            new ApiResource(operations: [
                'get' => $getOperation,
                'post' => $postOperation,
            ]),
        ]));

        $respondProcessor = new RespondProcessor(
            null,
            $resourceClassResolver->reveal(),
            null,
            $resourceMetadataCollectionFactory->reveal()
        );

        $req = new Request();
        $response = $respondProcessor->process('content', $getOperation, context: [
            'request' => $req,
        ]);

        $this->assertSame('OPTIONS, HEAD, GET, POST', $response->headers->get('Allow'));
        $this->assertSame('application/ld+json', $response->headers->get('Accept-Post'));
    }

    public function testDoesNotAdvertiseHeadWithoutGetOperation(): void
    {
        $postOperation = new Post(uriTemplate: '/employees', class: Employee::class);

        $resourceClassResolver = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolver->isResourceClass(Employee::class)->willReturn(true);

        $resourceMetadataCollectionFactory = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactory->create(Employee::class)->willReturn(new ResourceMetadataCollection(Employee::class, [
            new ApiResource(operations: [
                'post' => $postOperation,
            ]),
        ]));

        $respondProcessor = new RespondProcessor(
            null,
            $resourceClassResolver->reveal(),
            null,
            $resourceMetadataCollectionFactory->reveal()
        );

        $response = $respondProcessor->process('content', $postOperation, context: [
            'request' => new Request(),
        ]);

        $this->assertNotNull($response->headers->get('Allow'));
        $this->assertStringNotContainsString('HEAD', $response->headers->get('Allow'));
    }

    public function testDynamicResponseStatusFromRequestAttribute(): void
    {
        $operation = new Post(class: Employee::class);

        $respondProcessor = new RespondProcessor();

        $req = new Request([], [], ['_api_response_status' => 200]);
        $req->setMethod('POST');
        $response = $respondProcessor->process('content', $operation, context: [
            'request' => $req,
            'original_data' => new Employee(),
        ]);

        $this->assertSame(200, $response->getStatusCode());

        $req = new Request();
        $req->setMethod('POST');
        $response = $respondProcessor->process('content', $operation, context: [
            'request' => $req,
            'original_data' => new Employee(),
        ]);

        $this->assertSame(201, $response->getStatusCode());
    }

    public function testDoesNotSetContentTypeWhenOutputIsFalse(): void
    {
        $operation = new Post(class: Employee::class, output: ['class' => null], status: 204);

        $respondProcessor = new RespondProcessor();

        $req = new Request();
        $req->setMethod('POST');
        $response = $respondProcessor->process(null, $operation, context: [
            'request' => $req,
            'original_data' => new Employee(),
        ]);

        $this->assertSame(204, $response->getStatusCode());
        $this->assertFalse($response->headers->has('Content-Type'));
    }

    public function testDoesNotSetContentTypeWhenOutputIsFalseWithCreatedStatus(): void
    {
        $operation = new Post(class: Employee::class, output: ['class' => null], status: 201);

        $respondProcessor = new RespondProcessor();

        $req = new Request();
        $req->setMethod('POST');
        $response = $respondProcessor->process(null, $operation, context: [
            'request' => $req,
            'original_data' => new Employee(),
        ]);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertFalse($response->headers->has('Content-Type'));
    }

    public function testDoesNotSetContentTypeOnBodylessStatusCodes(): void
    {
        $operation = new Delete(class: Employee::class);

        $respondProcessor = new RespondProcessor();

        $req = new Request();
        $req->setMethod('DELETE');
        $response = $respondProcessor->process(null, $operation, context: [
            'request' => $req,
        ]);

        $this->assertSame(204, $response->getStatusCode());
        $this->assertFalse($response->headers->has('Content-Type'));
    }

    public function testKeepsContentTypeForOperationWithoutOutputAndClass(): void
    {
        $operation = new Get(outputFormats: ['jsonld' => ['application/ld+json']], serialize: false, read: true);

        $respondProcessor = new RespondProcessor();

        $req = new Request();
        $req->setRequestFormat('jsonld');
        $response = $respondProcessor->process('{"@context":{}}', $operation, context: [
            'request' => $req,
        ]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/ld+json', $response->headers->get('Content-Type'));
    }

    public function testDoesNotAddLinkedDataPlatformHeadersWithoutFactory(): void
    {
        $operation = new Get(uriTemplate: '/employees/{id}', class: Employee::class);

        $resourceClassResolver = $this->prophesize(ResourceClassResolverInterface::class);
        $resourceClassResolver->isResourceClass(Employee::class)->willReturn(true);

        $respondProcessor = new RespondProcessor(
            null,
            $resourceClassResolver->reveal(),
            null,
            null // No ResourceMetadataCollectionFactory
        );

        $req = new Request();
        $response = $respondProcessor->process('content', $operation, context: [
            'request' => $req,
        ]);

        $this->assertNull($response->headers->get('Allow'));
        $this->assertNull($response->headers->get('Accept-Post'));
    }

    public function testAnotherResourceIsNotTheResponseResourceWithoutResourceMetadata(): void
    {
        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(true);

        $iriConverter = $this->createMock(IriConverterInterface::class);
        $iriConverter->expects($this->never())->method('getIriFromResource');

        $request = new Request();
        $request->setMethod('POST');

        $response = (new RespondProcessor($iriConverter, $resourceClassResolver))->process('content', new Post(class: Employee::class), context: [
            'request' => $request,
            'original_data' => new RegisteredAccount(1),
        ]);

        $this->assertNull($response->headers->get('Content-Location'));
    }

    #[DataProvider('provideResponseResource')]
    public function testContentLocationIsTheIriOfTheResponseResource(HttpOperation $operation, object $originalData, ?object $persistedData, int $expectedStatus, ?string $expectedIri): void
    {
        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturnCallback(static fn (string $class): bool => \in_array($class, [Employee::class, RegisteredAccount::class, MappedOutputDto::class, OutputDto::class], true));

        $resourceMetadataCollectionFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactory->method('create')->willReturnCallback(static fn (string $class): ResourceMetadataCollection => \in_array($class, [MappedOutputDto::class, OutputDto::class], true)
            ? new ResourceMetadataCollection($class, [new ApiResource(class: $class, operations: [new NotExposed(class: $class, uriTemplate: NotExposedOperationResourceMetadataCollectionFactory::$skolemUriTemplate)])], true)
            : new ResourceMetadataCollection($class));

        $iriConverter = $this->createMock(IriConverterInterface::class);
        $iriConverter->expects(null === $expectedIri ? $this->never() : $this->once())
            ->method('getIriFromResource')
            ->willReturnCallback(static fn (object $resource, int $referenceType, ?Operation $operation, array $context): string => '/'.(new \ReflectionClass($resource))->getShortName().($context ? '/'.array_key_first($context) : ''));

        $request = new Request();
        $request->setMethod($operation->getMethod());
        $request->setRequestFormat('jsonld');
        $request->attributes->set('persisted_data', $persistedData);

        $viewResolverFactory = $this->createStub(ViewResolverFactoryInterface::class);
        $viewResolverFactory->method('create')->willReturn(new ViewResolver([new Get(uriTemplate: '/employees/{id}', shortName: 'Employee', class: Employee::class), new Post(class: Employee::class, output: ['class' => MappedOutputDto::class], itemUriTemplate: '/employees/{id}', name: 'view')]));

        $response = (new RespondProcessor($iriConverter, $resourceClassResolver, resourceMetadataCollectionFactory: $resourceMetadataCollectionFactory, viewResolverFactory: $viewResolverFactory))->process('content', $operation, context: [
            'request' => $request,
            'original_data' => $originalData,
        ]);

        $this->assertSame($expectedStatus, $response->getStatusCode());
        $this->assertSame(null === $expectedIri ? null : $expectedIri.'.jsonld', $response->headers->get('Content-Location'));
        $this->assertSame('POST' === $operation->getMethod() ? $expectedIri : null, $response->headers->get('Location'));
    }

    public static function provideResponseResource(): iterable
    {
        yield 'operation resource' => [new Post(class: Employee::class), new Employee(), null, 201, '/Employee'];
        yield 'mapped operation resource' => [new Post(class: Employee::class), new Employee(), new MappedOutputEntity(), 201, '/Employee'];
        yield 'another resource' => [new Post(class: Employee::class), new RegisteredAccount(1), null, 201, '/RegisteredAccount'];
        yield 'another resource on a creating PUT' => [new Put(class: Employee::class, allowCreate: true), new RegisteredAccount(1), null, 201, '/RegisteredAccount'];
        yield 'output disabled' => [new Post(class: Employee::class, output: ['class' => null]), new Employee(), null, 201, null];
        yield 'not a resource' => [new Post(class: Employee::class), new \stdClass(), null, 201, null];
        yield 'view' => [new Post(class: Employee::class, output: ['class' => MappedOutputDto::class], itemUriTemplate: '/employees/{id}', name: 'view'), new MappedOutputDto(), null, 201, '/MappedOutputDto/item_uri_template'];
        yield 'mapped output' => [new Post(class: Employee::class, output: ['class' => MappedOutputDto::class]), new MappedOutputDto(), new MappedOutputEntity(), 201, '/MappedOutputEntity/force_resource_class'];
        yield 'mapped output that is another resource' => [new Post(class: Employee::class, output: ['class' => RegisteredAccount::class]), new RegisteredAccount(1), new MappedOutputEntity(), 201, '/RegisteredAccount'];
        yield 'output returned by the processor' => [new Post(class: Employee::class, output: ['class' => MappedOutputDto::class]), new MappedOutputDto(), null, 201, null];
        yield 'output of another operation' => [new Post(class: Employee::class, output: ['class' => MappedOutputDto::class]), new OutputDto(), null, 201, null];
    }
}
