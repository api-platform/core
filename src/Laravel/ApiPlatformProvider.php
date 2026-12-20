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

namespace ApiPlatform\Laravel;

use ApiPlatform\Documentation\Action\ApiCatalogAction;
use ApiPlatform\Documentation\ApiCatalogFactory;
use ApiPlatform\GraphQl\Error\ErrorHandler as GraphQlErrorHandler;
use ApiPlatform\GraphQl\Error\ErrorHandlerInterface;
use ApiPlatform\GraphQl\Executor;
use ApiPlatform\GraphQl\ExecutorInterface;
use ApiPlatform\GraphQl\Metadata\RuntimeOperationMetadataFactory;
use ApiPlatform\GraphQl\Resolver\Factory\ResolverFactory;
use ApiPlatform\GraphQl\Resolver\Factory\ResolverFactoryInterface;
use ApiPlatform\GraphQl\Resolver\QueryCollectionResolverInterface;
use ApiPlatform\GraphQl\Resolver\QueryItemResolverInterface;
use ApiPlatform\GraphQl\Resolver\ResourceFieldResolver;
use ApiPlatform\GraphQl\Serializer\Exception\ErrorNormalizer as GraphQlErrorNormalizer;
use ApiPlatform\GraphQl\Serializer\Exception\HttpExceptionNormalizer as GraphQlHttpExceptionNormalizer;
use ApiPlatform\GraphQl\Serializer\Exception\RuntimeExceptionNormalizer as GraphQlRuntimeExceptionNormalizer;
use ApiPlatform\GraphQl\Serializer\Exception\ValidationExceptionNormalizer as GraphQlValidationExceptionNormalizer;
use ApiPlatform\GraphQl\Serializer\ItemDenormalizer as GraphQlItemDenormalizer;
use ApiPlatform\GraphQl\Serializer\ItemNormalizer as GraphQlItemNormalizer;
use ApiPlatform\GraphQl\Serializer\ObjectNormalizer as GraphQlObjectNormalizer;
use ApiPlatform\GraphQl\Serializer\SerializerContextBuilder as GraphQlSerializerContextBuilder;
use ApiPlatform\GraphQl\State\Processor\NormalizeProcessor;
use ApiPlatform\GraphQl\State\Provider\DenormalizeProvider as GraphQlDenormalizeProvider;
use ApiPlatform\GraphQl\State\Provider\ReadProvider as GraphQlReadProvider;
use ApiPlatform\GraphQl\State\Provider\ResolverProvider;
use ApiPlatform\GraphQl\Type\ContextAwareTypeBuilderInterface;
use ApiPlatform\GraphQl\Type\FieldsBuilderEnumInterface;
use ApiPlatform\GraphQl\Type\SchemaBuilder;
use ApiPlatform\GraphQl\Type\SchemaBuilderInterface;
use ApiPlatform\GraphQl\Type\TypeBuilder;
use ApiPlatform\GraphQl\Type\TypeConverter;
use ApiPlatform\GraphQl\Type\TypeConverterInterface;
use ApiPlatform\GraphQl\Type\TypesContainer;
use ApiPlatform\GraphQl\Type\TypesContainerInterface;
use ApiPlatform\GraphQl\Type\TypesFactory;
use ApiPlatform\GraphQl\Type\TypesFactoryInterface;
use ApiPlatform\Hal\Serializer\CollectionFiltersNormalizer as HalCollectionFiltersNormalizer;
use ApiPlatform\Hal\Serializer\CollectionNormalizer as HalCollectionNormalizer;
use ApiPlatform\Hal\Serializer\EntrypointNormalizer as HalEntrypointNormalizer;
use ApiPlatform\Hal\Serializer\HalFormsTemplatesNormalizer;
use ApiPlatform\Hal\Serializer\ItemNormalizer as HalItemNormalizer;
use ApiPlatform\Hal\Serializer\ObjectNormalizer as HalObjectNormalizer;
use ApiPlatform\HttpCache\PurgerInterface;
use ApiPlatform\HttpCache\State\AddHeadersProcessor;
use ApiPlatform\HttpCache\State\AddTagsProcessor;
use ApiPlatform\Hydra\JsonSchema\SchemaFactory as HydraSchemaFactory;
use ApiPlatform\Hydra\Serializer\CollectionFiltersNormalizer as HydraCollectionFiltersNormalizer;
use ApiPlatform\Hydra\Serializer\CollectionNormalizer as HydraCollectionNormalizer;
use ApiPlatform\Hydra\Serializer\CollectionObjectNormalizer as HydraCollectionObjectNormalizer;
use ApiPlatform\Hydra\Serializer\DocumentationNormalizer as HydraDocumentationNormalizer;
use ApiPlatform\Hydra\Serializer\EntrypointNormalizer as HydraEntrypointNormalizer;
use ApiPlatform\Hydra\Serializer\HydraPrefixNameConverter;
use ApiPlatform\Hydra\Serializer\PartialCollectionViewNormalizer as HydraPartialCollectionViewNormalizer;
use ApiPlatform\Hydra\State\HydraLinkProcessor;
use ApiPlatform\JsonApi\JsonSchema\SchemaFactory as JsonApiSchemaFactory;
use ApiPlatform\JsonApi\Serializer\CollectionNormalizer as JsonApiCollectionNormalizer;
use ApiPlatform\JsonApi\Serializer\EntrypointNormalizer as JsonApiEntrypointNormalizer;
use ApiPlatform\JsonApi\Serializer\ErrorNormalizer as JsonApiErrorNormalizer;
use ApiPlatform\JsonApi\Serializer\ItemDenormalizer as JsonApiItemDenormalizer;
use ApiPlatform\JsonApi\Serializer\ItemNormalizer as JsonApiItemNormalizer;
use ApiPlatform\JsonApi\Serializer\ObjectNormalizer as JsonApiObjectNormalizer;
use ApiPlatform\JsonApi\Serializer\ReservedAttributeNameConverter;
use ApiPlatform\JsonLd\AnonymousContextBuilderInterface;
use ApiPlatform\JsonLd\ContextBuilder as JsonLdContextBuilder;
use ApiPlatform\JsonLd\ContextBuilderInterface;
use ApiPlatform\JsonLd\Serializer\ItemDenormalizer as JsonLdItemDenormalizer;
use ApiPlatform\JsonLd\Serializer\ItemNormalizer as JsonLdItemNormalizer;
use ApiPlatform\JsonLd\Serializer\ObjectNormalizer as JsonLdObjectNormalizer;
use ApiPlatform\JsonLd\Serializer\PotentialActionNormalizer as JsonLdPotentialActionNormalizer;
use ApiPlatform\JsonSchema\DefinitionNameFactory;
use ApiPlatform\JsonSchema\DefinitionNameFactoryInterface;
use ApiPlatform\JsonSchema\Metadata\Property\Factory\SchemaPropertyMetadataFactory;
use ApiPlatform\JsonSchema\SchemaFactory;
use ApiPlatform\JsonSchema\SchemaFactoryInterface;
use ApiPlatform\Laravel\ApiResource\Error;
use ApiPlatform\Laravel\ApiResource\ValidationError;
use ApiPlatform\Laravel\Controller\DocumentationController;
use ApiPlatform\Laravel\Controller\EntrypointController;
use ApiPlatform\Laravel\Controller\NotExposedController;
use ApiPlatform\Laravel\Eloquent\Filter\JsonApi\SortFilterParameterProvider;
use ApiPlatform\Laravel\Eloquent\Metadata\Factory\Property\EloquentAttributePropertyMetadataFactory;
use ApiPlatform\Laravel\Eloquent\Metadata\Factory\Property\EloquentPropertyMetadataFactory;
use ApiPlatform\Laravel\Eloquent\Metadata\Factory\Property\EloquentPropertyNameCollectionMetadataFactory;
use ApiPlatform\Laravel\Eloquent\Metadata\IdentifiersExtractor as EloquentIdentifiersExtractor;
use ApiPlatform\Laravel\Eloquent\Metadata\MetadataDumpFingerprint;
use ApiPlatform\Laravel\Eloquent\Metadata\ModelMetadata;
use ApiPlatform\Laravel\Eloquent\Metadata\ResourceClassResolver as EloquentResourceClassResolver;
use ApiPlatform\Laravel\Eloquent\PropertyAccess\PropertyAccessor as EloquentPropertyAccessor;
use ApiPlatform\Laravel\Eloquent\PropertyInfo\EloquentExtractor;
use ApiPlatform\Laravel\Eloquent\Serializer\EloquentNameConverter;
use ApiPlatform\Laravel\Eloquent\Serializer\Mapping\Loader\AttributeLoader as EloquentAttributeLoader;
use ApiPlatform\Laravel\Eloquent\Serializer\Mapping\Loader\RelationMetadataLoader;
use ApiPlatform\Laravel\Eloquent\Serializer\SerializerContextBuilder as EloquentSerializerContextBuilder;
use ApiPlatform\Laravel\GraphQl\Controller\EntrypointController as GraphQlEntrypointController;
use ApiPlatform\Laravel\GraphQl\Controller\GraphiQlController;
use ApiPlatform\Laravel\JsonApi\State\JsonApiProvider;
use ApiPlatform\Laravel\Metadata\CachePropertyMetadataFactory;
use ApiPlatform\Laravel\Metadata\CachePropertyNameCollectionMetadataFactory;
use ApiPlatform\Laravel\Metadata\CacheResourceNameCollectionFactory;
use ApiPlatform\Laravel\Metadata\CacheViewResolverFactory;
use ApiPlatform\Laravel\Routing\IriConverter;
use ApiPlatform\Laravel\Routing\Router as UrlGeneratorRouter;
use ApiPlatform\Laravel\Routing\SkolemIriConverter;
use ApiPlatform\Laravel\Security\ResourceAccessChecker;
use ApiPlatform\Laravel\Serializer\EloquentOperationResourceClassResolver;
use ApiPlatform\Laravel\State\AccessCheckerProvider;
use ApiPlatform\Laravel\State\DenormalizationViolationFactory as LaravelDenormalizationViolationFactory;
use ApiPlatform\Laravel\State\SwaggerUiProcessor;
use ApiPlatform\Laravel\State\SwaggerUiProvider;
use ApiPlatform\Laravel\State\ValidateProvider;
use ApiPlatform\Mcp\Capability\Registry\Loader as McpLoader;
use ApiPlatform\Mcp\Capability\Registry\SecureRegistry;
use ApiPlatform\Mcp\JsonSchema\SchemaFactory as McpSchemaFactory;
use ApiPlatform\Mcp\JsonSchema\ToolInputSchemaFactory;
use ApiPlatform\Mcp\Metadata\Operation\Factory\OperationMetadataFactory as McpOperationMetadataFactory;
use ApiPlatform\Mcp\Routing\IriConverter as McpIriConverter;
use ApiPlatform\Mcp\Security\PolicyAccessChecker;
use ApiPlatform\Mcp\Server\Handler;
use ApiPlatform\Mcp\Server\McpAppsConfigurator;
use ApiPlatform\Mcp\State\StructuredContentProcessor;
use ApiPlatform\Metadata\IdentifiersExtractor;
use ApiPlatform\Metadata\IdentifiersExtractorInterface;
use ApiPlatform\Metadata\InflectorInterface;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Operation\Factory\OperationMetadataFactory;
use ApiPlatform\Metadata\Operation\Factory\OperationMetadataFactoryInterface;
use ApiPlatform\Metadata\Operation\PathSegmentNameGeneratorInterface;
use ApiPlatform\Metadata\Operation\UnderscorePathSegmentNameGenerator;
use ApiPlatform\Metadata\Property\Factory\AttributePropertyMetadataFactory;
use ApiPlatform\Metadata\Property\Factory\BlankNodePropertyMetadataFactory;
use ApiPlatform\Metadata\Property\Factory\ClassLevelAttributePropertyNameCollectionFactory;
use ApiPlatform\Metadata\Property\Factory\ConcernsPropertyNameCollectionMetadataFactory;
use ApiPlatform\Metadata\Property\Factory\PropertyInfoPropertyMetadataFactory;
use ApiPlatform\Metadata\Property\Factory\PropertyInfoPropertyNameCollectionFactory;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\SerializerPropertyMetadataFactory;
use ApiPlatform\Metadata\Resource\Factory\AttributesResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ConcernsResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\InputOutputResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\LinkFactory;
use ApiPlatform\Metadata\Resource\Factory\LinkFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ObjectMapperMetadataCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ViewResolverFactory;
use ApiPlatform\Metadata\Resource\Factory\ViewResolverFactoryInterface;
use ApiPlatform\Metadata\ResourceAccessCheckerInterface;
use ApiPlatform\Metadata\ResourceClassResolver;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\SubtypeResolver;
use ApiPlatform\Metadata\SubtypeResolverInterface;
use ApiPlatform\Metadata\UriVariablesConverter;
use ApiPlatform\Metadata\UriVariablesConverterInterface;
use ApiPlatform\Metadata\UriVariablesFromIriInterface;
use ApiPlatform\Metadata\UriVariableTransformer\ApiResourceUriVariableTransformer;
use ApiPlatform\Metadata\UriVariableTransformer\DateTimeUriVariableTransformer;
use ApiPlatform\Metadata\UriVariableTransformer\IntegerUriVariableTransformer;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\Metadata\Util\Inflector;
use ApiPlatform\OpenApi\Command\OpenApiCommand;
use ApiPlatform\OpenApi\Factory\OpenApiFactory;
use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Options;
use ApiPlatform\OpenApi\Serializer\LegacyOpenApiNormalizer;
use ApiPlatform\OpenApi\Serializer\OpenApiNormalizer;
use ApiPlatform\Serializer\ItemDenormalizer;
use ApiPlatform\Serializer\ItemNormalizer;
use ApiPlatform\Serializer\JsonEncoder;
use ApiPlatform\Serializer\Mapping\Factory\ClassMetadataFactory as SerializerClassMetadataFactory;
use ApiPlatform\Serializer\Mapping\Loader\PropertyMetadataLoader;
use ApiPlatform\Serializer\OperationResourceClassResolverInterface;
use ApiPlatform\Serializer\PotentialActionResolver;
use ApiPlatform\Serializer\SerializerContextBuilder;
use ApiPlatform\State\CallableProcessor;
use ApiPlatform\State\CallableProvider;
use ApiPlatform\State\DenormalizationViolationFactoryInterface;
use ApiPlatform\State\ErrorProvider;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\PaginationOptions;
use ApiPlatform\State\ParameterProviderInterface;
use ApiPlatform\State\Processor\AddLinkHeaderProcessor;
use ApiPlatform\State\Processor\ObjectMapperInputProcessor;
use ApiPlatform\State\Processor\ObjectMapperOutputProcessor;
use ApiPlatform\State\Processor\RespondProcessor;
use ApiPlatform\State\Processor\SerializeProcessor;
use ApiPlatform\State\Processor\WriteProcessor;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\State\Provider\ContentNegotiationProvider;
use ApiPlatform\State\Provider\DeserializeProvider;
use ApiPlatform\State\Provider\ObjectMapperProvider;
use ApiPlatform\State\Provider\ParameterProvider;
use ApiPlatform\State\Provider\ReadProvider;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\State\SerializerContextBuilderInterface;
use Http\Discovery\Psr17Factory;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Mcp\Capability\Registry;
use Mcp\Capability\RegistryInterface;
use Mcp\Server;
use Mcp\Server\Builder;
use Mcp\Server\Session\InMemorySessionStore;
use Negotiation\Negotiator;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use Psr\Log\LoggerInterface;
use Symfony\AI\McpBundle\Controller\McpController;
use Symfony\AI\McpBundle\Http\MiddlewareFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\ObjectMapper\Metadata\ObjectMapperMetadataFactoryInterface;
use Symfony\Component\ObjectMapper\Metadata\ReflectionObjectMapperMetadataFactory;
use Symfony\Component\ObjectMapper\ObjectMapper;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\PropertyInfo\Extractor\PhpStanExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Serializer\Encoder\CsvEncoder;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorFromClassMetadata;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactoryInterface;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\Mapping\Loader\LoaderChain;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\NameConverter\SnakeCaseToCamelCaseNameConverter;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DataUriNormalizer;
use Symfony\Component\Serializer\Normalizer\DateIntervalNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeZoneNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\WebLink\HttpHeaderSerializer;
use Symfony\Component\WebLink\JsonLinksetSerializer;
use Symfony\Contracts\Service\ResetInterface;

class ApiPlatformProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/api-platform.php', 'api-platform');

        $this->app->singleton(PropertyInfoExtractorInterface::class, static function (Application $app) {
            $phpstanExtractor = class_exists(PhpDocParser::class) ? new PhpStanExtractor() : null;
            $reflectionExtractor = new ReflectionExtractor();
            $eloquentExtractor = new EloquentExtractor($app->make(ModelMetadata::class));

            return new PropertyInfoExtractor(
                [$reflectionExtractor],
                $phpstanExtractor ? [$phpstanExtractor, $reflectionExtractor] : [$reflectionExtractor],
                [],
                [$eloquentExtractor],
                [$reflectionExtractor]
            );
        });

        // Serve the Eloquent model metadata from a dumped file so the app can boot without a live
        // database. Skipped when APP_DEBUG is true so local development always introspects fresh.
        // The dump holds only attribute/relation arrays (plain scalars and class-strings), so it is
        // read back with allowed_classes disabled. The dump command gets a live, unseeded instance
        // (contextual binding below) so it never reads back its own dump.
        $this->app->singleton(ModelMetadata::class, static function (Application $app) {
            /** @var ConfigRepository $config */
            $config = $app['config'];
            $dumpPath = $config->get('api-platform.metadata_dump');

            if (true !== $config->get('app.debug') && \is_string($dumpPath) && is_file($dumpPath)) {
                $contents = file_get_contents($dumpPath);
                if (false !== $contents) {
                    $data = @unserialize($contents, ['allowed_classes' => false]);
                    if (\is_array($data) && \is_array($data['attributes'] ?? null) && \is_array($data['relations'] ?? null)) {
                        $fingerprint = MetadataDumpFingerprint::fromMigrations($app->databasePath('migrations'));
                        if (($data['fingerprint'] ?? null) !== $fingerprint) {
                            $app['log']->warning('The API Platform metadata dump is stale: migrations have changed since it was generated. Re-run "php artisan api-platform:metadata:dump".');
                        }

                        return new ModelMetadata(attributes: $data['attributes'], relations: $data['relations']);
                    }
                }
            }

            return new ModelMetadata();
        });

        $this->app->when(Console\DumpMetadataCommand::class)
            ->needs(ModelMetadata::class)
            ->give(static fn () => new ModelMetadata());

        $this->app->bind(ClassMetadataFactoryInterface::class, ClassMetadataFactory::class);
        $this->app->singleton(ClassMetadataFactory::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];
            $nameConverter = $config->get('api-platform.name_converter', SnakeCaseToCamelCaseNameConverter::class);
            if ($nameConverter && class_exists($nameConverter)) {
                $nameConverter = new EloquentNameConverter($app->make($nameConverter));
            }

            return new ClassMetadataFactory(
                new LoaderChain([
                    new PropertyMetadataLoader(
                        $app->make(PropertyNameCollectionFactoryInterface::class),
                        $nameConverter
                    ),
                    new EloquentAttributeLoader(new AttributeLoader()),
                    new RelationMetadataLoader($app->make(ModelMetadata::class)),
                ])
            );
        });

        $this->app->singleton(SubtypeResolverInterface::class, static function (Application $app) {
            return new SubtypeResolver(
                new ClassDiscriminatorFromClassMetadata($app->make(ClassMetadataFactoryInterface::class)),
                $app->make(ResourceNameCollectionFactoryInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
            );
        });

        $this->app->singleton(SerializerClassMetadataFactory::class, static function (Application $app) {
            return new SerializerClassMetadataFactory($app->make(ClassMetadataFactoryInterface::class));
        });

        $this->app->bind(PathSegmentNameGeneratorInterface::class, static function (Application $app): PathSegmentNameGeneratorInterface {
            /** @var ConfigRepository */
            $config = $app['config'];
            /** @var class-string<PathSegmentNameGeneratorInterface> $class */
            $class = $config->get('api-platform.path_segment_name_generator') ?? UnderscorePathSegmentNameGenerator::class;

            return $app->make($class);
        });

        $this->app->singleton(ResourceNameCollectionFactoryInterface::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];
            $paths = $config->get('api-platform.resources') ?? [];
            $refl = new \ReflectionClass(Error::class);
            $paths[] = \dirname($refl->getFileName());

            $logger = $app->make(LoggerInterface::class);

            foreach ($paths as $i => $path) {
                if (!file_exists($path)) {
                    $logger->warning(\sprintf('We skipped reading resources in "%s" as the path does not exist. Please check the configuration at "api-platform.resources".', $path));
                    unset($paths[$i]);
                }
            }

            return new CacheResourceNameCollectionFactory(
                new InputOutputResourceNameCollectionFactory(new ConcernsResourceNameCollectionFactory($paths, new AttributesResourceNameCollectionFactory($paths)), logger: $logger),
                true === $config->get('app.debug') ? 'array' : $config->get('api-platform.cache', 'file'),
            );
        });

        $this->app->bind(ResourceClassResolverInterface::class, ResourceClassResolver::class);
        $this->app->singleton(ResourceClassResolver::class, static function (Application $app) {
            return new EloquentResourceClassResolver(new ResourceClassResolver($app->make(ResourceNameCollectionFactoryInterface::class)));
        });

        $this->app->bind(OperationResourceClassResolverInterface::class, EloquentOperationResourceClassResolver::class);
        $this->app->singleton(EloquentOperationResourceClassResolver::class, static function (Application $app) {
            return new EloquentOperationResourceClassResolver();
        });

        $this->app->singleton(PropertyMetadataFactoryInterface::class, static function (Application $app) {
            /** @var ConfigRepository $config */
            $config = $app['config'];
            $nameConverter = $config->get('api-platform.name_converter', SnakeCaseToCamelCaseNameConverter::class);
            if ($nameConverter && class_exists($nameConverter)) {
                $nameConverter = new EloquentNameConverter($app->make($nameConverter));
            }

            return new CachePropertyMetadataFactory(
                new SchemaPropertyMetadataFactory(
                    $app->make(ResourceClassResolverInterface::class),
                    new SerializerPropertyMetadataFactory(
                        $app->make(SerializerClassMetadataFactory::class),
                        new BlankNodePropertyMetadataFactory(
                            new PropertyInfoPropertyMetadataFactory(
                                $app->make(PropertyInfoExtractorInterface::class),
                                new AttributePropertyMetadataFactory(
                                    new EloquentAttributePropertyMetadataFactory(
                                        new EloquentPropertyMetadataFactory(
                                            $app->make(ModelMetadata::class),
                                        ),
                                    ),
                                    $nameConverter
                                ),
                                $app->make(ResourceClassResolverInterface::class)
                            ),
                            $app->make(ResourceClassResolverInterface::class),
                            static fn (): ResourceMetadataCollectionFactoryInterface => $app->make(ResourceMetadataCollectionFactoryInterface::class),
                        ),
                        $app->make(ResourceClassResolverInterface::class),
                        $app->make(ResourceNameCollectionFactoryInterface::class)
                    )
                ),
                true === $config->get('app.debug') ? 'array' : $config->get('api-platform.cache', 'file'),
                $app->make(ModelMetadata::class)
            );
        });

        $this->app->singleton(PropertyNameCollectionFactoryInterface::class, static function (Application $app) {
            /** @var ConfigRepository $config */
            $config = $app['config'];
            $nameConverter = $config->get('api-platform.name_converter', SnakeCaseToCamelCaseNameConverter::class);
            if ($nameConverter && class_exists($nameConverter)) {
                $nameConverter = new EloquentNameConverter($app->make($nameConverter));
            }

            return new CachePropertyNameCollectionMetadataFactory(
                new ClassLevelAttributePropertyNameCollectionFactory(
                    new ConcernsPropertyNameCollectionMetadataFactory(
                        new EloquentPropertyNameCollectionMetadataFactory(
                            $app->make(ModelMetadata::class),
                            new PropertyInfoPropertyNameCollectionFactory($app->make(PropertyInfoExtractorInterface::class)),
                            $app->make(ResourceClassResolverInterface::class)
                        )
                    ),
                    $nameConverter
                ),
                true === $config->get('app.debug') ? 'array' : $config->get('api-platform.cache', 'file'),
                $app->make(ModelMetadata::class)
            );
        });

        $this->app->singleton(LinkFactoryInterface::class, static function (Application $app) {
            return new LinkFactory(
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(ResourceClassResolverInterface::class),
            );
        });

        $this->app->bind(PropertyAccessorInterface::class, static function (Application $app) {
            return new EloquentPropertyAccessor(null, $app->make(ModelMetadata::class));
        });

        $this->app->bind(NameConverterInterface::class, static function (Application $app) {
            $config = $app['config'];
            $nameConverter = $config->get('api-platform.name_converter', SnakeCaseToCamelCaseNameConverter::class);
            if ($nameConverter && class_exists($nameConverter)) {
                $nameConverter = new EloquentNameConverter($app->make($nameConverter));
            }

            $defaultContext = $config->get('api-platform.serializer', []);

            return new HydraPrefixNameConverter(new MetadataAwareNameConverter($app->make(ClassMetadataFactoryInterface::class), $nameConverter), $defaultContext);
        });

        // ObjectMapper metadata factory support
        if (interface_exists(ObjectMapperInterface::class)) {
            $this->app->extend(ResourceMetadataCollectionFactoryInterface::class, static function (ResourceMetadataCollectionFactoryInterface $inner, Application $app) {
                return new ObjectMapperMetadataCollectionFactory(
                    $inner,
                    $app->make(ObjectMapperMetadataFactoryInterface::class)
                );
            });
        }

        // Parameter metadata factory with Laravel Eloquent support
        $this->app->extend(ResourceMetadataCollectionFactoryInterface::class, static function (ResourceMetadataCollectionFactoryInterface $inner, Application $app) {
            return new Metadata\Resource\Factory\ParameterResourceMetadataCollectionFactory($inner, $app->make(ModelMetadata::class), new \Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter());
        });

        $this->app->singleton(OperationMetadataFactory::class, static function (Application $app) {
            return new OperationMetadataFactory($app->make(ResourceNameCollectionFactoryInterface::class), $app->make(ResourceMetadataCollectionFactoryInterface::class));
        });

        $this->app->bind(OperationMetadataFactoryInterface::class, OperationMetadataFactory::class);

        $this->app->singleton(ViewResolverFactoryInterface::class, static function (Application $app) {
            /** @var ConfigRepository $config */
            $config = $app['config'];

            return new CacheViewResolverFactory(
                new ViewResolverFactory($app->make(ResourceNameCollectionFactoryInterface::class), $app->make(ResourceMetadataCollectionFactoryInterface::class)),
                true === $config->get('app.debug') ? 'array' : $config->get('api-platform.cache', 'file'),
                $app->make(ModelMetadata::class),
            );
        });

        $this->app->singleton(ReadProvider::class, static function (Application $app) {
            return new ReadProvider($app->make(CallableProvider::class));
        });

        $this->app->singleton(SwaggerUiProvider::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new SwaggerUiProvider(
                decorated: $app->make(ReadProvider::class),
                openApiFactory: $app->make(OpenApiFactoryInterface::class),
                swaggerUiEnabled: $config->get('api-platform.swagger_ui.enabled', false),
                scalarEnabled: $config->get('api-platform.scalar.enabled', false),
                redocEnabled: $config->get('api-platform.redoc.enabled', false)
            );
        });

        $this->app->singleton(DenormalizationViolationFactoryInterface::class, static function () {
            return new LaravelDenormalizationViolationFactory();
        });

        $this->app->singleton(DeserializeProvider::class, static function (Application $app) {
            return new DeserializeProvider(
                $app->make(AccessCheckerProvider::class),
                $app->make(SerializerInterface::class),
                $app->make(SerializerContextBuilderInterface::class),
                $app->make(DenormalizationViolationFactoryInterface::class),
            );
        });

        $this->app->singleton(ValidateProvider::class, static function (Application $app) {
            $config = $app['config'];
            $nameConverter = $config->get('api-platform.name_converter', SnakeCaseToCamelCaseNameConverter::class);
            if ($nameConverter && class_exists($nameConverter)) {
                $nameConverter = $app->make($nameConverter);
            }

            return new ValidateProvider($app->make(DeserializeProvider::class), $app, $app->make(ObjectNormalizer::class), $nameConverter);
        });

        if (class_exists(JsonApiProvider::class)) {
            $this->app->extend(DeserializeProvider::class, static function (ProviderInterface $inner, Application $app) {
                return new JsonApiProvider($inner, $app->make(PaginationOptions::class));
            });
        }

        $this->app->singleton(SortFilterParameterProvider::class, static function (Application $app) {
            return new SortFilterParameterProvider();
        });

        $this->app->singleton(AccessCheckerProvider::class, static function (Application $app) {
            return new AccessCheckerProvider($app->make(SwaggerUiProvider::class), $app->make(ResourceAccessCheckerInterface::class));
        });

        $this->app->singleton(Negotiator::class, static function (Application $app) {
            return new Negotiator();
        });
        $this->app->singleton(ContentNegotiationProvider::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new ContentNegotiationProvider($app->make(ParameterProvider::class), $app->make(Negotiator::class), $config->get('api-platform.formats'), $config->get('api-platform.error_formats'));
        });

        $this->app->bind(ProviderInterface::class, ContentNegotiationProvider::class);

        // ObjectMapper support
        if (interface_exists(ObjectMapperInterface::class)) {
            $this->app->singleton(ObjectMapperMetadataFactoryInterface::class, ReflectionObjectMapperMetadataFactory::class);

            $this->app->singleton(ObjectMapper::class, static function (Application $app) {
                return new ObjectMapper(
                    $app->make(ObjectMapperMetadataFactoryInterface::class)
                );
            });

            $this->app->extend(ProviderInterface::class, static function (ProviderInterface $inner, Application $app) {
                return new ObjectMapperProvider($app->make(ObjectMapper::class), $inner);
            });
        }

        $this->app->singleton(RespondProcessor::class, static function (Application $app) {
            $parameterProviders = [];
            foreach ($app->tagged(ParameterProviderInterface::class) as $provider) {
                $parameterProviders[$provider::class] = $provider;
            }

            $decorated = new RespondProcessor(
                $app->make(IriConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(OperationMetadataFactoryInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                new ServiceLocator($parameterProviders),
                $app->make(ViewResolverFactoryInterface::class),
            );

            /** @var ConfigRepository */
            $config = $app['config']->get('api-platform.http_cache') ?? [];

            if (class_exists(AddHeadersProcessor::class)) {
                $decorated = new AddHeadersProcessor(
                    $decorated,
                    etag: $config['etag'] ?? false,
                    maxAge: $config['max_age'] ?? null,
                    sharedMaxAge: $config['shared_max_age'] ?? null,
                    vary: $config['vary'] ?? null,
                    public: $config['public'] ?? null,
                    staleWhileRevalidate: $config['stale_while_revalidate'] ?? null,
                    staleIfError: $config['stale_if_error'] ?? null
                );
            }

            $decorated = new AddLinkHeaderProcessor($decorated, new HttpHeaderSerializer());

            if (class_exists(AddTagsProcessor::class) && !empty($config['invalidation'])) {
                $decorated = new AddTagsProcessor(
                    $decorated,
                    $app->make(IriConverterInterface::class),
                    $app->make(PurgerInterface::class)
                );
            }

            return $decorated;
        });

        $this->app->singleton(SerializeProcessor::class, static function (Application $app) {
            return new SerializeProcessor($app->make(RespondProcessor::class), $app->make(Serializer::class), $app->make(SerializerContextBuilderInterface::class), $app['config']->get('api-platform.enable_head_request_optimization', true));
        });

        $this->app->singleton(WriteProcessor::class, static function (Application $app) {
            $inner = $app->make(SerializeProcessor::class);

            if (interface_exists(ObjectMapperInterface::class)) {
                $inner = new ObjectMapperOutputProcessor($app->make(ObjectMapper::class), $inner);
            }

            return new WriteProcessor($inner, $app->make(CallableProcessor::class));
        });

        $this->app->singleton(SerializerContextBuilder::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new SerializerContextBuilder($app->make(ResourceMetadataCollectionFactoryInterface::class), $config->get('app.debug'), $app->make(ViewResolverFactoryInterface::class));
        });
        $this->app->bind(SerializerContextBuilderInterface::class, EloquentSerializerContextBuilder::class);
        $this->app->singleton(EloquentSerializerContextBuilder::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new EloquentSerializerContextBuilder(
                $app->make(SerializerContextBuilder::class),
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $config->get('api-platform.name_converter', SnakeCaseToCamelCaseNameConverter::class)
            );
        });

        $this->app->singleton(HydraLinkProcessor::class, static function (Application $app) {
            return new HydraLinkProcessor($app->make(WriteProcessor::class), $app->make(UrlGeneratorInterface::class));
        });

        $this->app->bind(ProcessorInterface::class, static function (Application $app) {
            $config = $app['config'];
            if ($config->has('api-platform.formats.jsonld')) {
                return $app->make(HydraLinkProcessor::class);
            }

            return $app->make(WriteProcessor::class);
        });

        // ObjectMapperInputProcessor wraps the base processor if available
        if (interface_exists(ObjectMapperInterface::class)) {
            $this->app->extend(ProcessorInterface::class, static function (ProcessorInterface $inner, Application $app) {
                return new ObjectMapperInputProcessor($app->make(ObjectMapper::class), $inner);
            });
        }

        $this->app->singleton(ObjectNormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new ObjectNormalizer($app->make(ClassMetadataFactoryInterface::class), defaultContext: $defaultContext);
        });

        $this->app->singleton(DateTimeNormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new DateTimeNormalizer(defaultContext: $defaultContext);
        });

        $this->app->singleton(DateTimeZoneNormalizer::class, static function () {
            return new DateTimeZoneNormalizer();
        });

        $this->app->singleton(DateIntervalNormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new DateIntervalNormalizer(defaultContext: $defaultContext);
        });

        $this->app->singleton(JsonEncoder::class, static function () {
            return new JsonEncoder('jsonld');
        });

        $this->app->bind(IriConverterInterface::class, IriConverter::class);
        $this->app->bind(UriVariablesFromIriInterface::class, IriConverter::class);
        $this->app->singleton(IriConverter::class, static function (Application $app) {
            return new IriConverter($app->make(CallableProvider::class), $app->make(OperationMetadataFactoryInterface::class), $app->make(UrlGeneratorRouter::class), $app->make(IdentifiersExtractorInterface::class), $app->make(ResourceClassResolverInterface::class), $app->make(ResourceMetadataCollectionFactoryInterface::class), $app->make(SkolemIriConverter::class), uriVariablesConverter: $app->make(UriVariablesConverterInterface::class));
        });

        $this->app->singleton(UriVariablesConverterInterface::class, static function (Application $app) {
            return new UriVariablesConverter($app->make(PropertyMetadataFactoryInterface::class), $app->make(ResourceMetadataCollectionFactoryInterface::class), [
                new IntegerUriVariableTransformer(),
                new DateTimeUriVariableTransformer(),
                new ApiResourceUriVariableTransformer($app->make(IdentifiersExtractorInterface::class), $app->make(ResourceClassResolverInterface::class)),
            ]);
        });

        $this->app->singleton(SkolemIriConverter::class, static function (Application $app) {
            return new SkolemIriConverter($app->make(UrlGeneratorRouter::class));
        });

        $this->app->bind(IdentifiersExtractorInterface::class, IdentifiersExtractor::class);
        $this->app->singleton(IdentifiersExtractor::class, static function (Application $app) {
            return new EloquentIdentifiersExtractor(
                new IdentifiersExtractor(
                    $app->make(ResourceMetadataCollectionFactoryInterface::class),
                    $app->make(ResourceClassResolverInterface::class),
                    $app->make(PropertyNameCollectionFactoryInterface::class),
                    $app->make(PropertyMetadataFactoryInterface::class),
                    $app->make(PropertyAccessorInterface::class)
                )
            );
        });

        $this->app->bind(UrlGeneratorInterface::class, UrlGeneratorRouter::class);
        $this->app->singleton(UrlGeneratorRouter::class, static function (Application $app) {
            $request = $app->make('request');
            // https://github.com/laravel/framework/blob/2bfb70bca53e24227a6f921f39d84ba452efd8e0/src/Illuminate/Routing/CompiledRouteCollection.php#L112
            $trimmedRequest = $request->duplicate();
            $parts = explode('?', $request->server->get('REQUEST_URI'), 2);
            $trimmedRequest->server->set(
                'REQUEST_URI',
                rtrim($parts[0], '/').(isset($parts[1]) ? '?'.$parts[1] : '')
            );

            $urlGenerator = new UrlGeneratorRouter($app->make(Router::class));
            $urlGenerator->setContext((new RequestContext())->fromRequest($trimmedRequest));

            return $urlGenerator;
        });

        $this->app->bind(ContextBuilderInterface::class, JsonLdContextBuilder::class);
        $this->app->singleton(JsonLdContextBuilder::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new JsonLdContextBuilder(
                $app->make(ResourceNameCollectionFactoryInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(UrlGeneratorInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(NameConverterInterface::class),
                $defaultContext,
                subtypeResolver: self::getSubtypeResolver($app),
                viewResolverFactory: $app->make(ViewResolverFactoryInterface::class),
            );
        });

        $this->app->singleton(HydraEntrypointNormalizer::class, static function (Application $app) {
            return new HydraEntrypointNormalizer($app->make(ResourceMetadataCollectionFactoryInterface::class), $app->make(IriConverterInterface::class), $app->make(UrlGeneratorInterface::class));
        });

        $this->app->singleton(ResourceAccessCheckerInterface::class, static function () {
            return new ResourceAccessChecker();
        });

        $this->app->singleton(ItemNormalizer::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new ItemNormalizer(
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(ClassMetadataFactoryInterface::class),
                $app->make(LoggerInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(ResourceAccessCheckerInterface::class),
                $defaultContext,
                // $app->make(TagCollectorInterface::class)
                null,
                $app->make(OperationResourceClassResolverInterface::class),
                subtypeResolver: self::getSubtypeResolver($app),
            );
        });

        $this->app->singleton(ItemDenormalizer::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new ItemDenormalizer(
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(ClassMetadataFactoryInterface::class),
                $app->make(LoggerInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(ResourceAccessCheckerInterface::class),
                $defaultContext,
                null,
                $app->make(OperationResourceClassResolverInterface::class),
                subtypeResolver: self::getSubtypeResolver($app),
            );
        });

        $this->app->bind(AnonymousContextBuilderInterface::class, JsonLdContextBuilder::class);

        $this->app->singleton(JsonLdObjectNormalizer::class, static function (Application $app) {
            return new JsonLdObjectNormalizer(
                $app->make(ObjectNormalizer::class),
                $app->make(IriConverterInterface::class),
                $app->make(AnonymousContextBuilderInterface::class)
            );
        });

        $this->app->singleton(HalCollectionNormalizer::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new HalCollectionNormalizer(
                $app->make(ResourceClassResolverInterface::class),
                $config->get('api-platform.pagination.page_parameter_name'),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
            );
        });

        $this->app->singleton(HalObjectNormalizer::class, static function (Application $app) {
            return new HalObjectNormalizer(
                $app->make(ObjectNormalizer::class),
            );
        });

        $this->app->singleton(HalItemNormalizer::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new HalItemNormalizer(
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(ClassMetadataFactoryInterface::class),
                $defaultContext,
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(ResourceAccessCheckerInterface::class),
                // $app->make(TagCollectorInterface::class),
                subtypeResolver: self::getSubtypeResolver($app),
            );
        });

        $this->app->singleton(Options::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new Options(
                title: $config->get('api-platform.title', ''),
                description: $config->get('api-platform.description', ''),
                version: $config->get('api-platform.version', ''),
                oAuthEnabled: $config->get('api-platform.swagger_ui.oauth.enabled', false),
                oAuthType: $config->get('api-platform.swagger_ui.oauth.type', null),
                oAuthFlow: $config->get('api-platform.swagger_ui.oauth.flow', null),
                oAuthTokenUrl: $config->get('api-platform.swagger_ui.oauth.tokenUrl', null),
                oAuthAuthorizationUrl: $config->get('api-platform.swagger_ui.oauth.authorizationUrl', null),
                oAuthRefreshUrl: $config->get('api-platform.swagger_ui.oauth.refreshUrl', null),
                oAuthScopes: $config->get('api-platform.swagger_ui.oauth.scopes', []),
                apiKeys: $config->get('api-platform.swagger_ui.apiKeys', []),
                contactName: $config->get('api-platform.swagger_ui.contact.name'),
                contactUrl: $config->get('api-platform.swagger_ui.contact.url'),
                contactEmail: $config->get('api-platform.swagger_ui.contact.email'),
                licenseName: $config->get('api-platform.swagger_ui.license.name'),
                licenseUrl: $config->get('api-platform.swagger_ui.license.url'),
                persistAuthorization: $config->get('api-platform.swagger_ui.persist_authorization', false),
                httpAuth: $config->get('api-platform.swagger_ui.http_auth', []),
                tags: $config->get('api-platform.openapi.tags', []),
                errorResourceClass: Error::class,
                validationErrorResourceClass: ValidationError::class,
                withCredentials: $config->get('api-platform.swagger_ui.with_credentials', false),
            );
        });

        $this->app->singleton(SwaggerUiProcessor::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            $graphQlEnabled = (bool) $config->get('api-platform.graphql.enabled', false);

            return new SwaggerUiProcessor(
                urlGenerator: $app->make(UrlGeneratorInterface::class),
                normalizer: $app->make(NormalizerInterface::class),
                openApiOptions: $app->make(Options::class),
                formats: $config->get('api-platform.docs_formats', []),
                oauthClientId: $config->get('api-platform.swagger_ui.oauth.clientId'),
                oauthClientSecret: $config->get('api-platform.swagger_ui.oauth.clientSecret'),
                oauthPkce: $config->get('api-platform.swagger_ui.oauth.pkce', false),
                swaggerEnabled: $config->get('api-platform.swagger_ui.enabled', false),
                scalarEnabled: $config->get('api-platform.scalar.enabled', false),
                scalarExtraConfiguration: $config->get('api-platform.scalar.extra_configuration', []),
                redocEnabled: $config->get('api-platform.redoc.enabled', false),
                graphQlEnabled: $graphQlEnabled,
                graphiQlEnabled: $graphQlEnabled && (bool) $config->get('api-platform.graphiql.enabled', true),
                swaggerUiExtraConfiguration: $config->get('api-platform.swagger_ui.extra_configuration', []),
            );
        });

        // Note: this class is not included it is used as a string alias as Errors declare this controller
        $this->app->alias(\ApiPlatform\Symfony\Action\NotExposedAction::class, 'api_platform.action.not_exposed');
        $this->app->singleton('api_platform.action.not_exposed', static function () {
            return new NotExposedController();
        });

        $this->app->singleton(DocumentationController::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new DocumentationController(
                resourceNameCollectionFactory: $app->make(ResourceNameCollectionFactoryInterface::class),
                title: $config->get('api-platform.title') ?? '',
                description: $config->get('api-platform.description') ?? '',
                version: $config->get('api-platform.version') ?? '',
                openApiFactory: $app->make(OpenApiFactoryInterface::class),
                provider: $app->make(ProviderInterface::class),
                processor: $app->make(ProcessorInterface::class),
                negotiator: $app->make(Negotiator::class),
                documentationFormats: $config->get('api-platform.docs_formats'),
                swaggerUiEnabled: $config->get('api-platform.swagger_ui.enabled', false),
                scalarEnabled: $config->get('api-platform.scalar.enabled', false),
                redocEnabled: $config->get('api-platform.redoc.enabled', false),
            );
        });

        $this->app->singleton(ApiCatalogFactory::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new ApiCatalogFactory(
                $app->make(ResourceNameCollectionFactoryInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(UrlGeneratorInterface::class),
                $config->get('api-platform.docs_formats'),
                $config->get('api-platform.enable_docs', true),
            );
        });

        $this->app->singleton(ApiCatalogAction::class, static function (Application $app) {
            return new ApiCatalogAction($app->make(ApiCatalogFactory::class));
        });

        $this->app->singleton(EntrypointController::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new EntrypointController($app->make(ResourceNameCollectionFactoryInterface::class), $app->make(ProviderInterface::class), $app->make(ProcessorInterface::class), $config->get('api-platform.docs_formats'), self::isApiCatalogEnabled($config) ? $app->make(ApiCatalogFactory::class) : null);
        });

        $this->app->singleton(Pagination::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new Pagination($config->get('api-platform.pagination'), []);
        });

        $this->app->singleton(PaginationOptions::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];
            $defaults = $config->get('api-platform.defaults');
            $pagination = $config->get('api-platform.pagination');

            return new PaginationOptions(
                $defaults['pagination_enabled'] ?? true,
                $pagination['page_parameter_name'] ?? 'page',
                $defaults['pagination_client_items_per_page'] ?? false,
                $pagination['items_per_page_parameter_name'] ?? 'itemsPerPage',
                $defaults['pagination_client_enabled'] ?? false,
                $pagination['enabled_parameter_name'] ?? 'pagination',
                $defaults['pagination_items_per_page'] ?? 30,
                $defaults['pagination_maximum_items_per_page'] ?? 30,
                $defaults['pagination_partial'] ?? false,
                $defaults['pagination_client_partial'] ?? false,
                $pagination['partial_parameter_name'] ?? 'partial',
            );
        });

        $this->app->bind(OpenApiFactoryInterface::class, OpenApiFactory::class);
        $this->app->singleton(OpenApiFactory::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new OpenApiFactory(
                $app->make(ResourceNameCollectionFactoryInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(SchemaFactoryInterface::class),
                null,
                $config->get('api-platform.formats'),
                $app->make(Options::class),
                $app->make(PaginationOptions::class),
                null,
                $config->get('api-platform.error_formats'),
                // ?RouterInterface $router = null
            );
        });

        $this->app->singleton(OpenApiCommand::class, static function (Application $app) {
            return new OpenApiCommand($app->make(OpenApiFactory::class), $app->make(Serializer::class));
        });

        $this->app->bind(DefinitionNameFactoryInterface::class, DefinitionNameFactory::class);
        $this->app->singleton(DefinitionNameFactory::class, static function (Application $app) {
            return new DefinitionNameFactory();
        });

        $this->app->singleton(SchemaFactory::class, static function (Application $app) {
            return new SchemaFactory(
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(DefinitionNameFactoryInterface::class),
                new ClassDiscriminatorFromClassMetadata($app->make(ClassMetadataFactoryInterface::class)),
                null !== self::getSubtypeResolver($app),
            );
        });
        $this->app->singleton(JsonApiSchemaFactory::class, static function (Application $app) {
            return new JsonApiSchemaFactory(
                $app->make(SchemaFactory::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(DefinitionNameFactoryInterface::class),
                strictMemberNames: (bool) $app['config']->get('api-platform.jsonapi.strict_member_names', false),
                subtypeResolver: self::getSubtypeResolver($app),
            );
        });
        $this->app->singleton(HydraSchemaFactory::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new HydraSchemaFactory(
                $app->make(JsonApiSchemaFactory::class),
                $defaultContext,
                $app->make(DefinitionNameFactoryInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
            );
        });

        $this->app->bind(SchemaFactoryInterface::class, HydraSchemaFactory::class);

        $this->app->singleton(OpenApiNormalizer::class, static function (Application $app) {
            return new OpenApiNormalizer($app->make(ObjectNormalizer::class));
        });

        $this->app->singleton(HydraDocumentationNormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);
            $entrypointEnabled = $config->get('api-platform.enable_entrypoint', true);

            return new HydraDocumentationNormalizer(
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(UrlGeneratorInterface::class),
                $app->make(NameConverterInterface::class),
                $defaultContext,
                $entrypointEnabled,
                subtypeResolver: self::getSubtypeResolver($app),
                viewResolverFactory: $app->make(ViewResolverFactoryInterface::class),
            );
        });

        $this->app->singleton(HydraPartialCollectionViewNormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new HydraPartialCollectionViewNormalizer(
                new HydraCollectionFiltersNormalizer(
                    new HydraCollectionNormalizer(
                        $app->make(ContextBuilderInterface::class),
                        $app->make(ResourceClassResolverInterface::class),
                        $app->make(IriConverterInterface::class),
                        $defaultContext
                    ),
                    $app->make(ResourceMetadataCollectionFactoryInterface::class),
                    $app->make(ResourceClassResolverInterface::class),
                    null, // filterLocator, we use only Parameters with Laravel and we don't need to call filters there
                    $defaultContext
                ),
                $config->get('api-platform.pagination.page_parameter_name', 'page'),
                $config->get('api-platform.pagination.enabled_parameter_name', 'pagination'),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $config->get('api-platform.url_generation_strategy', UrlGeneratorInterface::ABS_PATH),
                $defaultContext,
            );
        });

        $this->app->singleton(HydraCollectionObjectNormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new HydraCollectionObjectNormalizer(
                $app->make(ContextBuilderInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(IriConverterInterface::class),
                $defaultContext
            );
        });

        $this->app->singleton(ReservedAttributeNameConverter::class, static function (Application $app) {
            return new ReservedAttributeNameConverter($app->make(NameConverterInterface::class), (bool) $app['config']->get('api-platform.jsonapi.strict_member_names', false));
        });

        if (interface_exists(FieldsBuilderEnumInterface::class)) {
            $this->registerGraphQl();
        }

        if (class_exists(McpController::class) && $this->app['config']->get('api-platform.mcp.enabled', true)) {
            $this->registerMcp();
        }

        $this->app->singleton(JsonApiEntrypointNormalizer::class, static function (Application $app) {
            return new JsonApiEntrypointNormalizer(
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(UrlGeneratorInterface::class),
            );
        });

        $this->app->singleton(JsonApiCollectionNormalizer::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new JsonApiCollectionNormalizer(
                $app->make(ResourceClassResolverInterface::class),
                $config->get('api-platform.pagination.page_parameter_name'),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
            );
        });

        $this->app->singleton(JsonApiItemNormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);
            $defaultContext[JsonApiItemNormalizer::ALLOW_CLIENT_GENERATED_ID] = (bool) $config->get('api-platform.jsonapi.allow_client_generated_id', false);
            $defaultContext[JsonApiItemNormalizer::STRICT_RESOURCE_TYPE] = (bool) $config->get('api-platform.jsonapi.strict_resource_type', false);
            $useIriAsId = (bool) $config->get('api-platform.jsonapi.use_iri_as_id', false);

            return new JsonApiItemNormalizer(
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(ClassMetadataFactoryInterface::class),
                $defaultContext,
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(ResourceAccessCheckerInterface::class),
                tagCollector: null,
                operationResourceResolver: $app->make(OperationResourceClassResolverInterface::class),
                identifiersExtractor: $app->make(IdentifiersExtractorInterface::class),
                useIriAsId: $useIriAsId,
                subtypeResolver: self::getSubtypeResolver($app),
                viewResolverFactory: $app->make(ViewResolverFactoryInterface::class),
            );
        });

        $this->app->singleton(JsonApiItemDenormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);
            $defaultContext[JsonApiItemNormalizer::STRICT_RESOURCE_TYPE] = (bool) $config->get('api-platform.jsonapi.strict_resource_type', false);

            return new JsonApiItemDenormalizer(
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(ClassMetadataFactoryInterface::class),
                $defaultContext,
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(ResourceAccessCheckerInterface::class),
                subtypeResolver: self::getSubtypeResolver($app),
            );
        });

        $this->app->singleton(JsonApiErrorNormalizer::class, static function (Application $app) {
            return new JsonApiErrorNormalizer(
                $app->make(JsonApiItemNormalizer::class),
            );
        });

        $this->app->singleton(JsonApiObjectNormalizer::class, static function (Application $app) {
            return new JsonApiObjectNormalizer(
                $app->make(ObjectNormalizer::class),
                $app->make(IriConverterInterface::class),
            );
        });

        $this->app->singleton('api_platform_normalizer_list', static function (Application $app) {
            $withPotentialActions = static fn (NormalizerInterface $normalizer): JsonLdPotentialActionNormalizer => new JsonLdPotentialActionNormalizer(
                $normalizer,
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IdentifiersExtractorInterface::class),
                $app->make(UrlGeneratorInterface::class),
                new ClassDiscriminatorFromClassMetadata($app->make(ClassMetadataFactoryInterface::class)),
                $app->make(NameConverterInterface::class),
                $app->make(ResourceAccessCheckerInterface::class),
            );

            $halPotentialActionResolver = new PotentialActionResolver(
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IdentifiersExtractorInterface::class),
                $app->make(UrlGeneratorInterface::class),
                $app->make(ResourceAccessCheckerInterface::class),
            );
            $withHalFormsTemplates = static fn (NormalizerInterface $normalizer): HalFormsTemplatesNormalizer => new HalFormsTemplatesNormalizer(
                $normalizer,
                $halPotentialActionResolver,
                $app->make(NameConverterInterface::class),
            );

            $list = new \SplPriorityQueue();
            $list->insert($app->make(HydraEntrypointNormalizer::class), -800);
            $list->insert($withPotentialActions($app->make(HydraPartialCollectionViewNormalizer::class)), -800);
            $list->insert($app->make(HydraCollectionObjectNormalizer::class), -984);
            $list->insert($withHalFormsTemplates(new HalCollectionFiltersNormalizer(
                $app->make(HalCollectionNormalizer::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(ResourceClassResolverInterface::class),
            )), -800);
            $list->insert($app->make(HalEntrypointNormalizer::class), -985);
            $list->insert($app->make(HalObjectNormalizer::class), -995);
            $list->insert($withHalFormsTemplates($app->make(HalItemNormalizer::class)), -890);
            $list->insert($withPotentialActions($app->make(JsonLdItemNormalizer::class)), -890);
            $list->insert($app->make(JsonLdItemDenormalizer::class), -889);
            $list->insert($app->make(JsonLdObjectNormalizer::class), -995);
            $list->insert($app->make(ArrayDenormalizer::class), -990);
            $list->insert($app->make(DateTimeZoneNormalizer::class), -915);
            $list->insert($app->make(DateIntervalNormalizer::class), -915);
            $list->insert(new DataUriNormalizer(), -920);
            $list->insert($app->make(DateTimeNormalizer::class), -910);
            $list->insert($app->make(BackedEnumNormalizer::class), -910);
            $list->insert($app->make(ObjectNormalizer::class), -1000);
            $list->insert($app->make(ItemNormalizer::class), -895);
            $list->insert($app->make(ItemDenormalizer::class), -894);
            $list->insert(new LegacyOpenApiNormalizer($app->make(OpenApiNormalizer::class)), -780);
            $list->insert($app->make(HydraDocumentationNormalizer::class), -790);

            $list->insert($app->make(JsonApiEntrypointNormalizer::class), -800);
            $list->insert($app->make(JsonApiCollectionNormalizer::class), -985);
            $list->insert($app->make(JsonApiItemNormalizer::class), -890);
            $list->insert($app->make(JsonApiItemDenormalizer::class), -889);
            $list->insert($app->make(JsonApiErrorNormalizer::class), -790);
            $list->insert($app->make(JsonApiObjectNormalizer::class), -995);

            if (interface_exists(FieldsBuilderEnumInterface::class)) {
                $list->insert($app->make(GraphQlItemNormalizer::class), -890);
                $list->insert($app->make(GraphQlItemDenormalizer::class), -889);
                $list->insert($app->make(GraphQlObjectNormalizer::class), -995);
                $list->insert($app->make(GraphQlErrorNormalizer::class), -790);
                $list->insert($app->make(GraphQlValidationExceptionNormalizer::class), -780);
                $list->insert($app->make(GraphQlHttpExceptionNormalizer::class), -780);
                $list->insert($app->make(GraphQlRuntimeExceptionNormalizer::class), -780);
            }

            return $list;
        });

        $this->app->bind(SerializerInterface::class, Serializer::class);
        $this->app->bind(NormalizerInterface::class, Serializer::class);
        $this->app->singleton(Serializer::class, static function (Application $app) {
            // TODO: unused + implement hal/jsonapi ?
            // $list->insert($dataUriNormalizer, -920);
            // $list->insert($unwrappingDenormalizer, 1000);
            // $list->insert($jsonserializableNormalizer, -900);
            // $list->insert($uuidDenormalizer, -895); //Todo ramsey uuid support ?

            return new Serializer(
                iterator_to_array($app->make('api_platform_normalizer_list')),
                [
                    new JsonEncoder('json'),
                    $app->make(JsonEncoder::class),
                    new JsonEncoder('jsonopenapi'),
                    new JsonEncoder('jsonapi'),
                    new JsonEncoder('jsonhal'),
                    new JsonEncoder('halforms'),
                    new CsvEncoder(),
                ]
            );
        });

        $this->app->singleton(JsonLdItemNormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new JsonLdItemNormalizer(
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(ContextBuilderInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(ClassMetadataFactoryInterface::class),
                $defaultContext,
                $app->make(ResourceAccessCheckerInterface::class),
                // $app->make(TagCollectorInterface::class)
                null,
                null,
                $app->make(OperationResourceClassResolverInterface::class),
                subtypeResolver: self::getSubtypeResolver($app),
                viewResolverFactory: $app->make(ViewResolverFactoryInterface::class),
            );
        });

        $this->app->singleton(JsonLdItemDenormalizer::class, static function (Application $app) {
            $config = $app['config'];
            $defaultContext = $config->get('api-platform.serializer', []);

            return new JsonLdItemDenormalizer(
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(ClassMetadataFactoryInterface::class),
                $defaultContext,
                $app->make(ResourceAccessCheckerInterface::class),
                null,
                $app->make(OperationResourceClassResolverInterface::class),
                subtypeResolver: self::getSubtypeResolver($app),
            );
        });

        $this->app->singleton(InflectorInterface::class, static function (Application $app) {
            return new Inflector();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\InstallCommand::class,
                Console\DumpMetadataCommand::class,
                Console\Maker\MakeStateProcessorCommand::class,
                Console\Maker\MakeStateProviderCommand::class,
                Console\Maker\MakeFilterCommand::class,
                OpenApiCommand::class,
            ]);
        }
    }

    private function registerMcp(): void
    {
        $this->app->singleton(Registry::class, static function (Application $app) {
            return new Registry(
                null, // event dispatcher (todo)
                $app->make(LoggerInterface::class)
            );
        });

        $this->app->singleton(McpSchemaFactory::class, static function (Application $app) {
            return new McpSchemaFactory(
                $app->make(SchemaFactory::class)
            );
        });

        $this->app->singleton(ToolInputSchemaFactory::class, static function (Application $app) {
            return new ToolInputSchemaFactory(
                $app->make(McpSchemaFactory::class)
            );
        });

        $this->app->singleton(McpLoader::class, static function (Application $app) {
            return new McpLoader(
                $app->make(ResourceNameCollectionFactoryInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(McpSchemaFactory::class),
                $app->make(ToolInputSchemaFactory::class)
            );
        });
        $this->app->tag(McpLoader::class, 'mcp.loader');

        $this->app->singleton(McpAppsConfigurator::class, static function (Application $app) {
            return new McpAppsConfigurator(
                $app->make(ResourceNameCollectionFactoryInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class)
            );
        });

        $this->app->singleton(PolicyAccessChecker::class, static function (Application $app) {
            return new PolicyAccessChecker(
                $app->make(McpOperationMetadataFactory::class),
                $app->make(ResourceAccessCheckerInterface::class)
            );
        });

        $this->app->singleton(RegistryInterface::class, static function (Application $app) {
            return new SecureRegistry(
                $app->make(Registry::class),
                $app->make(McpLoader::class),
                $app->make(PolicyAccessChecker::class)
            );
        });

        // TODO: add more stores?
        $this->app->singleton('mcp.session.store', static function () {
            return new InMemorySessionStore(3600);
        });

        $this->app->singleton(Builder::class, static function (Application $app) {
            $config = $app['config'];

            $builder = Server::builder()
                ->setServerInfo(
                    $config->get('api-platform.title', 'API Platform'),
                    $config->get('api-platform.version', '1.0.0'),
                    $config->get('api-platform.description', 'My awesome API'),
                    [], // icons
                    null // website_url todo
                )
                ->setPaginationLimit(100)
                ->setRegistry($app->make(RegistryInterface::class))
                ->setSession($app->make('mcp.session.store'));

            foreach ($app->tagged('mcp.loader') as $loader) {
                $builder->addLoader($loader);
            }

            $builder->addRequestHandler($app->make(Handler::class));

            $app->make(McpAppsConfigurator::class)($builder);

            return $builder;
        });

        $this->app->singleton(Server::class, static function (Application $app) {
            return $app->make(Builder::class)->build();
        });

        $this->app->singleton(McpOperationMetadataFactory::class, static function (Application $app) {
            return new McpOperationMetadataFactory(
                $app->make(ResourceNameCollectionFactoryInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class)
            );
        });

        $this->app->singleton('api_platform.mcp.state_processor.write', static function (Application $app) {
            return new WriteProcessor(
                null,
                $app->make(CallableProcessor::class)
            );
        });

        $this->app->singleton(StructuredContentProcessor::class, static function (Application $app) {
            return new StructuredContentProcessor(
                $app->make(SerializerInterface::class),
                $app->make(SerializerContextBuilderInterface::class),
                $app->make('api_platform.mcp.state_processor.write')
            );
        });

        $this->app->singleton(RequestStack::class, static function (Application $app) {
            return new RequestStack();
        });

        $this->app->singleton(Handler::class, static function (Application $app) {
            return new Handler(
                $app->make(McpOperationMetadataFactory::class),
                $app->make(ProviderInterface::class),
                $app->make(StructuredContentProcessor::class),
                $app->make(RequestStack::class),
                $app->make(ToolInputSchemaFactory::class),
                $app->make(LoggerInterface::class),
                $app['config']->get('api-platform.exception_to_status', [])
            );
        });

        $this->app->extend(IriConverterInterface::class, static function (IriConverterInterface $iriConverter) {
            return new McpIriConverter($iriConverter);
        });

        // Register Symfony MCP controller
        $this->app->singleton(McpController::class, static function (Application $app) {
            if (!class_exists('Http\Discovery\Psr17Factory')) {
                throw new \RuntimeException('PSR-17 HTTP factory implementation not available. Please install php-http/discovery.');
            }

            $psr17Factory = new Psr17Factory();
            $psrHttpFactory = new PsrHttpFactory(
                $psr17Factory,
                $psr17Factory,
                $psr17Factory,
                $psr17Factory
            );
            $httpFoundationFactory = new HttpFoundationFactory();

            return new McpController(
                $app->make(Server::class),
                $psrHttpFactory,
                $httpFoundationFactory,
                $psr17Factory,
                $psr17Factory,
                new MiddlewareFactory()
            );
        });
    }

    private function registerGraphQl(): void
    {
        $this->app->singleton(GraphQlItemNormalizer::class, static function (Application $app) {
            return new GraphQlItemNormalizer(
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(IdentifiersExtractorInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(SerializerClassMetadataFactory::class),
                null,
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(ResourceAccessCheckerInterface::class)
            );
        });

        $this->app->singleton(GraphQlItemDenormalizer::class, static function (Application $app) {
            return new GraphQlItemDenormalizer(
                $app->make(PropertyNameCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
                $app->make(IriConverterInterface::class),
                $app->make(ResourceClassResolverInterface::class),
                $app->make(PropertyAccessorInterface::class),
                $app->make(NameConverterInterface::class),
                $app->make(SerializerClassMetadataFactory::class),
                [],
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(ResourceAccessCheckerInterface::class)
            );
        });

        $this->app->singleton(GraphQlObjectNormalizer::class, static function (Application $app) {
            return new GraphQlObjectNormalizer(
                $app->make(ObjectNormalizer::class),
            );
        });

        $this->app->singleton(GraphQlErrorNormalizer::class, static function () {
            return new GraphQlErrorNormalizer();
        });

        $this->app->singleton(GraphQlValidationExceptionNormalizer::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new GraphQlValidationExceptionNormalizer($config->get('api-platform.exception_to_status'));
        });

        $this->app->singleton(GraphQlHttpExceptionNormalizer::class, static function () {
            return new GraphQlHttpExceptionNormalizer();
        });

        $this->app->singleton(GraphQlRuntimeExceptionNormalizer::class, static function () {
            return new GraphQlHttpExceptionNormalizer();
        });

        $this->app->singleton('api_platform.graphql.type_locator', static function (Application $app) {
            $tagged = iterator_to_array($app->tagged('api_platform.graphql.type'));
            $services = [];
            foreach ($tagged as $service) {
                $services[$service->name] = $service;
            }

            return new ServiceLocator($services);
        });

        $this->app->singleton(TypesFactoryInterface::class, static function (Application $app) {
            $tagged = iterator_to_array($app->tagged('api_platform.graphql.type'));

            return new TypesFactory($app->make('api_platform.graphql.type_locator'), array_column($tagged, 'name'));
        });

        $this->app->singleton(TypesContainerInterface::class, static function () {
            return new TypesContainer();
        });

        $this->app->singleton(ResourceFieldResolver::class, static function (Application $app) {
            return new ResourceFieldResolver($app->make(IriConverterInterface::class));
        });

        $this->app->singleton(ContextAwareTypeBuilderInterface::class, static function (Application $app) {
            return new TypeBuilder(
                $app->make(TypesContainerInterface::class),
                $app->make(ResourceFieldResolver::class),
                null,
                $app->make(Pagination::class)
            );
        });

        $this->app->singleton(TypeConverterInterface::class, static function (Application $app) {
            return new TypeConverter(
                $app->make(ContextAwareTypeBuilderInterface::class),
                $app->make(TypesContainerInterface::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(PropertyMetadataFactoryInterface::class),
            );
        });

        $this->app->singleton(GraphQlSerializerContextBuilder::class, static function (Application $app) {
            return new GraphQlSerializerContextBuilder($app->make(NameConverterInterface::class));
        });

        $this->app->singleton(GraphQlReadProvider::class, function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new GraphQlReadProvider(
                $this->app->make(CallableProvider::class),
                $app->make(IriConverterInterface::class),
                $app->make(GraphQlSerializerContextBuilder::class),
                $config->get('api-platform.graphql.nesting_separator') ?? '__'
            );
        });
        $this->app->alias(GraphQlReadProvider::class, 'api_platform.graphql.state_provider.read');

        $this->app->singleton(ErrorProvider::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new ErrorProvider(
                $config->get('app.debug'),
                $app->make(ResourceClassResolver::class),
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
            );
        });

        $this->app->singleton(ResolverProvider::class, static function (Application $app) {
            $resolvers = iterator_to_array($app->tagged('api_platform.graphql.resolver'));
            $taggedItemResolvers = iterator_to_array($app->tagged(QueryItemResolverInterface::class));
            $taggedCollectionResolvers = iterator_to_array($app->tagged(QueryCollectionResolverInterface::class));

            return new ResolverProvider(
                $app->make('api_platform.graphql.state_provider.access_checker'),
                new ServiceLocator([...$resolvers, ...$taggedItemResolvers, ...$taggedCollectionResolvers]),
            );
        });

        $this->app->alias(ResolverProvider::class, 'api_platform.graphql.state_provider.resolver');

        $this->app->singleton(GraphQlDenormalizeProvider::class, function (Application $app) {
            return new GraphQlDenormalizeProvider(
                $this->app->make(ResolverProvider::class),
                $app->make(SerializerInterface::class),
                $app->make(GraphQlSerializerContextBuilder::class)
            );
        });

        $this->app->alias(GraphQlDenormalizeProvider::class, 'api_platform.graphql.state_provider.denormalize');

        $this->app->singleton('api_platform.graphql.state_provider.access_checker', static function (Application $app) {
            return new AccessCheckerProvider($app->make(GraphQlReadProvider::class), $app->make(ResourceAccessCheckerInterface::class));
        });

        $this->app->singleton(NormalizeProcessor::class, static function (Application $app) {
            return new NormalizeProcessor(
                $app->make(SerializerInterface::class),
                $app->make(GraphQlSerializerContextBuilder::class),
                $app->make(Pagination::class)
            );
        });
        $this->app->alias(NormalizeProcessor::class, 'api_platform.graphql.state_processor.normalize');

        $this->app->singleton('api_platform.graphql.state_processor', static function (Application $app) {
            return new WriteProcessor(
                $app->make('api_platform.graphql.state_processor.normalize'),
                $app->make(CallableProcessor::class),
            );
        });

        $this->app->singleton(ResolverFactoryInterface::class, static function (Application $app) {
            return new ResolverFactory(
                $app->make('api_platform.graphql.state_provider.parameter'),
                $app->make('api_platform.graphql.state_processor'),
                $app->make('api_platform.graphql.runtime_operation_metadata_factory'),
            );
        });

        $this->app->singleton('api_platform.graphql.runtime_operation_metadata_factory', static function (Application $app) {
            return new RuntimeOperationMetadataFactory(
                $app->make(ResourceMetadataCollectionFactoryInterface::class),
                $app->make(UrlGeneratorRouter::class)
            );
        });

        $this->app->singleton(SchemaBuilderInterface::class, static function (Application $app) {
            return new SchemaBuilder($app->make(ResourceNameCollectionFactoryInterface::class), $app->make(ResourceMetadataCollectionFactoryInterface::class), $app->make(TypesFactoryInterface::class), $app->make(TypesContainerInterface::class), $app->make(FieldsBuilderEnumInterface::class));
        });

        $this->app->singleton(ErrorHandlerInterface::class, static function () {
            return new GraphQlErrorHandler();
        });

        $this->app->singleton(ExecutorInterface::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new Executor($config->get('api-platform.graphql.introspection.enabled') ?? false, $config->get('api-platform.graphql.max_query_complexity') ?? 500, $config->get('api-platform.graphql.max_query_depth') ?? 200);
        });

        $this->app->singleton(GraphiQlController::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];
            $prefix = $config->get('api-platform.defaults.route_prefix') ?? '';

            return new GraphiQlController($prefix);
        });

        $this->app->singleton(GraphQlEntrypointController::class, static function (Application $app) {
            /** @var ConfigRepository */
            $config = $app['config'];

            return new GraphQlEntrypointController(
                $app->make(SchemaBuilderInterface::class),
                $app->make(ExecutorInterface::class),
                $app->make(GraphiQlController::class),
                $app->make(SerializerInterface::class),
                $app->make(ErrorHandlerInterface::class),
                debug: $config->get('app.debug'),
                negotiator: $app->make(Negotiator::class),
                formats: $config->get('api-platform.formats')
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/config/api-platform.php' => $this->app->configPath('api-platform.php'),
            ], 'api-platform-config');

            $this->publishes([
                __DIR__.'/public' => $this->app->publicPath('vendor/api-platform'),
            ], ['api-platform-assets', 'public']);
        }

        $this->loadViewsFrom(__DIR__.'/resources/views', 'api-platform');

        $config = $this->app['config'];

        if ($config->get('api-platform.graphql.enabled')) {
            $fieldsBuilder = $this->app->make(FieldsBuilderEnumInterface::class);
            $typeBuilder = $this->app->make(ContextAwareTypeBuilderInterface::class);
            $typeBuilder->setFieldsBuilderLocator(new ServiceLocator(['api_platform.graphql.fields_builder' => $fieldsBuilder]));
        }

        Event::listen(RequestHandled::class, function (): void {
            $this->app->make(SkolemIriConverter::class)->reset();

            foreach ([ItemNormalizer::class, ItemDenormalizer::class, JsonLdItemNormalizer::class, JsonLdItemDenormalizer::class, JsonApiItemNormalizer::class, JsonApiItemDenormalizer::class, HalItemNormalizer::class, GraphQlItemNormalizer::class, GraphQlItemDenormalizer::class] as $normalizer) {
                if ($this->app->resolved($normalizer) && ($instance = $this->app->make($normalizer)) instanceof ResetInterface) {
                    $instance->reset();
                }
            }
        });

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
    }

    /**
     * The API catalog (RFC 9727) requires symfony/web-link 8.2 or later.
     */
    private static function isApiCatalogEnabled(ConfigRepository $config): bool
    {
        return $config->get('api-platform.enable_api_catalog', true) && class_exists(JsonLinksetSerializer::class);
    }

    private static function getSubtypeResolver(Application $app): ?SubtypeResolverInterface
    {
        return $app['config']->get('api-platform.serializer.discriminator_map', false) ? $app->make(SubtypeResolverInterface::class) : null;
    }
}
