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

namespace ApiPlatform\Symfony\Tests\Bundle\DependencyInjection;

use ApiPlatform\Hydra\JsonSchema\ItemDefinitionProcessor;
use ApiPlatform\JsonSchema\Generator\ApiPlatformDefinitionPolicy;
use ApiPlatform\JsonSchema\Generator\ConfigurationFactory;
use ApiPlatform\JsonSchema\Generator\GeneratorSchemaFactory;
use ApiPlatform\JsonSchema\SchemaFactory;
use ApiPlatform\Metadata\AsJsonSchemaDefinitionProcessor;
use ApiPlatform\Metadata\Exception\ExceptionInterface;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\IdentifiersExtractorInterface;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\Serializer\Filter\GroupFilter;
use ApiPlatform\Serializer\Filter\PropertyFilter;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\PaginationOptions;
use ApiPlatform\State\SerializerContextBuilderInterface;
use ApiPlatform\Symfony\Action\NotFoundAction;
use ApiPlatform\Symfony\Bundle\DependencyInjection\ApiPlatformExtension;
use ApiPlatform\Symfony\Tests\Fixtures\JsonSchemaProcessor\InvalidDefinitionProcessor;
use ApiPlatform\Symfony\Tests\Fixtures\JsonSchemaProcessor\OptedInDefinitionProcessor;
use ApiPlatform\Symfony\Tests\Fixtures\JsonSchemaProcessor\PlainDefinitionProcessor;
use ApiPlatform\Tests\Fixtures\TestBundle\TestBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\AI\McpBundle\McpBundle;
use Symfony\Bundle\FrameworkBundle\Command\TranslationExtractCommand as FrameworkTranslationExtractCommand;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\JsonSchema\DefinitionProcessor\DefinitionProcessorInterface;
use Symfony\Component\ObjectMapper\ObjectMapper;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\WebLink\JsonLinksetSerializer;

class ApiPlatformExtensionTest extends TestCase
{
    final public const DEFAULT_CONFIG = ['api_platform' => [
        'title' => 'title',
        'description' => 'description',
        'version' => 'version',
        'enable_json_streamer' => false,
        'serializer' => ['hydra_prefix' => true],
        'formats' => [
            'json' => ['mime_types' => ['json']],
            'jsonld' => ['mime_types' => ['application/ld+json']],
            'jsonhal' => ['mime_types' => ['application/hal+json']],
        ],
        'http_cache' => ['invalidation' => [
            'enabled' => true,
            'purger' => 'api_platform.http_cache.purger.varnish.ban',
            'request_options' => [
                'allow_redirects' => [
                    'max' => 5,
                    'protocols' => ['http', 'https'],
                    'stric' => false,
                    'referer' => false,
                    'track_redirects' => false,
                ],
                'http_errors' => true,
                'decode_content' => false,
                'verify' => false,
                'cookies' => true,
                'headers' => [
                    'User-Agent' => 'none',
                ],
            ],
        ]],
        'doctrine_mongodb_odm' => [
            'enabled' => true,
        ],
        'defaults' => [
            'extra_properties' => [],
            'url_generation_strategy' => UrlGeneratorInterface::ABS_URL,
        ],
        'collection' => [
            'exists_parameter_name' => 'exists',
            'order' => 'ASC',
            'order_parameter_name' => 'order',
            'order_nulls_comparison' => null,
            'pagination' => [
                'page_parameter_name' => 'page',
                'enabled_parameter_name' => 'pagination',
                'items_per_page_parameter_name' => 'itemsPerPage',
                'partial_parameter_name' => 'partial',
            ],
        ],
        'error_formats' => [
            'jsonproblem' => ['application/problem+json'],
            'jsonld' => ['application/ld+json'],
        ],
        'patch_formats' => [],
        'exception_to_status' => [
            ExceptionInterface::class => Response::HTTP_BAD_REQUEST,
            InvalidArgumentException::class => Response::HTTP_BAD_REQUEST,
            OptimisticLockException::class => Response::HTTP_CONFLICT,
        ],
        'show_webby' => true,
        'eager_loading' => [
            'enabled' => true,
            'max_joins' => 30,
            'force_eager' => true,
            'fetch_partial' => false,
        ],
        'asset_package' => null,
        'enable_entrypoint' => true,
        'enable_docs' => true,
        'enable_swagger' => true,
        'enable_swagger_ui' => true,
        'use_symfony_listeners' => false,
    ]];

    private ContainerBuilder $container;

    protected function setUp(): void
    {
        $this->container = $this->createContainer([
            'DoctrineBundle' => DoctrineBundle::class,
            'SecurityBundle' => SecurityBundle::class,
            'TwigBundle' => TwigBundle::class,
        ]);
    }

    /**
     * @param array<string, class-string> $bundles
     */
    private function createContainer(array $bundles): ContainerBuilder
    {
        $containerParameterBag = new ParameterBag([
            'kernel.bundles' => $bundles,
            'kernel.bundles_metadata' => [
                'TestBundle' => [
                    'parent' => null,
                    'path' => realpath(__DIR__.'/../../../Fixtures/TestBundle'),
                    'namespace' => TestBundle::class,
                ],
            ],
            'kernel.project_dir' => __DIR__.'/../../../Fixtures/app',
            'kernel.debug' => false,
            'kernel.environment' => 'test',
        ]);

        return new ContainerBuilder($containerParameterBag);
    }

    private function assertContainerHas(array $services, array $aliases = []): void
    {
        foreach ($services as $service) {
            $this->assertTrue($this->container->hasDefinition($service), \sprintf('Definition "%s" not found.', $service));
        }

        foreach ($aliases as $alias) {
            $this->assertContainerHasAlias($alias);
        }
    }

    private function assertContainerHasService(string $service): void
    {
        $this->assertTrue($this->container->hasDefinition($service), \sprintf('Service "%s" not found.', $service));
    }

    private function assertNotContainerHasService(string $service): void
    {
        $this->assertFalse($this->container->hasDefinition($service), \sprintf('Service "%s" found.', $service));
    }

    private function assertContainerHasAlias(string $alias): void
    {
        $this->assertTrue($this->container->hasAlias($alias), \sprintf('Alias "%s" not found.', $alias));
    }

    private function assertServiceHasTags(string $service, array $tags = []): void
    {
        $serviceTags = $this->container->getDefinition($service)->getTags();

        foreach ($tags as $tag) {
            $this->assertArrayHasKey($tag, $serviceTags, \sprintf('Tag "%s" not found on the service "%s".', $tag, $service));
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testObjectMapperGateDoesNotAutoloadTranslationCommands(): void
    {
        spl_autoload_register(static function (string $class): void {
            if ('Symfony\\Component\\Translation\\Command\\TranslationExtractCommand' === $class || FrameworkTranslationExtractCommand::class === $class) {
                throw new \Error(\sprintf('Class "%s" must not be autoloaded.', $class));
            }
        }, true, true);

        (new ApiPlatformExtension())->load(self::DEFAULT_CONFIG, $this->container);

        self::assertSame(
            class_exists(ObjectMapper::class) && ContainerBuilder::willBeAvailable('symfony/object-mapper', ObjectMapperInterface::class, ['symfony/framework-bundle']),
            $this->container->hasDefinition('api_platform.object_mapper.metadata_factory')
        );
    }

    public function testCommonConfiguration(): void
    {
        $config = self::DEFAULT_CONFIG;
        (new ApiPlatformExtension())->load($config, $this->container);

        $services = [
            'api_platform.action.documentation',
            'api_platform.action.entrypoint',
            'api_platform.action.not_found',
            'api_platform.api.identifiers_extractor',
            'api_platform.filter_locator',
            'api_platform.negotiator',
            'api_platform.pagination',
            'api_platform.pagination_options',
            'api_platform.path_segment_name_generator.dash',
            'api_platform.path_segment_name_generator.underscore',
            'api_platform.metadata.inflector',
            'api_platform.property_info',
            'api_platform.resource_class_resolver',
            'api_platform.route_loader',
            'api_platform.router',
            'api_platform.serializer.context_builder',
            'api_platform.serializer.context_builder.filter',
            'api_platform.serializer.group_filter',
            'api_platform.serializer.mapping.class_metadata_factory',
            'api_platform.serializer.normalizer.item',
            'api_platform.serializer.property_filter',
            'api_platform.serializer_locator',
            'api_platform.symfony.iri_converter',
            'api_platform.uri_variables.converter',
            'api_platform.uri_variables.transformer.date_time',
            'api_platform.uri_variables.transformer.integer',

            'api_platform.state_provider.content_negotiation',
            'api_platform.state_provider.deserialize',
            'api_platform.state_processor.respond',
            'api_platform.state_processor.add_link_header',
            'api_platform.state_processor.serialize',

            'api_platform.swagger_ui.context',
            'api_platform.swagger_ui.processor',
            'api_platform.swagger_ui.provider',
        ];

        $aliases = [
            NotFoundAction::class,
            IdentifiersExtractorInterface::class,
            IriConverterInterface::class,
            ResourceClassResolverInterface::class,
            UrlGeneratorInterface::class,
            GroupFilter::class,
            PropertyFilter::class,
            SerializerContextBuilderInterface::class,
            Pagination::class,
            PaginationOptions::class,
            'api_platform.identifiers_extractor',
            'api_platform.iri_converter',
            'api_platform.path_segment_name_generator',
            'api_platform.property_accessor',
            'api_platform.serializer',
            'api_platform.inflector',
        ];

        $this->assertContainerHas($services, $aliases);

        $this->assertServiceHasTags('api_platform.cache.route_name_resolver', ['cache.pool']);
        $this->assertServiceHasTags('api_platform.serializer.normalizer.item', ['serializer.normalizer']);
        $this->assertServiceHasTags('api_platform.symfony.iri_converter.skolem', ['kernel.reset']);
        $this->assertServiceHasTags('api_platform.serializer_locator', ['container.service_locator']);
        $this->assertServiceHasTags('api_platform.filter_locator', ['container.service_locator']);

        // api.xml
        $this->assertServiceHasTags('api_platform.route_loader', ['routing.loader']);
        $this->assertServiceHasTags('api_platform.uri_variables.transformer.integer', ['api_platform.uri_variables.transformer']);
        $this->assertServiceHasTags('api_platform.uri_variables.transformer.date_time', ['api_platform.uri_variables.transformer']);

        $services = [
            'api_platform.listener.request.read',
            'api_platform.listener.request.deserialize',
            'api_platform.listener.request.add_format',
            'api_platform.listener.view.write',
            'api_platform.listener.view.serialize',
            'api_platform.listener.view.respond',
            'api_platform.swagger_ui.documentation.provider',
        ];

        foreach ($services as $service) {
            $this->assertNotContainerHasService($service);
        }

        $this->assertTrue($this->container->hasParameter('api_platform.enable_head_request_optimization'));
        $this->assertTrue($this->container->getParameter('api_platform.enable_head_request_optimization'));
    }

    public function testUpgradeFilterCommandIsRegisteredWhenPhpParserAndDoctrineCommonAreAvailable(): void
    {
        (new ApiPlatformExtension())->load(self::DEFAULT_CONFIG, $this->container);

        $this->assertContainerHas([
            'api_platform.upgrade.filter_mapper',
            'api_platform.upgrade.filter_resolver',
            'api_platform.upgrade.filter_command',
        ]);
        $this->assertServiceHasTags('api_platform.upgrade.filter_command', ['console.command']);
    }

    #[RequiresMethod(JsonLinksetSerializer::class, 'serialize')]
    public function testApiCatalogIsEnabledByDefaultWithWebLink82(): void
    {
        (new ApiPlatformExtension())->load(self::DEFAULT_CONFIG, $this->container);

        $this->assertTrue($this->container->getParameter('api_platform.enable_api_catalog'));
        $this->assertContainerHas(['api_platform.documentation.api_catalog_factory', 'api_platform.action.api_catalog']);
    }

    #[RequiresMethod(JsonLinksetSerializer::class, 'serialize')]
    public function testApiCatalogIsDisabledWithTheEntrypoint(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['enable_entrypoint'] = false;

        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertFalse($this->container->getParameter('api_platform.enable_api_catalog'));
        $this->assertNotContainerHasService('api_platform.documentation.api_catalog_factory');
        $this->assertNotContainerHasService('api_platform.action.api_catalog');
    }

    public function testApiCatalogCanBeDisabled(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['enable_api_catalog'] = false;

        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertFalse($this->container->getParameter('api_platform.enable_api_catalog'));
        $this->assertNotContainerHasService('api_platform.action.api_catalog');
    }

    public function testApiCatalogRequiresWebLink82(): void
    {
        if (class_exists(JsonLinksetSerializer::class)) {
            $this->markTestSkipped('symfony/web-link 8.2 or later is installed.');
        }

        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['enable_api_catalog'] = true;

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The API catalog cannot be enabled as it requires symfony/web-link 8.2 or later.');

        (new ApiPlatformExtension())->load($config, $this->container);
    }

    public function testSwaggerUiDisabledConfiguration(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['enable_swagger'] = true;
        $config['api_platform']['enable_swagger_ui'] = false;
        $config['api_platform']['enable_re_doc'] = false;
        $config['api_platform']['use_symfony_listeners'] = true;

        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertNotContainerHasService('api_platform.swagger_ui.processor');

        $this->assertNotContainerHasService('api_platform.swagger_ui.context');

        $this->assertNotContainerHasService('api_platform.swagger_ui.provider');

        $this->assertNotContainerHasService('api_platform.swagger_ui.documentation.provider');
    }

    public function testSwaggerUiEnabledConfiguration(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['enable_swagger'] = true;
        $config['api_platform']['enable_swagger_ui'] = true;
        $config['api_platform']['use_symfony_listeners'] = true;

        (new ApiPlatformExtension())->load($config, $this->container);

        $services = [
            'api_platform.swagger_ui.processor',
            'api_platform.swagger_ui.context',
            'api_platform.swagger_ui.provider',
            'api_platform.swagger_ui.documentation.provider',
        ];

        $this->assertContainerHas($services);
    }

    public function testOpenApiNameConverterDoesNotDependOnMissingSymfonyParent(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['enable_swagger'] = true;

        (new ApiPlatformExtension())->load($config, $this->container);

        $definition = $this->container->getDefinition('api_platform.openapi.name_converter');

        $this->assertNotInstanceOf(ChildDefinition::class, $definition, 'The OpenAPI name converter must not depend on Symfony\'s "serializer.name_converter.metadata_aware.abstract" parent, which does not exist when no name converter is configured.');
        $this->assertSame(MetadataAwareNameConverter::class, $definition->getClass());
    }

    public function testReDocEnabledWithSwaggerUiDisabledConfiguration(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['enable_swagger'] = true;
        $config['api_platform']['enable_swagger_ui'] = false;
        $config['api_platform']['enable_re_doc'] = true;
        $config['api_platform']['use_symfony_listeners'] = true;

        (new ApiPlatformExtension())->load($config, $this->container);

        $services = [
            'api_platform.swagger_ui.processor',
            'api_platform.swagger_ui.context',
            'api_platform.swagger_ui.provider',
            'api_platform.swagger_ui.documentation.provider',
        ];

        $this->assertContainerHas($services);
    }

    public function testEventListenersConfiguration(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['use_symfony_listeners'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $services = [
            'api_platform.listener.request.read',
            'api_platform.listener.request.deserialize',
            'api_platform.listener.request.add_format',
            'api_platform.listener.view.write',
            'api_platform.listener.view.serialize',
            'api_platform.listener.view.respond',

            'api_platform.state_provider.content_negotiation',
            'api_platform.state_provider.deserialize',
            'api_platform.state_processor.respond',
            'api_platform.state_processor.add_link_header',
            'api_platform.state_processor.serialize',
        ];

        $aliases = [
            'api_platform.action.delete_item',
            'api_platform.action.get_collection',
            'api_platform.action.get_item',
            'api_platform.action.patch_item',
            'api_platform.action.post_collection',
            'api_platform.action.put_item',
        ];

        $this->assertContainerHas($services, $aliases);
        $this->container->hasParameter('api_platform.swagger.http_auth');
    }

    public function testMcpProviderChainIsSecuredAndValidatedWithSecurityBundle(): void
    {
        if (!class_exists(McpBundle::class)) {
            $this->markTestSkipped('symfony/mcp-bundle is not installed.');
        }

        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['use_symfony_listeners'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertContainerHasService('api_platform.mcp.handler');

        foreach ([
            'api_platform.mcp.state_provider.access_checker',
            'api_platform.mcp.state_provider.access_checker.pre_read',
            'api_platform.mcp.state_provider.access_checker.post_deserialize',
            'api_platform.mcp.state_provider.access_checker.post_validate',
            'api_platform.mcp.state_provider.security_parameter',
            'api_platform.mcp.state_provider.validate',
            'api_platform.mcp.state_provider.parameter_validator',
        ] as $service) {
            $this->assertContainerHasService($service);
        }
    }

    public function testMcpProviderChainIsNotSecuredWithoutSecurityBundle(): void
    {
        if (!class_exists(McpBundle::class)) {
            $this->markTestSkipped('symfony/mcp-bundle is not installed.');
        }

        $this->container = $this->createContainer([
            'DoctrineBundle' => DoctrineBundle::class,
            'TwigBundle' => TwigBundle::class,
        ]);

        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['use_symfony_listeners'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertContainerHasService('api_platform.mcp.handler');
        $this->assertNotContainerHasService('api_platform.state_provider.access_checker');

        foreach ([
            'api_platform.mcp.state_provider.access_checker',
            'api_platform.mcp.state_provider.access_checker.pre_read',
            'api_platform.mcp.state_provider.access_checker.post_deserialize',
            'api_platform.mcp.state_provider.access_checker.post_validate',
            'api_platform.mcp.state_provider.security_parameter',
        ] as $service) {
            $this->assertNotContainerHasService($service);
        }

        $this->assertContainerHasService('api_platform.mcp.state_provider.validate');
        $this->assertContainerHasService('api_platform.mcp.state_provider.parameter_validator');
    }

    public function testMercurePublisherIsReset(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['doctrine']['enabled'] = true;
        $config['api_platform']['mercure']['enabled'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertSame([['method' => 'reset', 'on_invalid' => 'ignore']], $this->container->getDefinition('api_platform.doctrine.orm.listener.mercure.publish')->getTag('kernel.reset'));
    }

    public function testHttpCachePurgerIsReset(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['doctrine']['enabled'] = true;
        $config['api_platform']['http_cache']['invalidation']['enabled'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertSame([['method' => 'reset', 'on_invalid' => 'ignore']], $this->container->getDefinition('api_platform.doctrine.listener.http_cache.purge')->getTag('kernel.reset'));
    }

    public function testJsonSchemaGeneratorIsDisabledByDefault(): void
    {
        $this->skipWithoutJsonSchemaComponent();
        (new ApiPlatformExtension())->load(self::DEFAULT_CONFIG, $this->container);

        $this->assertSame(SchemaFactory::class, $this->container->getDefinition('api_platform.json_schema.schema_factory')->getClass());
        $this->assertNotContainerHasService('api_platform.json_schema.generator.definition_policy');
        $this->assertNotContainerHasService('api_platform.json_schema.generator.configuration_factory');
        $this->assertNotContainerHasService('api_platform.hydra.json_schema.item_definition_processor');
        $this->assertSame([], $this->container->findTaggedServiceIds('api_platform.json_schema.definition_processor'));
        $this->assertArrayNotHasKey('$addReferencedItemBaseSchemas', $this->container->getDefinition('api_platform.hydra.json_schema.schema_factory')->getArguments());
    }

    public function testJsonSchemaGeneratorReplacesTheBaseSchemaFactory(): void
    {
        $this->skipWithoutJsonSchemaComponent();
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['json_schema']['generator'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $schemaFactory = $this->container->getDefinition('api_platform.json_schema.schema_factory');
        $this->assertSame(GeneratorSchemaFactory::class, $schemaFactory->getClass());
        $this->assertSame(ApiPlatformDefinitionPolicy::class, $this->container->getDefinition('api_platform.json_schema.generator.definition_policy')->getClass());
        $this->assertTrue($this->container->getDefinition('api_platform.json_schema.generator.definition_policy')->isShared());
        $this->assertSame(ConfigurationFactory::class, $this->container->getDefinition('api_platform.json_schema.generator.configuration_factory')->getClass());

        $definitionProcessors = $schemaFactory->getArgument(6);
        $this->assertInstanceOf(TaggedIteratorArgument::class, $definitionProcessors);
        $this->assertSame('api_platform.json_schema.definition_processor', $definitionProcessors->getTag());

        $this->assertSame(ItemDefinitionProcessor::class, $this->container->getDefinition('api_platform.hydra.json_schema.item_definition_processor')->getClass());
        $this->assertServiceHasTags('api_platform.hydra.json_schema.item_definition_processor', ['api_platform.json_schema.definition_processor']);

        $this->assertSame('api_platform.json_schema.schema_factory', $this->container->getDefinition('api_platform.hydra.json_schema.schema_factory')->getDecoratedService()[0]);
        $this->assertTrue($this->container->getDefinition('api_platform.hydra.json_schema.schema_factory')->getArgument('$addReferencedItemBaseSchemas'));
        $this->assertSame('api_platform.json_schema.schema_factory', $this->container->getDefinition('api_platform.hal.json_schema.schema_factory')->getDecoratedService()[0]);
        $this->assertSame('api_platform.json_schema.schema_factory', $this->container->getDefinition('api_platform.json_schema.backward_compatible_schema_factory')->getDecoratedService()[0]);
    }

    public function testJsonSchemaDefinitionProcessorsAreNotAutoconfiguredFromTheInterface(): void
    {
        $this->skipWithoutJsonSchemaComponent();
        (new ApiPlatformExtension())->load(self::DEFAULT_CONFIG, $this->container);

        $this->assertArrayNotHasKey(DefinitionProcessorInterface::class, $this->container->getAutoconfiguredInstanceof());
    }

    public function testJsonSchemaDefinitionProcessorAttributeAddsTheTag(): void
    {
        $this->skipWithoutJsonSchemaComponent();
        (new ApiPlatformExtension())->load(self::DEFAULT_CONFIG, $this->container);

        $definition = new ChildDefinition('');
        $this->applyAttributeAutoconfiguration($definition, OptedInDefinitionProcessor::class);
        $this->assertArrayHasKey('api_platform.json_schema.definition_processor', $definition->getTags());

        $plain = new ChildDefinition('');
        $this->applyAttributeAutoconfiguration($plain, PlainDefinitionProcessor::class);
        $this->assertSame([], $plain->getTags());
    }

    public function testJsonSchemaDefinitionProcessorAttributeRequiresTheInterface(): void
    {
        $this->skipWithoutJsonSchemaComponent();
        (new ApiPlatformExtension())->load(self::DEFAULT_CONFIG, $this->container);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(\sprintf('should implement %s', DefinitionProcessorInterface::class));
        $this->applyAttributeAutoconfiguration(new ChildDefinition(''), InvalidDefinitionProcessor::class);
    }

    private function skipWithoutJsonSchemaComponent(): void
    {
        if (!interface_exists(DefinitionProcessorInterface::class)) {
            $this->markTestSkipped('symfony/json-schema is not installed.');
        }
    }

    private function applyAttributeAutoconfiguration(ChildDefinition $definition, string $class): void
    {
        $reflector = new \ReflectionClass($class);
        foreach ($reflector->getAttributes(AsJsonSchemaDefinitionProcessor::class) as $attribute) {
            foreach ($this->container->getAttributeAutoconfigurators()[AsJsonSchemaDefinitionProcessor::class] ?? [] as $configurator) {
                $configurator($definition, $attribute->newInstance(), $reflector);
            }
        }
    }

    public function testItRegistersMetadataConfiguration(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['mapping']['imports'] = [__DIR__.'/php'];
        (new ApiPlatformExtension())->load($config, $this->container);

        $emptyPhpFile = realpath(__DIR__.'/php/empty_file.php');
        $this->assertContainerHasService('api_platform.metadata.resource_extractor.php_file');
        $this->assertSame([$emptyPhpFile], $this->container->getDefinition('api_platform.metadata.resource_extractor.php_file')->getArgument(0));
    }

    public function testPaginationMaximumItemsPerPageIsNotSet(): void
    {
        $config = self::DEFAULT_CONFIG;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertTrue($this->container->hasParameter('api_platform.collection.pagination.maximum_items_per_page'));
        $this->assertSame(30, $this->container->getParameter('api_platform.collection.pagination.maximum_items_per_page'));
    }

    public function testPaginationMaximumItemsPerPageIsSetWithNull(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['defaults']['pagination_maximum_items_per_page'] = null;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertTrue($this->container->hasParameter('api_platform.collection.pagination.maximum_items_per_page'));
        $this->assertNull($this->container->getParameter('api_platform.collection.pagination.maximum_items_per_page'));
    }

    public function testPaginationMaximumItemsPerPageIsSetWithExplicitValue(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['defaults']['pagination_maximum_items_per_page'] = 22;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertSame(22, $this->container->getParameter('api_platform.collection.pagination.maximum_items_per_page'));
    }

    public function testPaginationMaximumItemsPerPageIsSetWithZero(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['defaults']['pagination_maximum_items_per_page'] = 0;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertSame(0, $this->container->getParameter('api_platform.collection.pagination.maximum_items_per_page'));
    }

    public function testPaginationMaximumItemsPerPageWhenDefaultsKeyIsMissing(): void
    {
        $config = self::DEFAULT_CONFIG;
        unset($config['api_platform']['defaults']);
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertTrue($this->container->hasParameter('api_platform.collection.pagination.maximum_items_per_page'));
        $this->assertSame(30, $this->container->getParameter('api_platform.collection.pagination.maximum_items_per_page'));
    }

    /**
     * @see https://github.com/api-platform/core/issues/8201
     */
    public function testPropertyInfoExtractorsDoNotLeakIntoFrameworkPropertyInfo(): void
    {
        $config = self::DEFAULT_CONFIG;
        (new ApiPlatformExtension())->load($config, $this->container);

        $services = ['api_platform.property_info.reflection_extractor'];
        if (class_exists(\phpDocumentor\Reflection\DocBlockFactory::class)) {
            $services[] = 'api_platform.property_info.php_doc_extractor';
        }
        if (class_exists(\PHPStan\PhpDocParser\Parser\PhpDocParser::class) && class_exists(\phpDocumentor\Reflection\Types\ContextFactory::class)) {
            $services[] = 'api_platform.property_info.phpstan_extractor';
        }

        foreach ($services as $service) {
            $this->assertContainerHasService($service);
            $tags = $this->container->getDefinition($service)->getTags();
            foreach ($tags as $name => $_) {
                $this->assertStringStartsNotWith('property_info.', $name, \sprintf('Service "%s" must not use the global "property_info.*" tag namespace (leaks into Symfony\'s property_info and breaks the validator chain — issue #8201). Found tag "%s".', $service, $name));
            }
        }

        $apiPlatformPropertyInfo = $this->container->getDefinition('api_platform.property_info');
        foreach ($apiPlatformPropertyInfo->getArguments() as $arg) {
            if ($arg instanceof TaggedIteratorArgument) {
                $this->assertStringStartsWith('api_platform.property_info.', $arg->getTag(), \sprintf('api_platform.property_info must consume only "api_platform.property_info.*" private tags; found "%s".', $arg->getTag()));
            }
        }
    }

    /**
     * @see https://github.com/api-platform/core/issues/8332
     */
    public function testCachePoolClearerClearsPropertyInfoAndOperationMetadataCaches(): void
    {
        $this->container->setParameter('kernel.debug', true);
        $config = self::DEFAULT_CONFIG;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertContainerHasService('api_platform.cache_warmer.cache_pool_clearer');
        $pools = $this->container->getDefinition('api_platform.cache_warmer.cache_pool_clearer')->getArgument(1);
        $this->assertContains('cache.property_info', $pools);
        $this->assertContains('api_platform.cache.metadata.operation', $pools);
    }

    /**
     * @see https://github.com/api-platform/core/issues/8095
     */
    public function testHttpCachePurgersRegisteredWhenInvalidationDisabled(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['http_cache']['invalidation']['enabled'] = false;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertContainerHasService('api_platform.http_cache.purger.varnish.ban');
        $this->assertContainerHasService('api_platform.http_cache.purger.varnish.xkey');
        $this->assertContainerHasService('api_platform.http_cache.purger.souin');
        $this->assertContainerHasAlias('api_platform.http_cache.purger.varnish');

        $this->assertNotContainerHasService('api_platform.doctrine.listener.http_cache.purge');
        $this->assertNotContainerHasService('api_platform.http_cache_purger.processor.add_tags');
        $this->assertFalse($this->container->hasAlias('api_platform.http_cache.purger'));
    }

    /**
     * @see https://github.com/api-platform/core/issues/8095
     */
    public function testHttpCachePurgersAndListenerRegisteredWhenInvalidationEnabled(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['http_cache']['invalidation']['enabled'] = true;
        $config['api_platform']['doctrine']['enabled'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertContainerHasService('api_platform.http_cache.purger.varnish.ban');
        $this->assertContainerHasService('api_platform.http_cache.purger.varnish.xkey');
        $this->assertContainerHasService('api_platform.http_cache.purger.souin');
        $this->assertContainerHasAlias('api_platform.http_cache.purger.varnish');

        $this->assertContainerHasService('api_platform.doctrine.listener.http_cache.purge');
        $this->assertContainerHasService('api_platform.http_cache_purger.processor.add_tags');
        $this->assertContainerHasAlias('api_platform.http_cache.purger');
    }

    public function testHttpCachePurgeListenerRegisteredForMongoDbOdmWhenInvalidationEnabled(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['http_cache']['invalidation']['enabled'] = true;
        $config['api_platform']['doctrine']['enabled'] = false;
        $config['api_platform']['doctrine_mongodb_odm']['enabled'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertContainerHasService('api_platform.doctrine_mongodb.odm.listener.http_cache.purge');
        $this->assertNotContainerHasService('api_platform.doctrine.listener.http_cache.purge');

        $tags = $this->container->getDefinition('api_platform.doctrine_mongodb.odm.listener.http_cache.purge')->getTags();
        $this->assertSame([['event' => 'onFlush'], ['event' => 'postFlush']], $tags['doctrine_mongodb.odm.event_listener']);
    }

    public function testPurgeTagsProcessorsDecorateDoctrineOrmProcessorsWhenInvalidationEnabled(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['http_cache']['invalidation']['enabled'] = true;
        $config['api_platform']['doctrine']['enabled'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertSame('api_platform.doctrine.orm.state.persist_processor', $this->container->getDefinition('api_platform.doctrine.orm.http_cache.purge_tags.persist_processor')->getDecoratedService()[0]);
        $this->assertSame('api_platform.doctrine.orm.state.remove_processor', $this->container->getDefinition('api_platform.doctrine.orm.http_cache.purge_tags.remove_processor')->getDecoratedService()[0]);
    }

    public function testPurgeTagsProcessorsDecorateMongoDbOdmProcessorsWhenInvalidationEnabled(): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform']['http_cache']['invalidation']['enabled'] = true;
        $config['api_platform']['doctrine']['enabled'] = false;
        $config['api_platform']['doctrine_mongodb_odm']['enabled'] = true;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertSame('api_platform.doctrine_mongodb.odm.state.persist_processor', $this->container->getDefinition('api_platform.doctrine_mongodb.odm.http_cache.purge_tags.persist_processor')->getDecoratedService()[0]);
        $this->assertSame('api_platform.doctrine_mongodb.odm.state.remove_processor', $this->container->getDefinition('api_platform.doctrine_mongodb.odm.http_cache.purge_tags.remove_processor')->getDecoratedService()[0]);
        $this->assertNotContainerHasService('api_platform.doctrine.orm.http_cache.purge_tags.persist_processor');
    }

    public function testResourcePolymorphismIsDisabledByDefault(): void
    {
        $config = self::DEFAULT_CONFIG;
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertNotContainerHasService('api_platform.serializer.subtype_resolver');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, ?string}>
     */
    public static function resourcePolymorphismConfigProvider(): iterable
    {
        yield 'serializer' => [['serializer' => ['discriminator_map' => true]], null];
    }

    /**
     * @param array<string, mixed> $polymorphismConfig
     */
    #[DataProvider('resourcePolymorphismConfigProvider')]
    public function testResourcePolymorphismCanBeEnabled(array $polymorphismConfig, ?string $loader): void
    {
        $config = self::DEFAULT_CONFIG;
        $config['api_platform'] = $polymorphismConfig + $config['api_platform'];
        (new ApiPlatformExtension())->load($config, $this->container);

        $this->assertContainerHasService('api_platform.serializer.subtype_resolver');
        if (null !== $loader) {
            $this->assertContainerHasService($loader);
        }
    }
}
