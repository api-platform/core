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

namespace ApiPlatform\Tests\Symfony\Routing;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Property\PropertyNameCollection;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use ApiPlatform\Symfony\Routing\ApiLoader;
use ApiPlatform\Tests\Fixtures\DummyEntity;
use ApiPlatform\Tests\Fixtures\RelatedDummyEntity;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\Dummy;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Route;

/**
 * @author Antoine Bluchet <soyuka@gmail.com>
 * @author Amrouche Hamza <hamza.simperfit@gmail.com>
 */
class ApiLoaderTest extends TestCase
{
    use ProphecyTrait;

    public function testApiLoader(): void
    {
        $path = '/dummies/{id}.{_format}';

        $resourceCollection = new ResourceMetadataCollection(Dummy::class, [
            (new ApiResource())->withShortName('dummy')->withOperations(new Operations([
                // Default operations based on OperationResourceMetadataFactory
                'api_dummies_get_item' => (new Get())->withUriVariables(['id' => (new Link())->withFromClass(Dummy::class)->withIdentifiers(['id'])])->withUriTemplate($path)->withDefaults(['my_default' => 'default_value', '_controller' => 'should_not_be_overriden'])->withRequirements(['id' => '\d+'])->withController('api_platform.action.get_item'),
                'api_dummies_put_item' => (new Put())->withUriTemplate($path),
                'api_dummies_delete_item' => (new Delete())->withUriTemplate($path),
                // Custom operations
                'api_dummies_my_op_collection' => (new GetCollection())->withUriTemplate('/dummies.{_format}')->withDefaults(['my_default' => 'default_value', '_format' => 'a valid format'])->withRequirements(['_format' => 'a valid format'])->withCondition("request.headers.get('User-Agent') matches '/firefox/i'")->withController('some.service.name'),
                'api_dummies_my_second_op_collection' => (new GetCollection())->withMethod('POST')->withUriTemplate('/dummies.{_format}')->withOptions(['option' => 'option_value'])->withHost('{subdomain}.api-platform.com')->withSchemes(['https']),
                // without controller, takes the default one
                'api_dummies_my_path_op_collection' => (new GetCollection())->withUriTemplate('some/custom/path'),
                // Custom path
                'api_dummies_my_stateless_op_collection' => (new GetCollection())->withUriTemplate('/dummies.{_format}')->withStateless(true),
                'api_dummies_my_controller_method_item' => (new Get())->withUriTemplate('/foo')->withController('Foo\\Bar\\MyController::method'),
            ])),
        ]);

        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection($resourceCollection)->load(null);

        $this->assertEquals(
            $this->getRoute(
                $path,
                'api_platform.action.get_item',
                null,
                DummyEntity::class,
                [],
                'api_dummies_get_item',
                ['my_default' => 'default_value', '_controller' => 'should_not_be_overriden'],
                ['GET'],
                ['id' => '\d+']
            ),
            $routeCollection->get('api_dummies_get_item')
        );

        $this->assertEquals(
            $this->getRoute(
                $path,
                'api_platform.action.placeholder',
                null,
                DummyEntity::class,
                [],
                'api_dummies_delete_item',
                [],
                ['DELETE'],
                []
            ),
            $routeCollection->get('api_dummies_delete_item')
        );

        $this->assertEquals(
            $this->getRoute(
                $path,
                'api_platform.action.placeholder',
                null,
                DummyEntity::class,
                [],
                'api_dummies_put_item',
                [],
                ['PUT'],
                []
            ),
            $routeCollection->get('api_dummies_put_item')
        );

        $this->assertEquals(
            $this->getRoute(
                '/dummies.{_format}',
                'some.service.name',
                null,
                DummyEntity::class,
                [],
                'api_dummies_my_op_collection',
                ['my_default' => 'default_value', '_format' => 'a valid format'],
                ['GET'],
                ['_format' => 'a valid format'],
                [],
                '',
                [],
                "request.headers.get('User-Agent') matches '/firefox/i'"
            ),
            $routeCollection->get('api_dummies_my_op_collection')
        );

        $this->assertEquals(
            $this->getRoute(
                '/dummies.{_format}',
                'api_platform.action.placeholder',
                null,
                DummyEntity::class,
                [],
                'api_dummies_my_second_op_collection',
                [],
                ['POST'],
                [],
                ['option' => 'option_value'],
                '{subdomain}.api-platform.com',
                ['https']
            ),
            $routeCollection->get('api_dummies_my_second_op_collection')
        );

        $this->assertEquals(
            $this->getRoute(
                'some/custom/path',
                'api_platform.action.placeholder',
                null,
                DummyEntity::class,
                [],
                'api_dummies_my_path_op_collection',
                [],
                ['GET'],
                []
            ),
            $routeCollection->get('api_dummies_my_path_op_collection')
        );

        $this->assertEquals(
            $this->getRoute(
                '/dummies.{_format}',
                'api_platform.action.placeholder',
                true,
                DummyEntity::class,
                [],
                'api_dummies_my_stateless_op_collection',
                [],
                ['GET'],
                []
            ),
            $routeCollection->get('api_dummies_my_stateless_op_collection')
        );

        $this->assertEquals(
            $this->getRoute(
                '/foo',
                'Foo\\Bar\\MyController::method',
                null,
                DummyEntity::class,
                [],
                'api_dummies_my_controller_method_item',
                [],
                ['GET'],
                []
            ),
            $routeCollection->get('api_dummies_my_controller_method_item')
        );
    }

    public function testApiLoaderWithPrefix(): void
    {
        $prefix = '/foobar-prefix';
        $path = '/dummies/{id}.{_format}';

        $resourceCollection = new ResourceMetadataCollection(Dummy::class, [(new ApiResource())->withShortName('dummy')->withOperations(new Operations([
            'api_dummies_get_item' => (new Get())->withUriTemplate($path)->withRoutePrefix($prefix)->withDefaults(['my_default' => 'default_value', '_controller' => 'should_not_be_overriden'])->withRequirements(['id' => '\d+']),
            'api_dummies_put_item' => (new Put())->withUriTemplate($path)->withRoutePrefix($prefix),
            'api_dummies_delete_item' => (new Delete())->withUriTemplate($path)->withRoutePrefix($prefix),
        ]))]);

        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection($resourceCollection)->load(null);

        $prefixedPath = $prefix.$path;

        $this->assertEquals(
            $this->getRoute(
                $prefixedPath,
                'api_platform.action.placeholder',
                null,
                DummyEntity::class,
                [],
                'api_dummies_get_item',
                ['my_default' => 'default_value', '_controller' => 'should_not_be_overriden'],
                ['GET'],
                ['id' => '\d+']
            ),
            $routeCollection->get('api_dummies_get_item')
        );

        $this->assertEquals(
            $this->getRoute(
                $prefixedPath,
                'api_platform.action.placeholder',
                null,
                DummyEntity::class,
                [],
                'api_dummies_delete_item',
                [],
                ['DELETE']
            ),
            $routeCollection->get('api_dummies_delete_item')
        );

        $this->assertEquals(
            $this->getRoute(
                $prefixedPath,
                'api_platform.action.placeholder',
                null,
                DummyEntity::class,
                [],
                'api_dummies_put_item',
                [],
                ['PUT']
            ),
            $routeCollection->get('api_dummies_put_item')
        );
    }

    public function testApiLoaderIrisTypeRegistersItemRoutesWithNotExposedController(): void
    {
        $resourceCollection = new ResourceMetadataCollection(Dummy::class, [
            (new ApiResource())->withShortName('dummy')->withOperations(new Operations([
                'api_dummies_get_item' => (new Get())->withUriTemplate('/dummies/{id}{._format}')->withController('api_platform.action.get_item'),
                'api_dummies_get_collection' => (new GetCollection())->withUriTemplate('/dummies{._format}'),
                'api_dummies_not_exposed_item' => (new NotExposed())->withUriTemplate('/dummies/{id}{._format}'),
                'api_dummies_not_exposed_by_uuid_item' => (new NotExposed())->withUriTemplate('/dummies/by_uuid/{uuid}{._format}'),
            ])),
        ]);

        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection($resourceCollection)->load(null, ApiLoader::TYPE_IRIS);

        $itemRoute = $routeCollection->get('api_dummies_get_item');
        $this->assertNotNull($itemRoute);
        $this->assertSame('api_platform.action.not_exposed', $itemRoute->getDefault('_controller'));
        $this->assertNotNull($routeCollection->get('api_dummies_not_exposed_item'));
        $this->assertNotNull($routeCollection->get('api_dummies_not_exposed_by_uuid_item'));
        $this->assertNull($routeCollection->get('api_dummies_get_collection'));
        $this->assertNotNull($routeCollection->get('api_jsonld_context'));
        $this->assertNotNull($routeCollection->get('api_doc'));
        $this->assertNull($routeCollection->get('api_entrypoint'));
        $this->assertNull($routeCollection->get('api_validation_errors'));
        $this->assertNotNull($routeCollection->get('api_genid'));
    }

    public function testApiLoaderIrisTypeWithoutJsonLdRegistersNeitherDocsNorContextRoutes(): void
    {
        $resourceCollection = new ResourceMetadataCollection(Dummy::class, [
            (new ApiResource())->withShortName('dummy')->withOperations(new Operations([
                'api_dummies_get_item' => (new Get())->withUriTemplate('/dummies/{id}{._format}')->withController('api_platform.action.get_item'),
            ])),
        ]);

        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection($resourceCollection, formats: ['json' => ['application/json']])->load(null, ApiLoader::TYPE_IRIS);

        $this->assertNotNull($routeCollection->get('api_dummies_get_item'));
        $this->assertNull($routeCollection->get('api_jsonld_context'));
        $this->assertNull($routeCollection->get('api_doc'));
        $this->assertNotNull($routeCollection->get('api_genid'));
    }

    public function testApiLoaderDoesNotRegisterTheApiCatalogWithTheApiRoutes(): void
    {
        // The API routes are usually imported with a prefix, under which a well-known URI is meaningless (RFC 8615)
        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection(new ResourceMetadataCollection(Dummy::class, []), apiCatalogEnabled: true)->load(null, ApiLoader::TYPE);

        $this->assertNotNull($routeCollection->get('api_entrypoint'));
        $this->assertNull($routeCollection->get('api_catalog'));
    }

    public function testApiLoaderWellKnownTypeRegistersTheApiCatalogOnly(): void
    {
        $resourceCollection = new ResourceMetadataCollection(Dummy::class, [
            (new ApiResource())->withShortName('dummy')->withOperations(new Operations([
                'api_dummies_get_collection' => (new GetCollection())->withUriTemplate('/dummies{._format}'),
            ])),
        ]);

        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection($resourceCollection, apiCatalogEnabled: true)->load(null, ApiLoader::TYPE_WELL_KNOWN);

        $this->assertSame(['api_catalog'], array_keys($routeCollection->all()));
        $this->assertSame('/.well-known/api-catalog', $routeCollection->get('api_catalog')->getPath());
        $this->assertSame(['GET', 'HEAD'], $routeCollection->get('api_catalog')->getMethods());
        $this->assertSame('api_platform.action.api_catalog', $routeCollection->get('api_catalog')->getDefault('_controller'));
    }

    public function testApiLoaderWellKnownTypeIsEmptyWhenTheApiCatalogIsDisabled(): void
    {
        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection(new ResourceMetadataCollection(Dummy::class, []))->load(null, ApiLoader::TYPE_WELL_KNOWN);

        $this->assertCount(0, $routeCollection);
    }

    public function testApiLoaderSupportsTheWellKnownType(): void
    {
        $this->assertTrue($this->getApiLoaderWithResourceMetadataCollection(new ResourceMetadataCollection(Dummy::class, []))->supports(null, ApiLoader::TYPE_WELL_KNOWN));
    }

    public function testApiLoaderUsesOperationRoutePriority(): void
    {
        $resourceCollection = new ResourceMetadataCollection(Dummy::class, [
            (new ApiResource())->withShortName('dummy')->withOperations(new Operations([
                'api_dummies_get_item' => (new Get())->withUriTemplate('/dummies/{id}')->withRoutePriority(10),
                'api_dummies_get_collection' => (new GetCollection())->withUriTemplate('/dummies')->withPriority(10),
            ])),
        ]);

        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection($resourceCollection)->load(null);

        $this->assertSame(10, $routeCollection->getPriority('api_dummies_get_item'));
        $this->assertNull($routeCollection->getPriority('api_dummies_get_collection'));
    }

    public function testApiLoaderWithUndefinedControllerService(): void
    {
        $this->expectExceptionObject(new \RuntimeException('Operation "api_dummies_my_undefined_controller_method_item" is defining an unknown service as controller "Foo\\Bar\\MyUndefinedController". Make sure it is properly registered in the dependency injection container.'));

        $resourceCollection = new ResourceMetadataCollection(Dummy::class, [
            (new ApiResource())->withShortName('dummy')->withOperations(new Operations([
                'api_dummies_my_undefined_controller_method_item' => (new Get())->withUriTemplate('/foo')->withController('Foo\\Bar\\MyUndefinedController::method'),
            ])),
        ]);

        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection($resourceCollection)->load(null);
        $routeCollection->get('api_dummies_my_undefined_controller_method_item');
    }

    public function testApiLoaderThrowsWhenTwoResourceClassesDeclareTheSameOperationName(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(\sprintf('Operation "_api_/dummies/{id}_get" is declared by both "%s" and "%s".', DummyEntity::class, RelatedDummyEntity::class));

        $operations = new Operations([
            '_api_/dummies/{id}_get' => (new Get())->withUriTemplate('/dummies/{id}'),
        ]);

        $this->getApiLoaderWithResourceMetadataCollection(
            new ResourceMetadataCollection(DummyEntity::class, [(new ApiResource())->withShortName('dummy')->withOperations($operations)]),
            new ResourceMetadataCollection(RelatedDummyEntity::class, [(new ApiResource())->withShortName('relatedDummy')->withOperations($operations)]),
        )->load(null);
    }

    public function testApiLoaderLetsAResourceReuseTheRouteOfAnotherOneWithRouteName(): void
    {
        $operationName = '_api_/dummies/{id}_get';

        $routeCollection = $this->getApiLoaderWithResourceMetadataCollection(
            new ResourceMetadataCollection(DummyEntity::class, [(new ApiResource())->withShortName('dummy')->withOperations(new Operations([
                $operationName => (new Get())->withUriTemplate('/dummies/{id}'),
            ]))]),
            new ResourceMetadataCollection(RelatedDummyEntity::class, [(new ApiResource())->withShortName('relatedDummy')->withOperations(new Operations([
                $operationName => (new Get())->withUriTemplate('/dummies/{id}')->withRouteName($operationName),
            ]))]),
        )->load(null);

        $route = $routeCollection->get($operationName);
        $this->assertNotNull($route);
        $this->assertSame(DummyEntity::class, $route->getDefault('_api_resource_class'));
    }

    /**
     * A NotExposed placeholder of one class may share its name with the exposed operation of another class:
     * the exposed operation owns the route, whatever the discovery order.
     */
    public function testApiLoaderLetsAnExposedOperationWinOverANotExposedPlaceholder(): void
    {
        $operationName = '_api_/dummies/{id}_get';
        $exposed = new ResourceMetadataCollection(DummyEntity::class, [(new ApiResource())->withShortName('dummy')->withOperations(new Operations([
            $operationName => (new Get())->withUriTemplate('/dummies/{id}'),
        ]))]);
        $placeholder = new ResourceMetadataCollection(RelatedDummyEntity::class, [(new ApiResource())->withShortName('dummy')->withOperations(new Operations([
            $operationName => (new NotExposed())->withUriTemplate('/dummies/{id}'),
        ]))]);

        // exposed first: DummyEntity is loaded first and owns the exposed operation
        $route = $this->getApiLoaderWithResourceMetadataCollection($exposed, $placeholder)->load(null)->get($operationName);
        $this->assertNotNull($route);
        $this->assertSame(DummyEntity::class, $route->getDefault('_api_resource_class'));

        // placeholder first: the exposed operation now belongs to RelatedDummyEntity, loaded second, and still wins
        $route = $this->getApiLoaderWithResourceMetadataCollection($placeholder, $exposed)->load(null)->get($operationName);
        $this->assertNotNull($route);
        $this->assertSame(RelatedDummyEntity::class, $route->getDefault('_api_resource_class'));
    }

    private function getApiLoaderWithResourceMetadataCollection(ResourceMetadataCollection $resourceCollection, ?ResourceMetadataCollection $relatedResourceCollection = null, array $formats = ['jsonld' => ['application/ld+json']], bool $apiCatalogEnabled = false): ApiLoader
    {
        $routingConfig = __DIR__.'/../../../src/Symfony/Bundle/Resources/config/routing';

        $kernelProphecy = $this->prophesize(KernelInterface::class);
        $kernelProphecy->locateResource(Argument::any())->willReturn($routingConfig);
        $possibleArguments = [
            'some.service.name',
            'api_platform.action.get_collection',
            'api_platform.action.post_collection',
            'api_platform.action.get_item',
            'api_platform.action.put_item',
            'api_platform.action.delete_item',
            'api_platform.action.not_exposed',
            'Foo\\Bar\\MyController',
        ];
        $containerProphecy = $this->prophesize(ContainerInterface::class);

        foreach ($possibleArguments as $possibleArgument) {
            $containerProphecy->has($possibleArgument)->willReturn(true);
        }
        $containerProphecy->has('Foo\\Bar\\MyUndefinedController')->willReturn(false);

        $containerProphecy->has(Argument::type('string'))->willReturn(false);

        $resourceMetadataFactoryProphecy = $this->prophesize(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataFactoryProphecy->create(DummyEntity::class)->willReturn($resourceCollection);
        $resourceMetadataFactoryProphecy->create(RelatedDummyEntity::class)->willReturn($relatedResourceCollection ?? new ResourceMetadataCollection(RelatedDummyEntity::class, []));

        $resourceNameCollectionFactoryProphecy = $this->prophesize(ResourceNameCollectionFactoryInterface::class);
        $resourceNameCollectionFactoryProphecy->create()->willReturn(new ResourceNameCollection([DummyEntity::class, RelatedDummyEntity::class]));

        $propertyNameCollectionFactoryProphecy = $this->prophesize(PropertyNameCollectionFactoryInterface::class);
        $propertyNameCollectionFactoryProphecy->create(DummyEntity::class)->willReturn(new PropertyNameCollection(['id']));
        $propertyNameCollectionFactoryProphecy->create(RelatedDummyEntity::class)->willReturn(new PropertyNameCollection(['id']));

        $propertyMetadataFactoryProphecy = $this->prophesize(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactoryProphecy->create(RelatedDummyEntity::class, 'id')->willReturn(new ApiProperty());
        $propertyMetadataFactoryProphecy->create(DummyEntity::class, 'id')->willReturn(new ApiProperty());

        $resourceMetadataFactory = $resourceMetadataFactoryProphecy->reveal();

        return new ApiLoader($kernelProphecy->reveal(), $resourceNameCollectionFactoryProphecy->reveal(), $resourceMetadataFactory, $containerProphecy->reveal(), $formats, [], false, true, true, false, $apiCatalogEnabled);
    }

    private function getRoute(string $path, string $controller, ?bool $stateless, string $resourceClass, array $identifiers, string $operationName, array $extraDefaults = [], array $methods = [], array $requirements = [], array $options = [], string $host = '', array $schemes = [], string $condition = ''): Route
    {
        return new Route(
            $path,
            [
                '_controller' => $controller,
                '_format' => $extraDefaults['_format'] ?? null,
                '_stateless' => $stateless,
                '_api_resource_class' => $resourceClass,
                '_api_operation_name' => $operationName,
            ] + $extraDefaults,
            $requirements,
            $options,
            $host,
            $schemes,
            $methods,
            $condition
        );
    }
}
