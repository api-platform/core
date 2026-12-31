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

namespace ApiPlatform\Symfony\Bundle\DependencyInjection;

use ApiPlatform\Doctrine\Odm\Extension\AggregationCollectionExtensionInterface;
use ApiPlatform\Doctrine\Odm\Extension\AggregationItemExtensionInterface;
use ApiPlatform\Doctrine\Odm\Filter\AbstractFilter as DoctrineMongoDbOdmAbstractFilter;
use ApiPlatform\Doctrine\Odm\State\LinksHandlerInterface as OdmLinksHandlerInterface;
use ApiPlatform\Doctrine\Orm\Extension\EagerLoadingExtension;
use ApiPlatform\Doctrine\Orm\Extension\FilterEagerLoadingExtension;
use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface as DoctrineQueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Filter\AbstractFilter as DoctrineOrmAbstractFilter;
use ApiPlatform\Doctrine\Orm\State\LinksHandlerInterface as OrmLinksHandlerInterface;
use ApiPlatform\Elasticsearch\Extension\RequestBodySearchCollectionExtensionInterface;
use ApiPlatform\GraphQl\Error\ErrorHandlerInterface;
use ApiPlatform\GraphQl\Executor;
use ApiPlatform\GraphQl\Resolver\MutationResolverInterface;
use ApiPlatform\GraphQl\Resolver\QueryCollectionResolverInterface;
use ApiPlatform\GraphQl\Resolver\QueryItemResolverInterface;
use ApiPlatform\GraphQl\Type\Definition\TypeInterface as GraphQlTypeInterface;
use ApiPlatform\HttpCache\PurgerInterface;
use ApiPlatform\HttpCache\PurgeTagProviderInterface;
use ApiPlatform\JsonApi\Serializer\ItemNormalizer as JsonApiItemNormalizer;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\AsJsonSchemaDefinitionProcessor;
use ApiPlatform\Metadata\AsOperationMutator;
use ApiPlatform\Metadata\AsResourceMutator;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\FilterInterface;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\DeleteMutation;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\GraphQl\Subscription;
use ApiPlatform\Metadata\HeaderParameter;
use ApiPlatform\Metadata\McpResource;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\OperationMutatorInterface;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\ResourceMutatorInterface;
use ApiPlatform\Metadata\ScalarHeaderParameter;
use ApiPlatform\Metadata\UriVariableTransformerInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\OpenApi\Model\Tag;
use ApiPlatform\RamseyUuid\Serializer\UuidDenormalizer;
use ApiPlatform\State\ApiResource\Error;
use ApiPlatform\State\ParameterProviderInterface;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\Symfony\Validator\Metadata\Property\Restriction\PropertySchemaRestrictionMetadataInterface;
use ApiPlatform\Symfony\Validator\ValidationGroupsGeneratorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use Composer\InstalledVersions;
use Doctrine\Persistence\ManagerRegistry;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use Ramsey\Uuid\Uuid;
use Symfony\AI\McpBundle\McpBundle;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpClient\ScopingHttpClient;
use Symfony\Component\JsonSchema\DefinitionProcessor\DefinitionProcessorInterface;
use Symfony\Component\JsonSchema\SchemaGenerator;
use Symfony\Component\JsonStreamer\JsonStreamWriter;
use Symfony\Component\ObjectMapper\ObjectMapper;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter;
use Symfony\Component\Serializer\Normalizer\NumberNormalizer;
use Symfony\Component\Uid\AbstractUid;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\WebLink\JsonLinksetSerializer;
use Symfony\Component\Yaml\Yaml;
use Twig\Environment;

/**
 * The extension of this bundle.
 *
 * @author Kévin Dunglas <dunglas@gmail.com>
 */
final class ApiPlatformExtension extends Extension implements PrependExtensionInterface
{
    /**
     * {@inheritdoc}
     */
    public function prepend(ContainerBuilder $container): void
    {
        if (isset($container->getExtensions()['framework'])) {
            $container->prependExtensionConfig('framework', [
                'serializer' => [
                    'enabled' => true,
                ],
            ]);
            $container->prependExtensionConfig('framework', [
                'property_info' => [
                    'enabled' => true,
                ],
            ]);
        }
        if (isset($container->getExtensions()['lexik_jwt_authentication'])) {
            $container->prependExtensionConfig('lexik_jwt_authentication', [
                'api_platform' => [
                    'enabled' => true,
                ],
            ]);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));

        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);
        $container->setParameter('api_platform.use_symfony_listeners', $config['use_symfony_listeners']);

        $formats = $this->getFormats($config['formats']);
        $patchFormats = $this->getFormats($config['patch_formats']);
        $errorFormats = $this->getFormats($config['error_formats']);
        $docsFormats = $this->getFormats($config['docs_formats']);

        if (!$config['enable_docs']) {
            // JSON-LD documentation format is mandatory, even if documentation is disabled.
            $docsFormats = isset($formats['jsonld']) ? ['jsonld' => ['application/ld+json']] : [];
            // If documentation is disabled, the Hydra documentation for all the resources is hidden by default.
            if (!isset($config['defaults']['hideHydraOperation']) && !isset($config['defaults']['hide_hydra_operation'])) {
                $config['defaults']['hideHydraOperation'] = true;
            }
            // Disabling docs is a master switch: also disable Swagger UI and ReDoc
            // to prevent HTML documentation from being served on resource endpoints.
            $config['enable_swagger_ui'] = false;
            $config['enable_re_doc'] = false;
            $config['enable_scalar'] = false;
        }
        $jsonSchemaFormats = $config['jsonschema_formats'];

        if (!$jsonSchemaFormats) {
            foreach (array_merge(array_keys($formats), array_keys($errorFormats)) as $f) {
                // Distinct JSON-based formats must have names that start with 'json'
                if (str_starts_with($f, 'json')) {
                    $jsonSchemaFormats[$f] = true;
                }
            }
        }

        if (!isset($errorFormats['json'])) {
            $errorFormats['json'] = ['application/problem+json', 'application/json'];
        }

        if (!isset($errorFormats['jsonproblem'])) {
            $errorFormats['jsonproblem'] = ['application/problem+json'];
        }

        if (isset($formats['jsonapi']) && !isset($patchFormats['jsonapi'])) {
            $patchFormats['jsonapi'] = ['application/vnd.api+json'];
        }

        // McpToolProvider requires Symfony's object_mapper service; mirror FrameworkBundle's gate so we don't try to wire it when object-mapper is dev-only.
        $mcpEnabled = ($config['mcp']['enabled'] ?? false) && class_exists(McpBundle::class) && ContainerBuilder::willBeAvailable('symfony/object-mapper', ObjectMapperInterface::class, ['symfony/framework-bundle']);
        // kernel listeners never run for a JSON-RPC tool call, so MCP needs its own provider chain
        $mcpProviderChain = $mcpEnabled && $config['use_symfony_listeners'];

        $this->registerCommonConfiguration($container, $config, $loader, $formats, $patchFormats, $errorFormats, $docsFormats);
        $this->registerMetadataConfiguration($container, $config, $loader);
        $this->registerOAuthConfiguration($container, $config);
        $this->registerOpenApiConfiguration($container, $config, $loader);
        $this->registerSwaggerConfiguration($container, $config, $loader);
        $this->registerApiCatalogConfiguration($container, $config, $loader);
        $this->registerJsonApiConfiguration($container, $formats, $loader, $config);
        $this->registerJsonLdHydraConfiguration($container, $formats, $loader, $config);
        $this->registerJsonHalConfiguration($formats, $loader);
        $this->registerJsonProblemConfiguration($errorFormats, $loader);
        $this->registerGraphQlConfiguration($container, $config, $loader);
        $this->registerCacheConfiguration($container);
        $this->registerDoctrineOrmConfiguration($container, $config, $loader);
        $this->registerDoctrineMongoDbOdmConfiguration($container, $config, $loader);
        $this->registerHttpCacheConfiguration($container, $config, $loader);
        $this->registerValidatorConfiguration($container, $config, $loader, $mcpProviderChain);
        $this->registerDataCollectorConfiguration($container, $config, $loader);
        $this->registerMercureConfiguration($container, $config, $loader);
        $this->registerMessengerConfiguration($container, $config, $loader);
        $this->registerElasticsearchConfiguration($container, $config, $loader);
        $this->registerSecurityConfiguration($container, $config, $loader, $mcpProviderChain);
        $this->registerMakerConfiguration($container, $config, $loader);
        $this->registerArgumentResolverConfiguration($loader);
        $this->registerLinkSecurityConfiguration($loader, $config);
        $this->registerJsonStreamerConfiguration($container, $loader, $formats, $config);

        // willBeAvailable mirrors FrameworkBundle's own gate: when symfony/object-mapper is in dev-only,
        // FrameworkBundle skips object_mapper.php and the "object_mapper" service we alias to does not exist.
        if (class_exists(ObjectMapper::class) && ContainerBuilder::willBeAvailable('symfony/object-mapper', ObjectMapperInterface::class, ['symfony/framework-bundle'])) {
            $loader->load('state/object_mapper.php');
            $loader->load($config['use_symfony_listeners'] ? 'symfony/object_mapper.php' : 'state/object_mapper_processor.php');
        }

        $container->setParameter('api_platform.mcp.format', $config['mcp']['format'] ?? null);
        $container->setParameter('api_platform.mcp.servers', $config['mcp']['servers'] ?? []);

        if ($mcpEnabled) {
            $loader->load('mcp/mcp.php');
            $loader->load($mcpProviderChain ? 'mcp/events.php' : 'mcp/state.php');
        }

        $container->registerForAutoconfiguration(FilterInterface::class)
            ->addTag('api_platform.filter');
        $container->registerForAutoconfiguration(ProviderInterface::class)
            ->addTag('api_platform.state_provider');
        $container->registerForAutoconfiguration(ProcessorInterface::class)
            ->addTag('api_platform.state_processor');
        $container->registerForAutoconfiguration(UriVariableTransformerInterface::class)
            ->addTag('api_platform.uri_variables.transformer');
        $container->registerForAutoconfiguration(ParameterProviderInterface::class)
            ->addTag('api_platform.parameter_provider');
        $container->registerForAutoconfiguration(PurgeTagProviderInterface::class)
            ->addTag('api_platform.http_cache.purge_tag_provider');

        if (interface_exists(DefinitionProcessorInterface::class)) {
            $container->registerAttributeForAutoconfiguration(
                AsJsonSchemaDefinitionProcessor::class,
                static function (ChildDefinition $definition, AsJsonSchemaDefinitionProcessor $attribute, \ReflectionClass $reflector): void {
                    if (!is_a($reflector->name, DefinitionProcessorInterface::class, true)) {
                        throw new RuntimeException(\sprintf('JSON Schema definition processor "%s" should implement %s', $reflector->name, DefinitionProcessorInterface::class));
                    }

                    $definition->addTag('api_platform.json_schema.definition_processor');
                },
            );
        }

        $container->registerAttributeForAutoconfiguration(
            AsResourceMutator::class,
            static function (ChildDefinition $definition, AsResourceMutator $attribute, \ReflectionClass $reflector): void {
                if (!is_a($reflector->name, ResourceMutatorInterface::class, true)) {
                    throw new RuntimeException(\sprintf('Resource mutator "%s" should implement %s', $reflector->name, ResourceMutatorInterface::class));
                }

                $definition->addTag('api_platform.resource_mutator', [
                    'resourceClass' => $attribute->resourceClass,
                ]);
            },
        );

        $container->registerAttributeForAutoconfiguration(
            AsOperationMutator::class,
            static function (ChildDefinition $definition, AsOperationMutator $attribute, \ReflectionClass $reflector): void {
                if (!is_a($reflector->name, OperationMutatorInterface::class, true)) {
                    throw new RuntimeException(\sprintf('Operation mutator "%s" should implement %s', $reflector->name, OperationMutatorInterface::class));
                }

                $definition->addTag('api_platform.operation_mutator', [
                    'operationName' => $attribute->operationName,
                ]);
            },
        );

        foreach ([
            McpTool::class,
            McpResource::class,
            Patch::class,
            Delete::class,
            DeleteMutation::class,
            Subscription::class,
            Query::class,
            Get::class,
            QueryParameter::class,
            Mutation::class,
            QueryCollection::class,
            NotExposed::class,
            HeaderParameter::class,
            ScalarHeaderParameter::class,
            Post::class,
            GetCollection::class,
            Put::class,
            ApiResource::class,
        ] as $class) {
            $container->registerAttributeForAutoconfiguration($class, static function (ChildDefinition $definition): void {
                $definition->setAbstract(true)
                    ->addTag('api_platform.resource');
            });
        }

        if (!$container->has('api_platform.state.item_provider')) {
            $container->setAlias('api_platform.state.item_provider', 'api_platform.state_provider.object');
        }

        if ($container->getParameter('kernel.debug')) {
            $this->injectStopwatch($container);
        }
    }

    private function injectStopwatch(ContainerBuilder $container): void
    {
        $services = [
            'api_platform.state_processor.add_link_header',
            'api_platform.state_processor.respond',
            'api_platform.state_processor.serialize',
            'api_platform.state_processor.write',
            'api_platform.state_provider.content_negotiation',
            'api_platform.state_provider.deserialize',
            'api_platform.state_provider.parameter',
            'api_platform.state_provider.read',
        ];

        foreach ($services as $id) {
            if (!$container->hasDefinition($id)) {
                continue;
            }

            $definition = $container->getDefinition($id);
            $definition->addMethodCall('setStopwatch', [new Reference('debug.stopwatch', ContainerBuilder::IGNORE_ON_INVALID_REFERENCE)]);
        }
    }

    private function registerCommonConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader, array $formats, array $patchFormats, array $errorFormats, array $docsFormats): void
    {
        $loader->load('state/state.php');
        $loader->load('symfony/symfony.php');
        $loader->load('api.php');
        $loader->load('filter.php');

        if (class_exists(\PhpParser\ParserFactory::class) && interface_exists(\ApiPlatform\Doctrine\Common\Filter\DateFilterInterface::class)) {
            $loader->load('upgrade.php');
        }

        if (class_exists(UuidDenormalizer::class) && class_exists(Uuid::class)) {
            $loader->load('ramsey_uuid.php');
        }

        if (class_exists(AbstractUid::class)) {
            $loader->load('symfony/uid.php');
        }

        // symfony/serializer:7.3 added the NumberNormalizer
        // symfony/framework-bundle:7.3 added the serializer.normalizer.number` service
        // if symfony/serializer >= 7.3 and symfony/framework-bundle < 7.3, the service is registred
        if (class_exists(NumberNormalizer::class) && !$container->has('serializer.normalizer.number')) {
            $numberNormalizerDefinition = new Definition(NumberNormalizer::class);
            $numberNormalizerDefinition->addTag('serializer.normalizer', ['built_in' => true, 'priority' => -915]);
            $container->setDefinition('serializer.normalizer.number', $numberNormalizerDefinition);
        }

        if (!$config['serializer']['discriminator_map']) {
            $container->removeDefinition('api_platform.serializer.subtype_resolver');
            $container->setParameter('api_platform.serializer.resource_polymorphism', false);
        } else {
            $container->setParameter('api_platform.serializer.resource_polymorphism', true);
        }

        $defaultContext = ['hydra_prefix' => $config['serializer']['hydra_prefix']] + ($container->hasParameter('serializer.default_context') ? $container->getParameter('serializer.default_context') : []);

        $container->setParameter('api_platform.serializer.default_context', $defaultContext);
        if (!$container->hasParameter('serializer.default_context')) {
            $container->setParameter('serializer.default_context', $container->getParameter('api_platform.serializer.default_context'));
        }
        $container->setParameter('api_platform.controller_operations', []);
        $container->setParameter('api_platform.controller_operation_resources', []);
        $loader->load('symfony/controller_operation.php');
        if ($config['use_symfony_listeners']) {
            $loader->load('symfony/events.php');
        } else {
            $loader->load('symfony/controller.php');
            $loader->load('state/provider.php');
            $loader->load('state/processor.php');
        }
        $loader->load('state/parameter_provider.php');

        $container->setParameter('api_platform.enable_entrypoint', $config['enable_entrypoint']);
        $container->setParameter('api_platform.enable_docs', $config['enable_docs']);
        $container->setParameter('api_platform.enable_head_request_optimization', $config['enable_head_request_optimization']);
        $container->setParameter('api_platform.title', $config['title']);
        $container->setParameter('api_platform.description', $config['description']);
        $container->setParameter('api_platform.version', $config['version']);
        $container->setParameter('api_platform.show_webby', $config['show_webby']);
        $container->setParameter('api_platform.url_generation_strategy', $config['defaults']['url_generation_strategy'] ?? UrlGeneratorInterface::ABS_PATH);
        $container->setParameter('api_platform.exception_to_status', $config['exception_to_status']);
        $container->setParameter('api_platform.formats', $formats);
        $container->setParameter('api_platform.patch_formats', $patchFormats);
        $container->setParameter('api_platform.error_formats', $errorFormats);
        $container->setParameter('api_platform.docs_formats', $docsFormats);
        // The entrypoint only has normalizers for hypermedia formats (jsonld, jsonhal, jsonapi) and a
        // dedicated Swagger UI code path for html. Other documentation formats (e.g. openapi, yamlopenapi)
        // have no Entrypoint normalizer and must not be advertised, otherwise content negotiation lets them
        // through and the Symfony ObjectNormalizer fallback leaks the internal ResourceNameCollection FQCNs.
        $container->setParameter('api_platform.entrypoint_formats', array_intersect_key($docsFormats, array_flip(['jsonld', 'jsonhal', 'halforms', 'jsonapi', 'html'])));
        $container->setParameter('api_platform.jsonschema_formats', []);
        $container->setParameter('api_platform.eager_loading.enabled', $this->isConfigEnabled($container, $config['eager_loading']));
        $container->setParameter('api_platform.eager_loading.max_joins', $config['eager_loading']['max_joins']);
        $container->setParameter('api_platform.eager_loading.fetch_partial', $config['eager_loading']['fetch_partial']);
        $container->setParameter('api_platform.eager_loading.force_eager', $config['eager_loading']['force_eager']);
        $container->setParameter('api_platform.eager_loading.honor_fetch_eager', $config['eager_loading']['honor_fetch_eager']);
        $container->setParameter('api_platform.collection.exists_parameter_name', $config['collection']['exists_parameter_name']);
        $container->setParameter('api_platform.collection.order', $config['collection']['order']);
        $container->setParameter('api_platform.collection.order_parameter_name', $config['collection']['order_parameter_name']);
        $container->setParameter('api_platform.collection.order_nulls_comparison', $config['collection']['order_nulls_comparison']);
        $container->setParameter('api_platform.collection.pagination.enabled', $config['defaults']['pagination_enabled'] ?? true);
        $container->setParameter('api_platform.collection.pagination.partial', $config['defaults']['pagination_partial'] ?? false);
        $container->setParameter('api_platform.collection.pagination.client_enabled', $config['defaults']['pagination_client_enabled'] ?? false);
        $container->setParameter('api_platform.collection.pagination.client_items_per_page', $config['defaults']['pagination_client_items_per_page'] ?? false);
        $container->setParameter('api_platform.collection.pagination.client_partial', $config['defaults']['pagination_client_partial'] ?? false);
        $container->setParameter('api_platform.collection.pagination.items_per_page', $config['defaults']['pagination_items_per_page'] ?? 30);
        $container->setParameter('api_platform.collection.pagination.maximum_items_per_page', \array_key_exists('pagination_maximum_items_per_page', $config['defaults'] ?? []) ? $config['defaults']['pagination_maximum_items_per_page'] : 30);
        $container->setParameter('api_platform.collection.pagination.page_parameter_name', $config['defaults']['pagination_page_parameter_name'] ?? $config['collection']['pagination']['page_parameter_name']);
        $container->setParameter('api_platform.collection.pagination.enabled_parameter_name', $config['defaults']['pagination_enabled_parameter_name'] ?? $config['collection']['pagination']['enabled_parameter_name']);
        $container->setParameter('api_platform.collection.pagination.items_per_page_parameter_name', $config['defaults']['pagination_items_per_page_parameter_name'] ?? $config['collection']['pagination']['items_per_page_parameter_name']);
        $container->setParameter('api_platform.collection.pagination.partial_parameter_name', $config['defaults']['pagination_partial_parameter_name'] ?? $config['collection']['pagination']['partial_parameter_name']);
        $container->setParameter('api_platform.collection.pagination', $this->getPaginationDefaults($config['defaults'] ?? [], $config['collection']['pagination']));
        $container->setParameter('api_platform.handle_symfony_errors', $config['handle_symfony_errors'] ?? false);
        $container->setParameter('api_platform.http_cache.etag', $config['defaults']['cache_headers']['etag'] ?? true);
        $container->setParameter('api_platform.http_cache.max_age', $config['defaults']['cache_headers']['max_age'] ?? null);
        $container->setParameter('api_platform.http_cache.shared_max_age', $config['defaults']['cache_headers']['shared_max_age'] ?? null);
        $container->setParameter('api_platform.http_cache.vary', $config['defaults']['cache_headers']['vary'] ?? ['Accept']);
        $container->setParameter('api_platform.http_cache.public', $config['defaults']['cache_headers']['public'] ?? $config['http_cache']['public']);
        $container->setParameter('api_platform.http_cache.stale_while_revalidate', $config['defaults']['cache_headers']['stale_while_revalidate'] ?? null);
        $container->setParameter('api_platform.http_cache.stale_if_error', $config['defaults']['cache_headers']['stale_if_error'] ?? null);
        $container->setParameter('api_platform.http_cache.invalidation.max_header_length', $config['defaults']['cache_headers']['invalidation']['max_header_length'] ?? $config['http_cache']['invalidation']['max_header_length']);
        $container->setParameter('api_platform.http_cache.invalidation.xkey.glue', $config['defaults']['cache_headers']['invalidation']['xkey']['glue'] ?? ' ');

        $container->setAlias('api_platform.path_segment_name_generator', $config['path_segment_name_generator']);
        $container->setAlias('api_platform.inflector', $config['inflector']);

        if ($config['name_converter']) {
            $container->setAlias('api_platform.name_converter', $config['name_converter']);
        }
        $container->setParameter('api_platform.asset_package', $config['asset_package']);
        $normalizedDefaults = $this->normalizeDefaults($config['defaults'] ?? []);
        $container->setParameter('api_platform.defaults', $normalizedDefaults);
        $container->setParameter('api_platform.defaults.parameters', $config['defaults']['parameters'] ?? []);

        if ($container->getParameter('kernel.debug')) {
            $container->removeDefinition('api_platform.serializer.mapping.cache_class_metadata_factory');
        }
    }

    /**
     * This method will be removed in 3.0 when "defaults" will be the regular configuration path for the pagination.
     */
    private function getPaginationDefaults(array $defaults, array $collectionPaginationConfiguration): array
    {
        $paginationOptions = [];

        foreach ($defaults as $key => $value) {
            if (!str_starts_with($key, 'pagination_')) {
                continue;
            }

            $paginationOptions[str_replace('pagination_', '', $key)] = $value;
        }

        return array_merge($collectionPaginationConfiguration, $paginationOptions);
    }

    private function normalizeDefaults(array $defaults): array
    {
        $normalizedDefaults = ['extra_properties' => $defaults['extra_properties'] ?? []];
        unset($defaults['extra_properties']);
        unset($defaults['parameters']);

        $rc = new \ReflectionClass(ApiResource::class);
        $publicProperties = [];
        foreach ($rc->getConstructor()->getParameters() as $param) {
            $publicProperties[$param->getName()] = true;
        }

        $nameConverter = new CamelCaseToSnakeCaseNameConverter();
        foreach ($defaults as $option => $value) {
            if (isset($publicProperties[$nameConverter->denormalize($option)])) {
                $normalizedDefaults[$option] = $value;

                continue;
            }

            $normalizedDefaults['extra_properties'][$option] = $value;
        }

        return $normalizedDefaults;
    }

    private function registerMetadataConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        [$xmlResources, $yamlResources, $phpResources] = $this->getResourcesToWatch($container, $config);

        $container->setParameter('api_platform.class_name_resources', $this->getClassNameResources());

        $loader->load('metadata/resource_name.php');
        $loader->load('metadata/property_name.php');

        // V3 metadata
        $loader->load('metadata/php.php');
        $loader->load('metadata/xml.php');
        $loader->load('metadata/links.php');
        $loader->load('metadata/property.php');
        $loader->load('metadata/resource.php');
        $loader->load('metadata/operation.php');
        $loader->load('metadata/mutator.php');

        $container->getDefinition('api_platform.metadata.resource_extractor.xml')->replaceArgument(0, $xmlResources);
        $container->getDefinition('api_platform.metadata.property_extractor.xml')->replaceArgument(0, $xmlResources);

        if ($config['enable_phpdoc_parser'] && class_exists(PhpDocParser::class)) {
            $loader->load('metadata/php_doc.php');
        }

        if (class_exists(Yaml::class)) {
            $loader->load('metadata/yaml.php');
            $container->getDefinition('api_platform.metadata.resource_extractor.yaml')->replaceArgument(0, $yamlResources);
            $container->getDefinition('api_platform.metadata.property_extractor.yaml')->replaceArgument(0, $yamlResources);
        }

        $container->getDefinition('api_platform.metadata.resource_extractor.php_file')->replaceArgument(0, $phpResources);

        if (!$container->getParameter('api_platform.serializer.resource_polymorphism')) {
            foreach (['attributes' => 4, 'concerns' => 4, 'xml' => 5, 'yaml' => 5] as $factory => $index) {
                if ($container->hasDefinition($id = 'api_platform.metadata.resource.metadata_collection_factory.'.$factory)) {
                    $container->getDefinition($id)->replaceArgument($index, null);
                }
            }
        }
    }

    private function getClassNameResources(): array
    {
        return [
            Error::class,
            ValidationException::class,
        ];
    }

    private function getBundlesResourcesPaths(ContainerBuilder $container, array $config): array
    {
        $bundlesResourcesPaths = [];

        foreach ($container->getParameter('kernel.bundles_metadata') as $bundle) {
            $dirname = $bundle['path'];
            $paths = [
                "$dirname/ApiResource",
                "$dirname/src/ApiResource",
            ];
            foreach (['.yaml', '.yml', '.xml', ''] as $extension) {
                $paths[] = "$dirname/Resources/config/api_resources$extension";
                $paths[] = "$dirname/config/api_resources$extension";
            }
            if ($this->isConfigEnabled($container, $config['doctrine'])) {
                $paths[] = "$dirname/Entity";
                $paths[] = "$dirname/src/Entity";
            }
            if ($this->isConfigEnabled($container, $config['doctrine_mongodb_odm'])) {
                $paths[] = "$dirname/Document";
                $paths[] = "$dirname/src/Document";
            }

            foreach ($paths as $path) {
                if ($container->fileExists($path, false)) {
                    $bundlesResourcesPaths[] = $path;
                }
            }
        }

        return $bundlesResourcesPaths;
    }

    private function getResourcesToWatch(ContainerBuilder $container, array $config): array
    {
        $paths = array_unique(array_merge($this->getBundlesResourcesPaths($container, $config), $config['mapping']['paths']));

        if (!$config['mapping']['paths']) {
            $projectDir = $container->getParameter('kernel.project_dir');
            foreach (["$projectDir/config/api_platform", "$projectDir/src/ApiResource"] as $dir) {
                if (is_dir($dir)) {
                    $paths[] = $dir;
                }
            }

            if ($this->isConfigEnabled($container, $config['doctrine']) && is_dir($doctrinePath = "$projectDir/src/Entity")) {
                $paths[] = $doctrinePath;
            }

            if ($this->isConfigEnabled($container, $config['doctrine_mongodb_odm']) && is_dir($documentPath = "$projectDir/src/Document")) {
                $paths[] = $documentPath;
            }
        }

        $resources = ['yml' => [], 'xml' => [], 'php' => [], 'dir' => []];

        foreach ($config['mapping']['imports'] ?? [] as $path) {
            if (is_dir($path)) {
                foreach (Finder::create()->followLinks()->files()->in($path)->name('/\.php$/')->sortByName() as $file) {
                    $resources[$file->getExtension()][] = $file->getRealPath();
                }

                $resources['dir'][] = $path;
                $container->addResource(new DirectoryResource($path, '/\.php$/'));

                continue;
            }

            if ($container->fileExists($path, false)) {
                if (!str_ends_with($path, '.php')) {
                    throw new RuntimeException(\sprintf('Unsupported mapping type in "%s", supported type is PHP.', $path));
                }

                $resources['php'][] = $path;

                continue;
            }

            throw new RuntimeException(\sprintf('Could not open file or directory "%s".', $path));
        }

        foreach ($paths as $path) {
            if (is_dir($path)) {
                foreach (Finder::create()->followLinks()->files()->in($path)->name('/\.(xml|ya?ml)$/')->sortByName() as $file) {
                    $resources['yaml' === ($extension = $file->getExtension()) ? 'yml' : $extension][] = $file->getRealPath();
                }

                $resources['dir'][] = $path;
                $container->addResource(new DirectoryResource($path, '/\.(xml|ya?ml|php)$/'));

                continue;
            }

            if ($container->fileExists($path, false)) {
                if (!preg_match('/\.(xml|ya?ml)$/', (string) $path, $matches)) {
                    throw new RuntimeException(\sprintf('Unsupported mapping type in "%s", supported types are XML & YAML.', $path));
                }

                $resources['yaml' === $matches[1] ? 'yml' : $matches[1]][] = $path;

                continue;
            }

            throw new RuntimeException(\sprintf('Could not open file or directory "%s".', $path));
        }

        $container->setParameter('api_platform.resource_class_directories', $resources['dir']);

        return [$resources['xml'], $resources['yml'], $resources['php']];
    }

    private function registerOAuthConfiguration(ContainerBuilder $container, array $config): void
    {
        if (!$config['oauth']) {
            return;
        }

        $container->setParameter('api_platform.oauth.enabled', $this->isConfigEnabled($container, $config['oauth']));
        $container->setParameter('api_platform.oauth.clientId', $config['oauth']['clientId']);
        $container->setParameter('api_platform.oauth.clientSecret', $config['oauth']['clientSecret']);
        $container->setParameter('api_platform.oauth.type', $config['oauth']['type']);
        $container->setParameter('api_platform.oauth.flow', $config['oauth']['flow']);
        $container->setParameter('api_platform.oauth.tokenUrl', $config['oauth']['tokenUrl']);
        $container->setParameter('api_platform.oauth.authorizationUrl', $config['oauth']['authorizationUrl']);
        $container->setParameter('api_platform.oauth.refreshUrl', $config['oauth']['refreshUrl']);
        $container->setParameter('api_platform.oauth.scopes', $config['oauth']['scopes']);
        $container->setParameter('api_platform.oauth.pkce', $config['oauth']['pkce']);
    }

    /**
     * Registers the Swagger, ReDoc and Swagger UI configuration.
     */
    private function registerSwaggerConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        foreach (array_keys($config['swagger']['api_keys']) as $keyName) {
            if (!preg_match('/^[a-zA-Z0-9._-]+$/', $keyName)) {
                throw new RuntimeException(\sprintf('The swagger api_keys key "%s" is not valid, it should match "^[a-zA-Z0-9._-]+$"', $keyName));
            }
        }

        $container->setParameter('api_platform.swagger.versions', $config['swagger']['versions']);

        if (!$config['enable_swagger'] && $config['enable_swagger_ui']) {
            throw new RuntimeException('You can not enable the Swagger UI without enabling Swagger, fix this by enabling swagger via the configuration "enable_swagger: true".');
        }

        if (!$config['enable_swagger']) {
            $container->setParameter('api_platform.enable_swagger_ui', false);
            $container->setParameter('api_platform.enable_re_doc', false);
            $container->setParameter('api_platform.enable_scalar', false);

            return;
        }

        $loader->load('openapi.php');

        if (class_exists(Yaml::class)) {
            $loader->load('openapi/yaml.php');
        }

        if ($config['enable_swagger_ui'] || $config['enable_re_doc'] || $config['enable_scalar']) {
            $loader->load('swagger_ui.php');

            if ($config['use_symfony_listeners']) {
                $loader->load('symfony/swagger_ui.php');
            }

            $loader->load('state/swagger_ui.php');
        }

        if (!$config['enable_swagger_ui'] && !$config['enable_re_doc'] && !$config['enable_scalar']) {
            // Remove the listener but keep the controller to allow customizing the path of the UI
            $container->removeDefinition('api_platform.swagger.listener.ui');
        }

        $container->setParameter('api_platform.enable_swagger_ui', $config['enable_swagger_ui']);
        $container->setParameter('api_platform.enable_re_doc', $config['enable_re_doc']);
        $container->setParameter('api_platform.enable_scalar', $config['enable_scalar']);
        $container->setParameter('api_platform.swagger.api_keys', $config['swagger']['api_keys']);
        $container->setParameter('api_platform.swagger.persist_authorization', $config['swagger']['persist_authorization']);
        $container->setParameter('api_platform.swagger.with_credentials', $config['swagger']['with_credentials']);
        $container->setParameter('api_platform.swagger.http_auth', $config['swagger']['http_auth']);
        if ($config['openapi']['swagger_ui_extra_configuration'] && $config['swagger']['swagger_ui_extra_configuration']) {
            throw new RuntimeException('You can not set "swagger_ui_extra_configuration" twice - in "openapi" and "swagger" section.');
        }
        $container->setParameter('api_platform.swagger_ui.extra_configuration', $config['openapi']['swagger_ui_extra_configuration'] ?: $config['swagger']['swagger_ui_extra_configuration']);
        $container->setParameter('api_platform.scalar.extra_configuration', $config['openapi']['scalar_extra_configuration']);
    }

    private function registerApiCatalogConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        if ($config['enable_api_catalog'] && !class_exists(JsonLinksetSerializer::class)) {
            throw new \LogicException('The API catalog cannot be enabled as it requires symfony/web-link 8.2 or later. Try running "composer require symfony/web-link:^8.2", or set "api_platform.enable_api_catalog" to false.');
        }

        // The catalog is anchored on the entrypoint
        $enabled = $config['enable_api_catalog'] && $config['enable_entrypoint'];
        $container->setParameter('api_platform.enable_api_catalog', $enabled);

        if ($enabled) {
            $loader->load('api_catalog.php');
        }
    }

    private function registerJsonApiConfiguration(ContainerBuilder $container, array $formats, PhpFileLoader $loader, array $config): void
    {
        if (!isset($formats['jsonapi'])) {
            return;
        }

        if (!InstalledVersions::isInstalled('api-platform/json-api')) {
            throw new \LogicException('JSON-API support cannot be enabled as the JSON-API component is not installed. Try running "composer require api-platform/json-api".');
        }

        $loader->load('jsonapi.php');
        $loader->load('state/jsonapi.php');

        $useIriAsId = $config['jsonapi']['use_iri_as_id'];
        $strictMemberNames = $config['jsonapi']['strict_member_names'] ?? false;

        $container->getDefinition('api_platform.jsonapi.name_converter.reserved_attribute_name')->replaceArgument(1, $strictMemberNames);
        $container->getDefinition('api_platform.jsonapi.json_schema.schema_factory')->replaceArgument(6, $strictMemberNames);

        $itemNormalizer = $container->getDefinition('api_platform.jsonapi.normalizer.item');
        $itemNormalizer->replaceArgument(7, [
            JsonApiItemNormalizer::ALLOW_CLIENT_GENERATED_ID => $config['jsonapi']['allow_client_generated_id'] ?? false,
            JsonApiItemNormalizer::STRICT_RESOURCE_TYPE => $config['jsonapi']['strict_resource_type'] ?? false,
        ]);
        $itemNormalizer->addArgument($useIriAsId);
        $itemNormalizer->addArgument(new Reference('api_platform.jsonapi.resource_linkage_resolver'));

        $itemDenormalizer = $container->getDefinition('api_platform.jsonapi.denormalizer.item');
        $itemDenormalizer->replaceArgument(7, [
            JsonApiItemNormalizer::ALLOW_CLIENT_GENERATED_ID => $config['jsonapi']['allow_client_generated_id'] ?? false,
            JsonApiItemNormalizer::STRICT_RESOURCE_TYPE => $config['jsonapi']['strict_resource_type'] ?? false,
        ]);
        $itemDenormalizer->addArgument($useIriAsId);
    }

    private function registerJsonLdHydraConfiguration(ContainerBuilder $container, array $formats, PhpFileLoader $loader, array $config): void
    {
        if (!isset($formats['jsonld'])) {
            return;
        }

        if ($config['use_symfony_listeners']) {
            $loader->load('symfony/jsonld.php');
        } else {
            $loader->load('state/jsonld.php');
        }

        $loader->load('state/hydra.php');
        $loader->load('jsonld.php');
        $loader->load('hydra.php');

        if (!$container->has('api_platform.json_schema.schema_factory')) {
            $container->removeDefinition('api_platform.hydra.json_schema.schema_factory');
        }

        if ($config['json_schema']['generator'] && $container->hasDefinition('api_platform.hydra.json_schema.schema_factory')) {
            $container->getDefinition('api_platform.hydra.json_schema.schema_factory')->setArgument('$addReferencedItemBaseSchemas', true);
        }
    }

    private function registerJsonHalConfiguration(array $formats, PhpFileLoader $loader): void
    {
        if (!isset($formats['jsonhal']) && !isset($formats['halforms'])) {
            return;
        }

        if (!InstalledVersions::isInstalled('api-platform/hal')) {
            throw new \LogicException('HAL support cannot be enabled as the HAL component is not installed. Try running "composer require api-platform/hal".');
        }

        $loader->load('hal.php');
    }

    private function registerJsonProblemConfiguration(array $errorFormats, PhpFileLoader $loader): void
    {
        if (!isset($errorFormats['jsonproblem'])) {
            return;
        }

        $loader->load('problem.php');
    }

    private function registerGraphQlConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        $enabled = $this->isConfigEnabled($container, $config['graphql']);
        $graphqlIntrospectionEnabled = $enabled && $this->isConfigEnabled($container, $config['graphql']['introspection']);
        $graphiqlEnabled = $enabled && $this->isConfigEnabled($container, $config['graphql']['graphiql']);
        $maxQueryDepth = (int) $config['graphql']['max_query_depth'];
        $maxQueryComplexity = (int) $config['graphql']['max_query_complexity'];

        $container->setParameter('api_platform.graphql.enabled', $enabled);
        $container->setParameter('api_platform.graphql.max_query_depth', $maxQueryDepth);
        $container->setParameter('api_platform.graphql.max_query_complexity', $maxQueryComplexity);
        $container->setParameter('api_platform.graphql.introspection.enabled', $graphqlIntrospectionEnabled);
        $container->setParameter('api_platform.graphql.graphiql.enabled', $graphiqlEnabled);
        $container->setParameter('api_platform.graphql.collection.pagination', $config['graphql']['collection']['pagination']);

        if (!$enabled) {
            return;
        }

        if (!class_exists(Executor::class)) {
            throw new \RuntimeException('Graphql is enabled but not installed, run: composer require "api-platform/graphql".');
        }

        $container->setParameter('api_platform.graphql.default_ide', $config['graphql']['default_ide']);
        $container->setParameter('api_platform.graphql.nesting_separator', $config['graphql']['nesting_separator']);

        $loader->load('graphql.php');

        if (!class_exists(Environment::class) || !isset($container->getParameter('kernel.bundles')['TwigBundle'])) {
            if ($graphiqlEnabled) {
                throw new RuntimeException(\sprintf('GraphiQL interfaces depend on Twig. Please activate TwigBundle for the %s environnement or disable GraphiQL.', $container->getParameter('kernel.environment')));
            }
            $container->removeDefinition('api_platform.graphql.action.graphiql');
        }

        $container->registerForAutoconfiguration(QueryItemResolverInterface::class)
            ->addTag('api_platform.graphql.resolver');
        $container->registerForAutoconfiguration(QueryCollectionResolverInterface::class)
            ->addTag('api_platform.graphql.resolver');
        $container->registerForAutoconfiguration(MutationResolverInterface::class)
            ->addTag('api_platform.graphql.resolver');
        $container->registerForAutoconfiguration(GraphQlTypeInterface::class)
            ->addTag('api_platform.graphql.type');
        $container->registerForAutoconfiguration(ErrorHandlerInterface::class)
            ->addTag('api_platform.graphql.error_handler');
    }

    private function registerCacheConfiguration(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('kernel.debug') || !$container->getParameter('kernel.debug')) {
            $container->removeDefinition('api_platform.cache_warmer.cache_pool_clearer');
        }
    }

    private function registerDoctrineOrmConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        if (!$this->isConfigEnabled($container, $config['doctrine'])) {
            return;
        }

        if (!InstalledVersions::isInstalled('api-platform/doctrine-orm')) {
            throw new \LogicException('Doctrine support cannot be enabled as the doctrine ORM component is not installed. Try running "composer require api-platform/doctrine-orm".');
        }

        // For older versions of doctrine bridge this allows autoconfiguration for filters
        if (!$container->has(ManagerRegistry::class)) {
            $container->setAlias(ManagerRegistry::class, 'doctrine');
        }

        $container->registerForAutoconfiguration(QueryItemExtensionInterface::class)
            ->addTag('api_platform.doctrine.orm.query_extension.item');
        $container->registerForAutoconfiguration(DoctrineQueryCollectionExtensionInterface::class)
            ->addTag('api_platform.doctrine.orm.query_extension.collection');
        $container->registerForAutoconfiguration(DoctrineOrmAbstractFilter::class);

        $container->registerForAutoconfiguration(OrmLinksHandlerInterface::class)
            ->addTag('api_platform.doctrine.orm.links_handler');

        $loader->load('doctrine_orm.php');

        if ($this->isConfigEnabled($container, $config['graphql'])) {
            $loader->load('graphql/doctrine_orm.php');
        }

        if ($this->isConfigEnabled($container, $config['eager_loading'])) {
            return;
        }

        $container->removeAlias(EagerLoadingExtension::class);
        $container->removeDefinition('api_platform.doctrine.orm.query_extension.eager_loading');
        $container->removeAlias(FilterEagerLoadingExtension::class);
        $container->removeDefinition('api_platform.doctrine.orm.query_extension.filter_eager_loading');
    }

    private function registerDoctrineMongoDbOdmConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        if (!$this->isConfigEnabled($container, $config['doctrine_mongodb_odm'])) {
            return;
        }

        if (!InstalledVersions::isInstalled('api-platform/doctrine-odm')) {
            throw new \LogicException('Doctrine MongoDB ODM support cannot be enabled as the doctrine ODM component is not installed. Try running "composer require api-platform/doctrine-odm".');
        }

        $container->registerForAutoconfiguration(AggregationItemExtensionInterface::class)
            ->addTag('api_platform.doctrine_mongodb.odm.aggregation_extension.item');
        $container->registerForAutoconfiguration(AggregationCollectionExtensionInterface::class)
            ->addTag('api_platform.doctrine_mongodb.odm.aggregation_extension.collection');
        $container->registerForAutoconfiguration(DoctrineMongoDbOdmAbstractFilter::class)
            ->setBindings(['$managerRegistry' => new Reference('doctrine_mongodb')]);
        $container->registerForAutoconfiguration(OdmLinksHandlerInterface::class)
            ->addTag('api_platform.doctrine.odm.links_handler');

        $loader->load('doctrine_mongodb_odm.php');

        if ($this->isConfigEnabled($container, $config['graphql'])) {
            $loader->load('graphql/doctrine_mongodb_odm.php');
        }
    }

    private function registerHttpCacheConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        $loader->load('http_cache.php');

        // Concrete purger services are always registered when the http-cache package is present,
        // so userland can decorate or inject them even when invalidation is disabled (#8095).
        // The invalidation listener, the AddTagsProcessor and the HTTP-client wiring stay gated below.
        if (interface_exists(PurgerInterface::class)) {
            $loader->load('http_cache_purger.php');
        }

        if (!$this->isConfigEnabled($container, $config['http_cache']['invalidation'])) {
            return;
        }

        if ($this->isConfigEnabled($container, $config['doctrine'])) {
            $loader->load('doctrine_orm_http_cache_purger.php');
        }

        if ($this->isConfigEnabled($container, $config['doctrine_mongodb_odm'])) {
            $loader->load('doctrine_odm_http_cache_purger.php');
        }

        $loader->load('state/http_cache_purger.php');

        foreach ($config['http_cache']['invalidation']['scoped_clients'] as $client) {
            $definition = $container->getDefinition($client);
            $definition->addTag('api_platform.http_cache.http_client');
        }

        $urls = $config['http_cache']['invalidation']['urls'];

        foreach ($urls as $key => $url) {
            $definition = new Definition(ScopingHttpClient::class, [new Reference('http_client'), $url, ['base_uri' => $url] + $config['http_cache']['invalidation']['request_options']]);
            $definition->setFactory([ScopingHttpClient::class, 'forBaseUri']);
            $definition->addTag('api_platform.http_cache.http_client');
            $container->setDefinition('api_platform.invalidation_http_client.'.$key, $definition);
        }

        $serviceName = $config['http_cache']['invalidation']['purger'];

        if (!$container->hasDefinition('api_platform.http_cache.purger')) {
            $container->setAlias('api_platform.http_cache.purger', $serviceName);
        }
    }

    /**
     * Normalizes the format from config to the one accepted by Symfony HttpFoundation.
     */
    private function getFormats(array $configFormats): array
    {
        $formats = [];
        foreach ($configFormats as $format => $value) {
            foreach ($value['mime_types'] as $mimeType) {
                $formats[$format][] = $mimeType;
            }
        }

        return $formats;
    }

    private function registerValidatorConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader, bool $mcpProviderChain): void
    {
        if ($this->isValidatorAvailable()) {
            $loader->load('metadata/validator.php');
            $loader->load('validator/validator.php');

            if ($this->isConfigEnabled($container, $config['graphql'])) {
                $loader->load('graphql/validator.php');
            }

            $loader->load($config['use_symfony_listeners'] ? 'validator/events.php' : 'validator/state.php');

            if ($mcpProviderChain) {
                $loader->load('mcp/validator.php');
            }

            $container->registerForAutoconfiguration(ValidationGroupsGeneratorInterface::class)
                ->addTag('api_platform.validation_groups_generator');
            $container->registerForAutoconfiguration(PropertySchemaRestrictionMetadataInterface::class)
                ->addTag('api_platform.metadata.property_schema_restriction');
        }

        if (!$config['validator']) {
            return;
        }

        $container->setParameter('api_platform.validator.serialize_payload_fields', $config['validator']['serialize_payload_fields']);
    }

    private function registerDataCollectorConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        if (!$config['enable_profiler']) {
            return;
        }

        $loader->load('data_collector.php');

        if ($container->hasParameter('kernel.debug') && $container->getParameter('kernel.debug')) {
            $loader->load('debug.php');
        }
    }

    private function registerMercureConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        if (!$this->isConfigEnabled($container, $config['mercure'])) {
            return;
        }

        if (!InstalledVersions::isInstalled('symfony/mercure-bundle')) {
            throw new \LogicException('Mercure support cannot be enabled as the Symfony Mercure Bundle is not installed. Try running "composer require symfony/mercure-bundle".');
        }

        $container->setParameter('api_platform.mercure.include_type', $config['mercure']['include_type']);
        $loader->load('state/mercure.php');

        if ($this->isConfigEnabled($container, $config['doctrine'])) {
            $loader->load('doctrine_orm_mercure_publisher.php');
            if ($config['mercure']['resolve_resource_objects']) {
                $container->getDefinition('api_platform.doctrine.orm.listener.mercure.publish')->setArgument('$resourceObjectResolver', new Reference('api_platform.state.resource_object_resolver'));
            }
        }
        if ($this->isConfigEnabled($container, $config['doctrine_mongodb_odm'])) {
            $loader->load('doctrine_odm_mercure_publisher.php');
            if ($config['mercure']['resolve_resource_objects']) {
                $container->getDefinition('api_platform.doctrine_mongodb.odm.listener.mercure.publish')->setArgument('$resourceObjectResolver', new Reference('api_platform.state.resource_object_resolver'));
            }
        }

        if ($this->isConfigEnabled($container, $config['graphql'])) {
            $loader->load('graphql_mercure.php');
        }
    }

    private function registerMessengerConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        if (!$this->isConfigEnabled($container, $config['messenger'])) {
            return;
        }

        if (!InstalledVersions::isInstalled('symfony/messenger')) {
            throw new \LogicException('Messenger support cannot be enabled as the Symfony Messenger component is not installed. Try running "composer require symfony/messenger".');
        }

        $loader->load('messenger.php');
    }

    private function registerElasticsearchConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        $enabled = $this->isConfigEnabled($container, $config['elasticsearch']);

        $container->setParameter('api_platform.elasticsearch.enabled', $enabled);

        if (!$enabled) {
            return;
        }

        if (!InstalledVersions::isInstalled('api-platform/elasticsearch')) {
            throw new \LogicException('Elasticsearch support cannot be enabled as the Elasticsearch component is not installed. Try running "composer require api-platform/elasticsearch".');
        }

        if ('opensearch' === $config['elasticsearch']['client']) {
            $clientClass = \OpenSearch\Client::class; // @phpstan-ignore class.notFound
        } elseif (!class_exists(\Elasticsearch\Client::class)) {
            // ES v8 and up
            $clientClass = \Elastic\Elasticsearch\Client::class;
        } else {
            // ES v7
            $clientClass = \Elasticsearch\Client::class;
        }

        $clientDefinition = new Definition($clientClass);
        $container->setDefinition('api_platform.elasticsearch.client', $clientDefinition);
        $container->registerForAutoconfiguration(RequestBodySearchCollectionExtensionInterface::class)
            ->addTag('api_platform.elasticsearch.request_body_search_extension.collection');
        $container->setParameter('api_platform.elasticsearch.client', $config['elasticsearch']['client']);
        $container->setParameter('api_platform.elasticsearch.hosts', $config['elasticsearch']['hosts']);
        $container->setParameter('api_platform.elasticsearch.ssl_ca_bundle', $config['elasticsearch']['ssl_ca_bundle']);
        $container->setParameter('api_platform.elasticsearch.ssl_verification', $config['elasticsearch']['ssl_verification']);
        $loader->load('elasticsearch.php');
    }

    private function registerSecurityConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader, bool $mcpProviderChain): void
    {
        /** @var string[] $bundles */
        $bundles = $container->getParameter('kernel.bundles');

        if (!isset($bundles['SecurityBundle'])) {
            return;
        }

        $loader->load('security.php');

        $loader->load('state/security.php');

        if ($mcpProviderChain) {
            $loader->load('mcp/security.php');
        }

        if ($this->isValidatorAvailable()) {
            $loader->load('state/security_validator.php');

            if ($mcpProviderChain) {
                $loader->load('mcp/security_validator.php');
            }
        }

        if ($this->isConfigEnabled($container, $config['graphql'])) {
            $loader->load('graphql/security.php');
        }
    }

    private function isValidatorAvailable(): bool
    {
        return interface_exists(ValidatorInterface::class);
    }

    private function registerOpenApiConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        $container->setParameter('api_platform.openapi.termsOfService', $config['openapi']['termsOfService']);
        $container->setParameter('api_platform.openapi.contact.name', $config['openapi']['contact']['name']);
        $container->setParameter('api_platform.openapi.contact.url', $config['openapi']['contact']['url']);
        $container->setParameter('api_platform.openapi.contact.email', $config['openapi']['contact']['email']);
        $container->setParameter('api_platform.openapi.license.name', $config['openapi']['license']['name']);
        $container->setParameter('api_platform.openapi.license.url', $config['openapi']['license']['url']);
        $container->setParameter('api_platform.openapi.license.identifier', $config['openapi']['license']['identifier']);
        $container->setParameter('api_platform.openapi.overrideResponses', $config['openapi']['overrideResponses']);

        $tags = [];
        foreach ($config['openapi']['tags'] as $tag) {
            $tags[] = new Tag($tag['name'], $tag['description'] ?? null);
        }

        $container->setParameter('api_platform.openapi.tags', $tags);

        $container->setParameter('api_platform.openapi.errorResourceClass', $config['openapi']['error_resource_class'] ?? null);
        $container->setParameter('api_platform.openapi.validationErrorResourceClass', $config['openapi']['validation_error_resource_class'] ?? null);

        $loader->load('json_schema.php');

        if (!$config['json_schema']['generator']) {
            return;
        }

        if (!class_exists(SchemaGenerator::class)) {
            throw new \LogicException('The "api_platform.json_schema.generator" option requires the Symfony JsonSchema component. Try running "composer require symfony/json-schema".');
        }

        $loader->load('json_schema_generator.php');
    }

    private function registerMakerConfiguration(ContainerBuilder $container, array $config, PhpFileLoader $loader): void
    {
        if (!$this->isConfigEnabled($container, $config['maker'])) {
            return;
        }

        $namespaceprefix = $config['maker']['namespace_prefix'] ?? '';
        if ('' !== $namespaceprefix) {
            $namespaceprefix = trim($namespaceprefix, '\\').'\\';
        }
        $container->setParameter('api_platform.maker.namespace_prefix', $namespaceprefix);

        $loader->load('maker.php');
    }

    private function registerArgumentResolverConfiguration(PhpFileLoader $loader): void
    {
        $loader->load('argument_resolver.php');
    }

    private function registerLinkSecurityConfiguration(PhpFileLoader $loader, array $config): void
    {
        $loader->load('link_security.php');
    }

    private function registerJsonStreamerConfiguration(ContainerBuilder $container, PhpFileLoader $loader, array $formats, array $config): void
    {
        if (!$config['enable_json_streamer']) {
            return;
        }

        if (!class_exists(JsonStreamWriter::class)) {
            throw new RuntimeException('symfony/json-streamer is not installed.');
        }

        // @TODO symfony/json-streamer:>=7.4.1 add composer conflict
        if (!class_exists(ControllerHelper::class)) {
            throw new RuntimeException('Symfony symfony/json-stream:^7.4 is needed.');
        }

        if (isset($formats['jsonld'])) {
            $container->setParameter('.json_streamer.stream_writers_dir.jsonld', '%kernel.cache_dir%/json_streamer/stream_writer/jsonld');
            $container->setParameter('.json_streamer.stream_readers_dir.jsonld', '%kernel.cache_dir%/json_streamer/stream_reader/jsonld');
            $container->setParameter('.json_streamer.lazy_ghosts_dir.jsonld', '%kernel.cache_dir%/json_streamer/lazy_ghost/jsonld');
        }

        $loader->load('json_streamer/common.php');

        if ($config['use_symfony_listeners']) {
            $loader->load('json_streamer/events.php');
        } else {
            if (isset($formats['jsonld'])) {
                $loader->load('json_streamer/hydra.php');
            }

            if (isset($formats['json'])) {
                $loader->load('json_streamer/json.php');
            }
        }
    }
}
