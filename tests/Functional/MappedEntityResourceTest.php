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

namespace ApiPlatform\Tests\Functional;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\MappedEntityResource;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class MappedEntityResourceTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [MappedEntityResource::class];
    }

    protected function setUp(): void
    {
        if ($this->isMongoDB()) {
            $this->markTestSkipped('MongoDB not tested.');
        }

        if (!$this->getContainer()->has('api_platform.object_mapper')) {
            $this->markTestSkipped('ObjectMapper not installed');
        }

        $this->recreateSchema([MappedEntityResource::class]);
    }

    public function testEntityIsNotMappedToItself(): void
    {
        self::createClient()->request('POST', '/mapped_entity_resources', ['json' => ['name' => 'foo', 'code' => 'bar']]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertResponseHeaderSame('Location', '/mapped_entity_resources/1');
        $this->assertJsonContains(['@id' => '/mapped_entity_resources/1', 'id' => 1, 'name' => 'foo', 'code' => 'bar']);

        self::createClient()->request('GET', '/mapped_entity_resources');

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['hydra:member' => [['id' => 1, 'name' => 'foo', 'code' => 'bar']]]);
    }

    #[DataProvider('provideMethods')]
    public function testInputIsMappedToTheEntity(string $method, string $contentType): void
    {
        $manager = $this->getManager();
        $entity = new MappedEntityResource();
        $entity->name = 'foo';
        $entity->code = 'bar';
        $manager->persist($entity);
        $manager->flush();
        $manager->clear();

        self::createClient()->request($method, '/mapped_entity_resources/1', [
            'headers' => ['Content-Type' => $contentType],
            'json' => ['label' => 'baz'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['@id' => '/mapped_entity_resources/1', 'id' => 1, 'name' => 'baz', 'code' => 'bar']);
        $this->assertSame(1, $this->getManager()->getRepository(MappedEntityResource::class)->count([]));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMethods(): iterable
    {
        yield 'PATCH' => ['PATCH', 'application/merge-patch+json'];
        yield 'PUT' => ['PUT', 'application/ld+json'];
    }
}
