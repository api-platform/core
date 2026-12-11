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

use ApiPlatform\Symfony\Bundle\DependencyInjection\Compiler\McpRegistryPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

final class McpRegistryPassTest extends TestCase
{
    public function testDecoratesOnlyTheConfiguredServers(): void
    {
        $container = $this->createContainer();
        $container->setParameter('api_platform.mcp.servers', ['public']);

        (new McpRegistryPass())->process($container);

        $this->assertTrue($container->hasDefinition('api_platform.mcp.secure_registry.public'));
        $this->assertFalse($container->hasDefinition('api_platform.mcp.secure_registry.admin'));
    }

    public function testDecoratesEveryServerByDefault(): void
    {
        $container = $this->createContainer();

        (new McpRegistryPass())->process($container);

        $this->assertTrue($container->hasDefinition('api_platform.mcp.secure_registry.public'));
        $this->assertTrue($container->hasDefinition('api_platform.mcp.secure_registry.admin'));
    }

    public function testUnknownServerThrows(): void
    {
        $container = $this->createContainer();
        $container->setParameter('api_platform.mcp.servers', ['missing']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"missing"');

        (new McpRegistryPass())->process($container);
    }

    private function createContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition('api_platform.mcp.loader', new Definition(\stdClass::class));
        $container->setDefinition('api_platform.mcp.security.expression_access_checker', new Definition(\stdClass::class));

        foreach (['public', 'admin'] as $server) {
            $container->setDefinition(\sprintf('mcp.server.%s.builder', $server), (new Definition(\stdClass::class))->addTag('mcp.server.builder', ['server' => $server]));
            $container->setDefinition(\sprintf('mcp.server.%s.registry', $server), new Definition(\stdClass::class));
        }

        return $container;
    }
}
