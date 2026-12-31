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

namespace ApiPlatform\Tests\Symfony\Bundle\DependencyInjection;

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\HeaderParameter;
use ApiPlatform\Symfony\Bundle\DependencyInjection\Configuration;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Exception\InvalidTypeException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\JsonStreamer\JsonStreamWriter;
use Symfony\Component\Serializer\Exception\ExceptionInterface;

/**
 * @author Kévin Dunglas <dunglas@gmail.com>
 * @author Baptiste Meyer <baptiste.meyer@gmail.com>
 */
class ConfigurationTest extends TestCase
{
    private Configuration $configuration;

    private Processor $processor;

    protected function setUp(): void
    {
        $this->configuration = new Configuration();
        $this->processor = new Processor();
    }

    public function testDefaultConfig(): void
    {
        $this->runDefaultConfigTests();
    }

    public function testDefaultConfigWithMongoDbOdm(): void
    {
        $this->runDefaultConfigTests(['orm', 'odm']);
    }

    private function runDefaultConfigTests(array $doctrineIntegrationsToLoad = ['orm']): void
    {
        $treeBuilder = $this->configuration->getConfigTreeBuilder();
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'title' => 'title',
                'description' => 'description',
                'version' => '1.0.0',
                'doctrine' => [
                    'enabled' => \in_array('orm', $doctrineIntegrationsToLoad, true),
                ],
                'doctrine_mongodb_odm' => [
                    'enabled' => \in_array('odm', $doctrineIntegrationsToLoad, true),
                ],
            ],
        ]);

        $this->assertInstanceOf(ConfigurationInterface::class, $this->configuration);
        $this->assertInstanceOf(TreeBuilder::class, $treeBuilder);
        $this->assertEquals([
            'title' => 'title',
            'description' => 'description',
            'enable_json_streamer' => class_exists(ControllerHelper::class) && class_exists(JsonStreamWriter::class),
            'version' => '1.0.0',
            'show_webby' => true,
            'formats' => [
                'jsonld' => ['mime_types' => ['application/ld+json']],
            ],
            'docs_formats' => [
                'jsonopenapi' => ['mime_types' => ['application/vnd.openapi+json']],
                'yamlopenapi' => ['mime_types' => ['application/vnd.openapi+yaml']],
                'jsonld' => ['mime_types' => ['application/ld+json']],
                'html' => ['mime_types' => ['text/html']],
            ],
            'patch_formats' => [
                'json' => ['mime_types' => ['application/merge-patch+json']],
            ],
            'error_formats' => [
                'jsonproblem' => ['mime_types' => ['application/problem+json']],
                'jsonld' => ['mime_types' => ['application/ld+json']],
                'json' => ['mime_types' => ['application/problem+json', 'application/json']],
            ],
            'jsonschema_formats' => [],
            'json_schema' => [
                'generator' => false,
            ],
            'exception_to_status' => [
                ExceptionInterface::class => Response::HTTP_BAD_REQUEST,
                InvalidArgumentException::class => Response::HTTP_BAD_REQUEST,
                OptimisticLockException::class => Response::HTTP_CONFLICT,
                UniqueConstraintViolationException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
                ForeignKeyConstraintViolationException::class => Response::HTTP_CONFLICT,
            ],
            'path_segment_name_generator' => 'api_platform.metadata.path_segment_name_generator.underscore',
            'inflector' => 'api_platform.metadata.inflector',
            'validator' => [
                'serialize_payload_fields' => [],
            ],
            'name_converter' => null,
            'enable_swagger' => true,
            'enable_swagger_ui' => true,
            'enable_entrypoint' => true,
            'enable_re_doc' => true,
            'enable_docs' => true,
            'enable_profiler' => true,
            'graphql' => [
                'enabled' => true,
                'default_ide' => 'graphiql',
                'graphiql' => [
                    'enabled' => true,
                ],
                'introspection' => [
                    'enabled' => true,
                ],
                'max_query_depth' => 20,
                'max_query_complexity' => 500,
                'nesting_separator' => '_',
                'collection' => [
                    'pagination' => [
                        'enabled' => true,
                    ],
                ],
            ],
            'elasticsearch' => [
                'enabled' => false,
                'hosts' => [],
                'ssl_ca_bundle' => null,
                'ssl_verification' => true,
                'client' => 'elasticsearch',
            ],
            'oauth' => [
                'enabled' => false,
                'clientId' => '',
                'clientSecret' => '',
                'type' => 'oauth2',
                'flow' => 'application',
                'tokenUrl' => '',
                'authorizationUrl' => '',
                'refreshUrl' => '',
                'scopes' => [],
                'pkce' => false,
            ],
            'swagger' => [
                'versions' => [3],
                'api_keys' => [],
                'http_auth' => [],
                'swagger_ui_extra_configuration' => [],
                'persist_authorization' => false,
                'with_credentials' => false,
            ],
            'eager_loading' => [
                'enabled' => true,
                'max_joins' => 30,
                'force_eager' => true,
                'honor_fetch_eager' => false,
                'fetch_partial' => false,
            ],
            'collection' => [
                'exists_parameter_name' => 'exists',
                'order' => 'ASC',
                'order_parameter_name' => 'order',
                'order_nulls_comparison' => null,
                'pagination' => [
                    'enabled' => true,
                    'page_parameter_name' => 'page',
                    'enabled_parameter_name' => 'pagination',
                    'items_per_page_parameter_name' => 'itemsPerPage',
                    'partial_parameter_name' => 'partial',
                ],
            ],
            'mapping' => [
                'imports' => [],
                'paths' => [],
            ],
            'http_cache' => [
                'invalidation' => [
                    'enabled' => false,
                    'request_options' => [],
                    'max_header_length' => 7500,
                    'purger' => 'api_platform.http_cache.purger.varnish',
                    'urls' => [],
                    'scoped_clients' => [],
                ],
                'public' => null,
            ],
            'doctrine' => [
                'enabled' => \in_array('orm', $doctrineIntegrationsToLoad, true),
            ],
            'doctrine_mongodb_odm' => [
                'enabled' => \in_array('odm', $doctrineIntegrationsToLoad, true),
            ],
            'messenger' => [
                'enabled' => true,
            ],
            'mercure' => [
                'enabled' => true,
                'hub_url' => null,
                'include_type' => false,
                'resolve_resource_objects' => null,
            ],
            'asset_package' => null,
            'openapi' => [
                'contact' => [
                    'name' => null,
                    'url' => null,
                    'email' => null,
                ],
                'termsOfService' => null,
                'license' => [
                    'name' => null,
                    'url' => null,
                    'identifier' => null,
                ],
                'swagger_ui_extra_configuration' => [],
                'overrideResponses' => true,
                'tags' => [],
                'error_resource_class' => null,
                'validation_error_resource_class' => null,
                'scalar_extra_configuration' => [],
            ],
            'maker' => [
                'enabled' => true,
                'namespace_prefix' => '',
            ],
            'use_symfony_listeners' => false,
            'handle_symfony_errors' => false,
            'serializer' => [
                'hydra_prefix' => null,
                'discriminator_map' => false,
            ],
            'enable_phpdoc_parser' => true,
            'mcp' => [
                'enabled' => true,
                'format' => 'jsonld',
                'servers' => [],
            ],
            'jsonapi' => [
                'use_iri_as_id' => false,
                'allow_client_generated_id' => false,
                'strict_resource_type' => false,
                'strict_member_names' => false,
            ],
            'enable_scalar' => true,
            'enable_head_request_optimization' => true,
        ], $config);
    }

    public static function invalidHttpStatusCodeProvider(): array
    {
        return [
            [0],
            [99],
            [700],
            [1000],
        ];
    }

    #[DataProvider('invalidHttpStatusCodeProvider')]
    public function testExceptionToStatusConfigWithInvalidHttpStatusCode($invalidHttpStatusCode): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/The HTTP status code ".+" is not valid\\./');

        $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'exception_to_status' => [
                    \Exception::class => $invalidHttpStatusCode,
                ],
            ],
        ]);
    }

    public static function objectDefaultProvider(): iterable
    {
        yield 'mcp' => ['mcp', ['tool' => ['description' => 'Get a book']]];
        yield 'graph_ql_operations' => ['graph_ql_operations', [['class' => 'ApiPlatform\Metadata\GraphQl\Query']]];
        yield 'state_options' => ['state_options', ['entity_class' => 'App\Entity\Book']];
        yield 'links' => ['links', [['rel' => 'preload', 'href' => '/books']]];
        yield 'openapi' => ['openapi', ['summary' => 'A book']];
    }

    #[DataProvider('objectDefaultProvider')]
    public function testDefaultsThatNeedObjects(string $key, array $value): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(\sprintf('The "defaults.%s" option is not supported, it needs objects. Set it on the resources instead.', $key));

        $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'defaults' => [$key => $value],
            ],
        ]);
    }

    public function testDefaultsThatNeedObjectsInCamelCase(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The "defaults.state_options" option is not supported, it needs objects. Set it on the resources instead.');

        $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'defaults' => ['stateOptions' => ['entity_class' => 'App\\Entity\\Book']],
            ],
        ]);
    }

    public function testOpenapiDefaultCanBeABoolean(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'defaults' => ['openapi' => false],
            ],
        ]);

        $this->assertFalse($config['defaults']['openapi']);
    }

    public static function invalidHttpStatusCodeValueProvider(): array
    {
        return [
            [true],
            [null],
            [-\INF],
            [40.4],
            ['foo'],
            ['HTTP_FOO_BAR'],
        ];
    }

    #[DataProvider('invalidHttpStatusCodeValueProvider')]
    public function testExceptionToStatusConfigWithInvalidHttpStatusCodeValue($invalidHttpStatusCodeValue): void
    {
        $this->expectException(InvalidTypeException::class);
        $this->expectExceptionMessageMatches('/Invalid type for path "api_platform\\.exception_to_status\\.Exception". Expected "?int"?, but got .+\\./');

        $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'exception_to_status' => [
                    \Exception::class => $invalidHttpStatusCodeValue,
                ],
            ],
        ]);
    }

    /**
     * Test config for api keys.
     */
    public function testInvalidApiKeysConfig(): void
    {
        $this->expectExceptionMessage('The api keys "key" is not valid according to the pattern enforced by OpenAPI 3.1 ^[a-zA-Z0-9._-]+$.');
        $exampleConfig = [
            'name' => 'Authorization',
            'type' => 'query',
        ];

        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'swagger' => [
                    'api_keys' => ['Some Authorization name, like JWT' => $exampleConfig, 'Another-Auth' => $exampleConfig],
                ],
            ],
        ]);
    }

    /**
     * Test config for api keys.
     */
    public function testApiKeysConfig(): void
    {
        $exampleConfig = [
            'name' => 'Authorization',
            'type' => 'query',
        ];

        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'swagger' => [
                    'api_keys' => ['authorization_name_like_JWT' => $exampleConfig],
                ],
            ],
        ]);

        $this->assertArrayHasKey('api_keys', $config['swagger']);
        $this->assertSame($exampleConfig, $config['swagger']['api_keys']['authorization_name_like_JWT']);
    }

    /**
     * Test config for disabled swagger versions.
     */
    public function testDisabledSwaggerVersionConfig(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'enable_swagger' => false,
                'swagger' => [
                    'versions' => [3],
                ],
            ],
        ]);

        $this->assertArrayHasKey('versions', $config['swagger']);
        $this->assertEmpty($config['swagger']['versions']);
    }

    /**
     * Test config for swagger versions.
     */
    public function testSwaggerVersionConfig(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'swagger' => [
                    'versions' => [3],
                ],
            ],
        ]);

        $this->assertArrayHasKey('versions', $config['swagger']);
        $this->assertEquals([3], $config['swagger']['versions']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/Only the versions .+ are supported. Got .+./');

        $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'swagger' => [
                    'versions' => [1],
                ],
            ],
        ]);
    }

    /**
     * Test config for empty title and description.
     */
    public function testEmptyTitleDescriptionConfig(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [],
        ]);

        $this->assertSame('', $config['title']);
        $this->assertSame('', $config['description']);
    }

    public function testEnableElasticsearch(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'elasticsearch' => true,
            ],
        ]);

        $this->assertTrue($config['elasticsearch']['enabled']);
    }

    /**
     * Test config for http auth.
     */
    public function testHttpAuth(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'swagger' => [
                    'http_auth' => ['PAT' => [
                        'scheme' => 'bearer',
                        'bearerFormat' => 'JWT',
                    ]],
                ],
            ],
        ]);

        $this->assertArrayHasKey('http_auth', $config['swagger']);
        $this->assertSame(['scheme' => 'bearer', 'bearerFormat' => 'JWT'], $config['swagger']['http_auth']['PAT']);
    }

    /**
     * Test openapi tags.
     */
    public function testOpenApiTags(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'openapi' => [
                    'tags' => [
                        ['name' => 'test', 'description' => 'test2'],
                        ['name' => 'test3'],
                    ],
                ],
            ],
        ]);

        $this->assertEquals(['name' => 'test3', 'description' => null], $config['openapi']['tags'][1]);
    }

    public function testElasticsearchSslCaBundleConfiguration(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'elasticsearch' => [
                    'enabled' => true,
                    'hosts' => ['https://localhost:9200'],
                    'ssl_ca_bundle' => '/path/to/ca-bundle.crt',
                ],
            ],
        ]);

        $this->assertTrue($config['elasticsearch']['enabled']);
        $this->assertSame('/path/to/ca-bundle.crt', $config['elasticsearch']['ssl_ca_bundle']);
        $this->assertTrue($config['elasticsearch']['ssl_verification']);
    }

    public function testElasticsearchSslVerificationDisabled(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'elasticsearch' => [
                    'enabled' => true,
                    'hosts' => ['https://localhost:9200'],
                    'ssl_verification' => false,
                ],
            ],
        ]);

        $this->assertTrue($config['elasticsearch']['enabled']);
        $this->assertFalse($config['elasticsearch']['ssl_verification']);
        $this->assertNull($config['elasticsearch']['ssl_ca_bundle']);
    }

    public function testElasticsearchOpenSearchClientRequiresPackage(): void
    {
        if (class_exists(\OpenSearch\Client::class)) {
            self::markTestSkipped('opensearch-project/opensearch-php is installed.');
        }

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Setting api_platform.elasticsearch.client to "opensearch" requires the opensearch-project/opensearch-php package.');

        $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'elasticsearch' => [
                    'enabled' => true,
                    'client' => 'opensearch',
                ],
            ],
        ]);
    }

    public function testElasticsearchSslCaBundleAndVerificationDisabledMutuallyExclusive(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The "ssl_ca_bundle" and "ssl_verification: false" options cannot be used together. Either provide a CA bundle path or disable SSL verification, not both.');

        $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'elasticsearch' => [
                    'enabled' => true,
                    'hosts' => ['https://localhost:9200'],
                    'ssl_ca_bundle' => '/path/to/ca-bundle.crt',
                    'ssl_verification' => false,
                ],
            ],
        ]);
    }

    public function testOauthScopeNaming(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'oauth' => [
                    'enabled' => true,
                    'scopes' => [
                        'resource:read-write' => 'Read and write resource data',
                    ],
                ],
            ],
        ]);

        $this->assertEquals(['resource:read-write' => 'Read and write resource data'], $config['oauth']['scopes']);
    }

    #[TestWith([[], null])]
    #[TestWith([['resolve_resource_objects' => false], false])]
    #[TestWith([['resolve_resource_objects' => true], true])]
    public function testMercureResolveResourceObjects(array $mercureConfig, ?bool $expected): void
    {
        $config = $this->processor->processConfiguration($this->configuration, ['api_platform' => ['mercure' => $mercureConfig]]);

        $this->assertSame($expected, $config['mercure']['resolve_resource_objects']);
    }

    public function testDefaultParameters(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'defaults' => [
                    'parameters' => [
                        HeaderParameter::class => ['key' => 'API-Token'],
                        'request_id' => ['class' => HeaderParameter::class, 'key' => 'Request-ID'],
                        'api_version' => ['key' => 'api_version'],
                    ],
                ],
            ],
        ]);

        $this->assertCount(3, $config['defaults']['parameters']);
    }

    public static function invalidDefaultParameterProvider(): iterable
    {
        yield 'unknown class option' => ['api_token', ['class' => 'ApiPlatform\Metadata\HeaderParamter'], 'ApiPlatform\Metadata\HeaderParamter'];
        yield 'unknown class as key' => ['ApiPlatform\Metadata\HeaderParamter', ['key' => 'API-Token'], 'ApiPlatform\Metadata\HeaderParamter'];
        yield 'not a parameter' => ['api_token', ['class' => \stdClass::class], \stdClass::class];
    }

    #[DataProvider('invalidDefaultParameterProvider')]
    public function testDefaultParametersWithInvalidClass(string $name, array $parameter, string $class): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(\sprintf('The default parameter "%s" must reference a class extending "ApiPlatform\Metadata\Parameter", "%s" given.', $name, $class));

        $this->processor->processConfiguration($this->configuration, [
            'api_platform' => [
                'defaults' => [
                    'parameters' => [$name => $parameter],
                ],
            ],
        ]);
    }
}
