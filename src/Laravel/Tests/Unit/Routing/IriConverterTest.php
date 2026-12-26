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

namespace ApiPlatform\Laravel\Tests\Unit\Routing;

use ApiPlatform\Laravel\Routing\IriConverter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\IdentifiersExtractorInterface;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Operation\Factory\OperationMetadataFactoryInterface;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\UriVariablesConverterInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\State\ProviderInterface;
use Illuminate\Database\Eloquent\Relations\Relation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Workbench\App\Models\Book;
use Workbench\App\Models\BookVariant;

class IriConverterTest extends TestCase
{
    public function testLocalCacheKeyDistinguishesItemAndCollectionForStringResource(): void
    {
        $collectionOpName = 'collection_op';
        $itemOpName = 'item_op';

        $collectionOp = (new GetCollection())->withName($collectionOpName)->withClass(Book::class);
        $itemOp = (new Get())->withName($itemOpName)->withClass(Book::class);

        $router = $this->createMock(RouterInterface::class);
        $router->expects($this->exactly(2))
            ->method('generate')
            ->willReturnCallback(function (string $routeName, array $params) use ($collectionOpName, $itemOpName): string {
                if ($collectionOpName === $routeName) {
                    return '/api/books';
                }
                if ($itemOpName === $routeName) {
                    return '/api/books/'.$params['id'];
                }
                $this->fail(\sprintf('Unexpected route name "%s".', $routeName));
            });

        $metadataCollection = new ResourceMetadataCollection(Book::class, [
            (new ApiResource())->withOperations(new Operations([
                $collectionOpName => $collectionOp,
                $itemOpName => $itemOp,
            ])),
        ]);

        $resourceMetadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactory->method('create')->willReturn($metadataCollection);

        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(true);

        $iriConverter = new IriConverter(
            $this->createStub(ProviderInterface::class),
            $this->createStub(OperationMetadataFactoryInterface::class),
            $router,
            $this->createStub(IdentifiersExtractorInterface::class),
            $resourceClassResolver,
            $resourceMetadataFactory,
        );

        $this->assertSame('/api/books', $iriConverter->getIriFromResource(
            Book::class,
            UrlGeneratorInterface::ABS_PATH,
            new GetCollection(),
        ));

        $this->assertSame('/api/books/1', $iriConverter->getIriFromResource(
            Book::class,
            UrlGeneratorInterface::ABS_PATH,
            new Get(),
            ['uri_variables' => ['id' => 1]],
        ));
    }

    public function testGetIriFromResourceWithoutOperationUsesTheLocalOperationCache(): void
    {
        $itemOpName = 'item_op';
        $itemOp = (new Get())->withName($itemOpName)->withClass(Book::class);

        $router = $this->createMock(RouterInterface::class);
        $router->expects($this->exactly(2))
            ->method('generate')
            ->with($itemOpName, ['id' => 1], UrlGeneratorInterface::ABS_PATH)
            ->willReturn('/api/books/1');

        $resourceMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactory->expects($this->once())
            ->method('create')
            ->with(Book::class)
            ->willReturn(new ResourceMetadataCollection(Book::class, [
                (new ApiResource())->withOperations(new Operations([$itemOpName => $itemOp])),
            ]));

        $iriConverter = $this->createIriConverter($router, $resourceMetadataFactory);

        $context = ['uri_variables' => ['id' => 1]];
        $this->assertSame('/api/books/1', $iriConverter->getIriFromResource(Book::class, UrlGeneratorInterface::ABS_PATH, null, $context));
        $this->assertSame('/api/books/1', $iriConverter->getIriFromResource(Book::class, UrlGeneratorInterface::ABS_PATH, null, $context));
    }

    public function testLocalOperationCacheDistinguishesItemAndCollectionAcrossCacheReads(): void
    {
        $collectionOpName = 'collection_op';
        $itemOpName = 'item_op';

        $collectionOp = (new GetCollection())->withName($collectionOpName)->withClass(Book::class);
        $itemOp = (new Get())->withName($itemOpName)->withClass(Book::class);

        $router = $this->createMock(RouterInterface::class);
        $router->expects($this->exactly(4))
            ->method('generate')
            ->willReturnCallback(function (string $routeName) use ($collectionOpName, $itemOpName): string {
                if ($collectionOpName === $routeName) {
                    return '/api/books';
                }
                if ($itemOpName === $routeName) {
                    return '/api/books/1';
                }
                $this->fail(\sprintf('Unexpected route name "%s".', $routeName));
            });

        $resourceMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactory->expects($this->exactly(2))
            ->method('create')
            ->with(Book::class)
            ->willReturn(new ResourceMetadataCollection(Book::class, [
                (new ApiResource())->withOperations(new Operations([
                    $collectionOpName => $collectionOp,
                    $itemOpName => $itemOp,
                ])),
            ]));

        $iriConverter = $this->createIriConverter($router, $resourceMetadataFactory);

        // Both forms use a string resource, so only the item/collection part of the key differs.
        $context = ['uri_variables' => ['id' => 1]];
        $this->assertSame('/api/books/1', $iriConverter->getIriFromResource(Book::class, UrlGeneratorInterface::ABS_PATH, null, $context));
        $this->assertSame('/api/books', $iriConverter->getIriFromResource(Book::class, UrlGeneratorInterface::ABS_PATH, new GetCollection()));
        $this->assertSame('/api/books/1', $iriConverter->getIriFromResource(Book::class, UrlGeneratorInterface::ABS_PATH, null, $context));
        $this->assertSame('/api/books', $iriConverter->getIriFromResource(Book::class, UrlGeneratorInterface::ABS_PATH, new GetCollection()));
    }

    public function testLocalOperationCacheKeyDistinguishesRelationFromModel(): void
    {
        $itemOpName = 'item_op';
        $itemOp = (new Get())->withName($itemOpName)->withClass(Book::class);

        $model = new BookVariant();
        $relation = $this->createStub(Relation::class);
        $relation->method('getRelated')->willReturn($model);

        $router = $this->createMock(RouterInterface::class);
        $router->expects($this->once())
            ->method('generate')
            ->with($itemOpName, ['id' => 1], UrlGeneratorInterface::ABS_PATH)
            ->willReturn('/api/books/1');

        $resourceMetadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactory->method('create')->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => Book::class === $resourceClass
            ? new ResourceMetadataCollection(Book::class, [
                (new ApiResource())->withOperations(new Operations([$itemOpName => $itemOp])),
            ])
            : new ResourceMetadataCollection($resourceClass));

        // BookVariant is not a resource, but it is an instance of one: only the model gets promoted to Book.
        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(true);
        $resourceClassResolver->method('getResourceClass')->willReturn(Book::class);

        $identifiersExtractor = $this->createStub(IdentifiersExtractorInterface::class);
        $identifiersExtractor->method('getIdentifiersFromItem')->willReturn(['id' => 1]);

        $decorated = $this->createStub(IriConverterInterface::class);
        $decorated->method('getIriFromResource')->willReturn('/api/.well-known/genid/1');

        $iriConverter = new IriConverter(
            $this->createStub(ProviderInterface::class),
            $this->createStub(OperationMetadataFactoryInterface::class),
            $router,
            $identifiersExtractor,
            $resourceClassResolver,
            $resourceMetadataFactory,
            $decorated,
        );

        $this->assertSame('/api/books/1', $iriConverter->getIriFromResource($model));
        $this->assertSame('/api/.well-known/genid/1', $iriConverter->getIriFromResource($relation));
    }

    private function createIriConverter(RouterInterface $router, ResourceMetadataCollectionFactoryInterface $resourceMetadataFactory): IriConverter
    {
        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturn(true);

        return new IriConverter(
            $this->createStub(ProviderInterface::class),
            $this->createStub(OperationMetadataFactoryInterface::class),
            $router,
            $this->createStub(IdentifiersExtractorInterface::class),
            $resourceClassResolver,
            $resourceMetadataFactory,
        );
    }

    public function testGetResourceFromIriWithoutRoute(): void
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('match')->willThrowException(new ResourceNotFoundException());

        $iriConverter = new IriConverter(
            $this->createStub(ProviderInterface::class),
            $this->createStub(OperationMetadataFactoryInterface::class),
            $router,
            $this->createStub(IdentifiersExtractorInterface::class),
            $this->createStub(ResourceClassResolverInterface::class),
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No route matches "/api/nope/1".');

        $iriConverter->getResourceFromIri('/api/nope/1');
    }

    public function testGetResourceFromIriWithoutGetRoute(): void
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('match')->willThrowException(new MethodNotAllowedException(['POST']));

        $iriConverter = new IriConverter(
            $this->createStub(ProviderInterface::class),
            $this->createStub(OperationMetadataFactoryInterface::class),
            $router,
            $this->createStub(IdentifiersExtractorInterface::class),
            $this->createStub(ResourceClassResolverInterface::class),
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No route matches "/api/only_posts".');

        $iriConverter->getResourceFromIri('/api/only_posts');
    }

    public function testGetUriVariablesFromIriDoesNotCallTheProvider(): void
    {
        $itemOpName = 'item_op';
        $itemOp = (new Get())->withName($itemOpName)->withClass(Book::class)->withUriVariables(['id' => new Link()]);

        $router = $this->createMock(RouterInterface::class);
        $router->expects($this->once())->method('match')->with('/api/books/1')->willReturn([
            '_api_resource_class' => Book::class,
            '_api_operation_name' => $itemOpName,
            'uri_variables' => ['id' => '1'],
        ]);

        $resourceMetadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactory->method('create')->willReturn(new ResourceMetadataCollection(Book::class, [
            (new ApiResource())->withOperations(new Operations([$itemOpName => $itemOp])),
        ]));

        $provider = $this->createMock(ProviderInterface::class);
        $provider->expects($this->never())->method('provide');

        $iriConverter = new IriConverter(
            $provider,
            $this->createStub(OperationMetadataFactoryInterface::class),
            $router,
            $this->createStub(IdentifiersExtractorInterface::class),
            $this->createStub(ResourceClassResolverInterface::class),
            $resourceMetadataFactory,
        );

        $this->assertSame(['id' => '1'], $iriConverter->getUriVariablesFromIri('/api/books/1'));
    }

    public function testGetUriVariablesFromIriWithAnotherResourceOperation(): void
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('match')->willReturn([
            '_api_resource_class' => Book::class,
            '_api_operation_name' => 'item_op',
            'uri_variables' => ['id' => '1'],
        ]);

        $iriConverter = new IriConverter(
            $this->createStub(ProviderInterface::class),
            $this->createStub(OperationMetadataFactoryInterface::class),
            $router,
            $this->createStub(IdentifiersExtractorInterface::class),
            $this->createStub(ResourceClassResolverInterface::class),
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The iri "/api/books/1" does not reference the correct resource.');
        $iriConverter->getUriVariablesFromIri('/api/books/1', [], (new Get())->withClass(BookVariant::class));
    }

    public function testGetUriVariablesFromIriWithMismatchingContextUriVariables(): void
    {
        $iriConverter = $this->getUriVariablesIriConverter(['id' => '1']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The iri "/api/books/1" does not reference the correct resource.');
        $iriConverter->getUriVariablesFromIri('/api/books/1', ['uri_variables' => ['id' => '2']]);
    }

    public function testGetUriVariablesFromIriUsesTheUriVariablesConverter(): void
    {
        $operation = (new Get())->withName('item_op')->withClass(Book::class)->withUriVariables(['id' => new Link()]);

        $uriVariablesConverter = $this->createMock(UriVariablesConverterInterface::class);
        $uriVariablesConverter->expects($this->once())->method('convert')
            ->with(['id' => '1'], Book::class, $this->callback(static function (array $context) use ($operation): bool {
                self::assertSame($operation, $context['operation']);

                return true;
            }))
            ->willReturn(['id' => 1]);

        $iriConverter = $this->getUriVariablesIriConverter(['id' => '1'], $operation, $uriVariablesConverter);

        $this->assertSame(['id' => 1], $iriConverter->getUriVariablesFromIri('/api/books/1'));
    }

    public function testGetUriVariablesFromIriWithCompositeIdentifiers(): void
    {
        $operation = (new Get())->withName('item_op')->withClass(Book::class)->withUriVariables(['id' => (new Link())->withIdentifiers(['first', 'second'])->withCompositeIdentifier(true)]);

        $iriConverter = $this->getUriVariablesIriConverter(['id' => 'first=1;second=2'], $operation);

        $this->assertSame(['first' => '1', 'second' => '2'], $iriConverter->getUriVariablesFromIri('/api/books/first=1;second=2'));
    }

    public function testGetUriVariablesFromIriSelectsTheOperationOfTheContextResourceClass(): void
    {
        $bookOperation = (new Get())->withName('item_op')->withClass(Book::class)->withUriTemplate('/books/{id}')->withUriVariables(['id' => new Link()]);
        $variantOperation = (new Get())->withName('item_op')->withClass(BookVariant::class)->withUriTemplate('/books/{id}')->withUriVariables(['id' => new Link()]);

        $router = $this->createStub(RouterInterface::class);
        $router->method('match')->willReturn([
            '_api_resource_class' => Book::class,
            '_api_operation_name' => 'item_op',
            'uri_variables' => ['id' => '1'],
        ]);

        $resourceMetadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactory->method('create')->willReturnMap([
            [Book::class, new ResourceMetadataCollection(Book::class, [(new ApiResource())->withOperations(new Operations(['item_op' => $bookOperation]))])],
            [BookVariant::class, new ResourceMetadataCollection(BookVariant::class, [(new ApiResource())->withOperations(new Operations(['item_op' => $variantOperation]))])],
        ]);

        $uriVariablesConverter = $this->createMock(UriVariablesConverterInterface::class);
        $uriVariablesConverter->expects($this->once())->method('convert')
            ->with(['id' => '1'], BookVariant::class, $this->callback(static function (array $context) use ($variantOperation): bool {
                self::assertSame($variantOperation, $context['operation']);

                return true;
            }))
            ->willReturn(['id' => 1]);

        $iriConverter = new IriConverter(
            $this->createStub(ProviderInterface::class),
            $this->createStub(OperationMetadataFactoryInterface::class),
            $router,
            $this->createStub(IdentifiersExtractorInterface::class),
            $this->createStub(ResourceClassResolverInterface::class),
            $resourceMetadataFactory,
            uriVariablesConverter: $uriVariablesConverter,
        );

        $this->assertSame(['id' => 1], $iriConverter->getUriVariablesFromIri('/api/books/1', ['resource_class' => BookVariant::class]));
    }

    /**
     * @param array<string, string> $uriVariables
     */
    private function getUriVariablesIriConverter(array $uriVariables, ?HttpOperation $operation = null, ?UriVariablesConverterInterface $uriVariablesConverter = null): IriConverter
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('match')->willReturn([
            '_api_resource_class' => Book::class,
            '_api_operation_name' => 'item_op',
            'uri_variables' => $uriVariables,
        ]);

        $resourceMetadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        if ($operation) {
            $resourceMetadataFactory->method('create')->willReturn(new ResourceMetadataCollection(Book::class, [
                (new ApiResource())->withOperations(new Operations(['item_op' => $operation])),
            ]));
        }

        $provider = $this->createMock(ProviderInterface::class);
        $provider->expects($this->never())->method('provide');

        return new IriConverter(
            $provider,
            $this->createStub(OperationMetadataFactoryInterface::class),
            $router,
            $this->createStub(IdentifiersExtractorInterface::class),
            $this->createStub(ResourceClassResolverInterface::class),
            $resourceMetadataFactory,
            uriVariablesConverter: $uriVariablesConverter,
        );
    }
}
