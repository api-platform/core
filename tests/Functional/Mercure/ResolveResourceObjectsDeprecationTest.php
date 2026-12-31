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

namespace ApiPlatform\Tests\Functional\Mercure;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Test\Client;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\MercureMappedResource;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\DummyMercure;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\MercureMappedEntity;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\RelatedDummy;
use ApiPlatform\Tests\Fixtures\TestBundle\Mercure\TestHub;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Mercure\Update;

class ResolveResourceObjectsAppKernel extends \AppKernel
{
    public static ?bool $resolveResourceObjects = null;

    public function getCacheDir(): string
    {
        return parent::getCacheDir().'/resolve_resource_objects_'.json_encode(self::$resolveResourceObjects);
    }

    public function getLogDir(): string
    {
        return parent::getLogDir().'/resolve_resource_objects';
    }

    protected function configureContainer(ContainerBuilder $c, LoaderInterface $loader): void
    {
        parent::configureContainer($c, $loader);

        $loader->load(static function (ContainerBuilder $container): void {
            $container->loadFromExtension('api_platform', ['mercure' => ['resolve_resource_objects' => self::$resolveResourceObjects]]);
        });
    }
}

final class ResolveResourceObjectsDeprecationTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    public static function getResources(): array
    {
        return [MercureMappedResource::class, DummyMercure::class, RelatedDummy::class];
    }

    protected static function getKernelClass(): string
    {
        return ResolveResourceObjectsAppKernel::class;
    }

    #[TestWith([null, 0, 1])]
    #[TestWith([false, 0, 0])]
    #[TestWith([true, 1, 0])]
    public function testMappedEntity(?bool $resolveResourceObjects, int $updates, int $deprecations): void
    {
        $this->bootWith($resolveResourceObjects, [MercureMappedEntity::class]);
        $client = self::createClient();

        foreach ([
            ['POST', '/mercure_mapped_resources', ['headers' => ['Content-Type' => 'application/ld+json'], 'json' => ['name' => 'created']]],
            ['PATCH', '/mercure_mapped_resources/1', ['headers' => ['Content-Type' => 'application/merge-patch+json'], 'json' => ['name' => 'updated']]],
            ['DELETE', '/mercure_mapped_resources/1', []],
        ] as [$method, $url, $options]) {
            $messages = $this->collectDeprecations(static fn () => $client->request($method, $url, $options));

            $this->assertResponseIsSuccessful();
            $this->assertCount($updates, $this->getUpdates($client), $method);
            $this->assertCount($deprecations, $messages, $method);
            if ($deprecations) {
                $this->assertStringContainsString(MercureMappedEntity::class, $messages[0]);
            }
        }
    }

    public function testResourceEntityDoesNotTriggerTheDeprecation(): void
    {
        $this->bootWith(null, [DummyMercure::class, RelatedDummy::class]);
        $client = self::createClient();

        $messages = $this->collectDeprecations(static fn () => $client->request('POST', '/dummy_mercures', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'json' => ['name' => 'created', 'description' => 'created'],
        ]));

        $this->assertResponseStatusCodeSame(201);
        $this->assertCount(1, $this->getUpdates($client));
        $this->assertSame([], $messages);
    }

    /**
     * @param class-string[] $entities
     */
    private function bootWith(?bool $resolveResourceObjects, array $entities): void
    {
        ResolveResourceObjectsAppKernel::$resolveResourceObjects = $resolveResourceObjects;

        if ('mongodb' === static::getContainer()->getParameter('kernel.environment')) {
            $this->markTestSkipped('ORM only.');
        }

        $this->recreateSchema($entities);
    }

    /**
     * @return Update[]
     */
    private function getUpdates(Client $client): array
    {
        $hub = $client->getContainer()->get('mercure.hub.default.test_hub');
        \assert($hub instanceof TestHub);

        return $hub->getUpdates();
    }

    /**
     * @return list<string>
     */
    private function collectDeprecations(callable $callback): array
    {
        $messages = [];
        $previous = set_error_handler(static function (int $type, string $message, string $file, int $line) use (&$messages, &$previous): bool {
            if (\E_USER_DEPRECATED === $type && str_contains($message, 'resolve_resource_objects')) {
                $messages[] = $message;

                return true;
            }

            return $previous ? (bool) $previous($type, $message, $file, $line) : false;
        });

        try {
            $callback();
        } finally {
            restore_error_handler();
        }

        return $messages;
    }
}
