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

namespace ApiPlatform\Tests\Symfony\Bundle\DependencyInjection\Compiler;

use ApiPlatform\Symfony\Bundle\DependencyInjection\Compiler\ElasticsearchClientPass;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @author Baptiste Meyer <baptiste.meyer@gmail.com>
 */
class ElasticsearchClientPassTest extends TestCase
{
    use ProphecyTrait;

    public function testConstruct(): void
    {
        self::assertInstanceOf(CompilerPassInterface::class, new ElasticsearchClientPass());
    }

    public function testProcess(): void
    {
        // ES v7
        if (class_exists(\Elasticsearch\ClientBuilder::class)) {
            $clientBuilder = \Elasticsearch\ClientBuilder::class;

            $expectedArguments = [
                Argument::withEntry('hosts', ['http://localhost:9200']),
                Argument::withEntry('logger', Argument::type(Reference::class)),
                Argument::withEntry('tracer', Argument::type(Reference::class)),
                Argument::size(3),
            ];
        // ES v8 and up
        } else {
            $clientBuilder = \Elastic\Elasticsearch\ClientBuilder::class;

            $expectedArguments = [
                Argument::withEntry('hosts', ['http://localhost:9200']),
                Argument::withEntry('logger', Argument::type(Reference::class)),
                Argument::size(2),
            ];
        }

        $clientDefinitionProphecy = $this->prophesize(Definition::class);
        $clientDefinitionProphecy->setFactory([$clientBuilder, 'fromConfig'])->willReturn($clientDefinitionProphecy->reveal())->shouldBeCalled();
        $clientDefinitionProphecy->setArguments(
            Argument::allOf(
                Argument::withEntry(0, Argument::allOf(...$expectedArguments)),
                Argument::size(1)
            )
        )->willReturn($clientDefinitionProphecy->reveal())->shouldBeCalled();

        $containerBuilderProphecy = $this->prophesize(ContainerBuilder::class);
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.enabled')->willReturn(true)->shouldBeCalled();
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.client')->willReturn('elasticsearch')->shouldBeCalled();
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.hosts')->willReturn(['http://localhost:9200'])->shouldBeCalled();
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.ssl_ca_bundle')->willReturn(null)->shouldBeCalled();
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.ssl_verification')->willReturn(true)->shouldBeCalled();
        $containerBuilderProphecy->has('logger')->willReturn(true)->shouldBeCalled();
        $containerBuilderProphecy->getDefinition('api_platform.elasticsearch.client')->willReturn($clientDefinitionProphecy->reveal())->shouldBeCalled();

        (new ElasticsearchClientPass())->process($containerBuilderProphecy->reveal());
    }

    public function testProcessWithOpenSearchClient(): void
    {
        if (!class_exists(\OpenSearch\ClientBuilder::class)) {
            self::markTestSkipped('opensearch-project/opensearch-php is not installed.');
        }

        $clientDefinition = $this->createMock(Definition::class);
        $clientDefinition->expects($this->once())
            ->method('setFactory')
            ->with([\OpenSearch\ClientBuilder::class, 'fromConfig'])
            ->willReturnSelf();

        $clientDefinition->expects($this->once())
            ->method('setArguments')
            ->with($this->callback(static function (array $arguments): bool {
                $config = $arguments[0];
                self::assertArrayHasKey('hosts', $config);
                self::assertSame(['http://localhost:9200'], $config['hosts']);
                self::assertArrayHasKey('logger', $config);
                self::assertInstanceOf(Reference::class, $config['logger']);

                return true;
            }))
            ->willReturnSelf();

        $containerBuilder = $this->createMock(ContainerBuilder::class);
        $containerBuilder->method('getParameter')
            ->willReturnMap([
                ['api_platform.elasticsearch.enabled', true],
                ['api_platform.elasticsearch.client', 'opensearch'],
                ['api_platform.elasticsearch.hosts', ['http://localhost:9200']],
                ['api_platform.elasticsearch.ssl_ca_bundle', null],
                ['api_platform.elasticsearch.ssl_verification', true],
            ]);

        $containerBuilder->expects($this->once())
            ->method('has')
            ->with('logger')
            ->willReturn(true);

        $containerBuilder->expects($this->once())
            ->method('getDefinition')
            ->with('api_platform.elasticsearch.client')
            ->willReturn($clientDefinition);

        (new ElasticsearchClientPass())->process($containerBuilder);
    }

    public function testProcessWithoutConfiguration(): void
    {
        $clientBuilder = class_exists(\Elasticsearch\ClientBuilder::class)
            // ES v7
            ? \Elasticsearch\ClientBuilder::class
            // ES v8 and up
            : \Elastic\Elasticsearch\ClientBuilder::class;

        $clientDefinitionProphecy = $this->prophesize(Definition::class);
        $clientDefinitionProphecy->setFactory([$clientBuilder, 'build'])->willReturn($clientDefinitionProphecy->reveal())->shouldBeCalled();

        $containerBuilderProphecy = $this->prophesize(ContainerBuilder::class);
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.enabled')->willReturn(true)->shouldBeCalled();
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.client')->willReturn('elasticsearch')->shouldBeCalled();
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.hosts')->willReturn([])->shouldBeCalled();
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.ssl_ca_bundle')->willReturn(null)->shouldBeCalled();
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.ssl_verification')->willReturn(true)->shouldBeCalled();
        $containerBuilderProphecy->has('logger')->willReturn(false)->shouldBeCalled();
        $containerBuilderProphecy->getDefinition('api_platform.elasticsearch.client')->willReturn($clientDefinitionProphecy->reveal())->shouldBeCalled();

        (new ElasticsearchClientPass())->process($containerBuilderProphecy->reveal());
    }

    public function testProcessWithElasticsearchDisabled(): void
    {
        $containerBuilderProphecy = $this->prophesize(ContainerBuilder::class);
        $containerBuilderProphecy->getParameter('api_platform.elasticsearch.enabled')->willReturn(false)->shouldBeCalled();

        (new ElasticsearchClientPass())->process($containerBuilderProphecy->reveal());
    }

    public function testProcessWithSslCaBundle(): void
    {
        $clientBuilder = class_exists(\Elasticsearch\ClientBuilder::class)
            // ES v7
            ? \Elasticsearch\ClientBuilder::class
            // ES v8 and up
            : \Elastic\Elasticsearch\ClientBuilder::class;

        $clientDefinition = $this->createMock(Definition::class);
        $clientDefinition->expects($this->once())
            ->method('setFactory')
            ->with([$clientBuilder, 'fromConfig'])
            ->willReturnSelf();

        $clientDefinition->expects($this->once())
            ->method('setArguments')
            ->with($this->callback(static function (array $arguments): bool {
                $config = $arguments[0];
                self::assertArrayHasKey('hosts', $config);
                self::assertSame(['https://localhost:9200'], $config['hosts']);
                self::assertArrayHasKey('CABundle', $config);
                self::assertSame('/path/to/ca-bundle.crt', $config['CABundle']);
                self::assertArrayHasKey('logger', $config);
                self::assertInstanceOf(Reference::class, $config['logger']);

                return true;
            }))
            ->willReturnSelf();

        $containerBuilder = $this->createMock(ContainerBuilder::class);
        $containerBuilder->method('getParameter')
            ->willReturnMap([
                ['api_platform.elasticsearch.enabled', true],
                ['api_platform.elasticsearch.client', 'elasticsearch'],
                ['api_platform.elasticsearch.hosts', ['https://localhost:9200']],
                ['api_platform.elasticsearch.ssl_ca_bundle', '/path/to/ca-bundle.crt'],
                ['api_platform.elasticsearch.ssl_verification', true],
            ]);

        $containerBuilder->expects($this->once())
            ->method('has')
            ->with('logger')
            ->willReturn(true);

        $containerBuilder->expects($this->once())
            ->method('getDefinition')
            ->with('api_platform.elasticsearch.client')
            ->willReturn($clientDefinition);

        (new ElasticsearchClientPass())->process($containerBuilder);
    }

    public function testProcessWithSslVerificationDisabled(): void
    {
        $clientBuilder = class_exists(\Elasticsearch\ClientBuilder::class)
            ? \Elasticsearch\ClientBuilder::class
            : \Elastic\Elasticsearch\ClientBuilder::class;

        $clientDefinition = $this->createMock(Definition::class);
        $clientDefinition->expects($this->once())
            ->method('setFactory')
            ->with([$clientBuilder, 'fromConfig'])
            ->willReturnSelf();

        $clientDefinition->expects($this->once())
            ->method('setArguments')
            ->with($this->callback(static function (array $arguments): bool {
                $config = $arguments[0];
                self::assertArrayHasKey('hosts', $config);
                self::assertSame(['https://localhost:9200'], $config['hosts']);
                self::assertArrayHasKey('SSLVerification', $config);
                self::assertFalse($config['SSLVerification']);
                self::assertArrayHasKey('logger', $config);
                self::assertInstanceOf(Reference::class, $config['logger']);

                return true;
            }))
            ->willReturnSelf();

        $containerBuilder = $this->createMock(ContainerBuilder::class);
        $containerBuilder->method('getParameter')
            ->willReturnMap([
                ['api_platform.elasticsearch.enabled', true],
                ['api_platform.elasticsearch.client', 'elasticsearch'],
                ['api_platform.elasticsearch.hosts', ['https://localhost:9200']],
                ['api_platform.elasticsearch.ssl_ca_bundle', null],
                ['api_platform.elasticsearch.ssl_verification', false],
            ]);

        $containerBuilder->expects($this->once())
            ->method('has')
            ->with('logger')
            ->willReturn(true);

        $containerBuilder->expects($this->once())
            ->method('getDefinition')
            ->with('api_platform.elasticsearch.client')
            ->willReturn($clientDefinition);

        (new ElasticsearchClientPass())->process($containerBuilder);
    }
}
