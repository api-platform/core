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

use ApiPlatform\Metadata\DynamicResource;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\DynamicResource\DynamicResourceHost;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\NamedResourceFaqEntry;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;

/**
 * Resources identified by a name which is not a PHP class, see https://github.com/api-platform/core/issues/8791.
 */
final class DynamicResourceTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [DynamicResourceHost::class];
    }

    public function testResourceMetadata(): void
    {
        self::bootKernel();
        $resourceMetadataCollection = static::getContainer()->get(ResourceMetadataCollectionFactoryInterface::class)->create('DynamicFaq');

        $operation = $resourceMetadataCollection->getOperation();
        $this->assertInstanceOf(HttpOperation::class, $operation);
        $this->assertSame('DynamicFaq', $operation->getClass());
        $this->assertSame('DynamicFaq', $operation->getShortName());
        $this->assertSame('/dynamic/faq/{id}', $operation->getUriTemplate());
    }

    public function testGetResourceFromIri(): void
    {
        self::bootKernel();
        $iriConverter = static::getContainer()->get(IriConverterInterface::class);

        $resource = $iriConverter->getResourceFromIri('/dynamic/faq/1');
        $this->assertInstanceOf(DynamicResource::class, $resource);
        $this->assertSame('DynamicFaq', $resource->getResource());
        $this->assertSame('What is API Platform?', $resource->__get('question'));
    }

    public function testGetItem(): void
    {
        self::createClient()->request('GET', '/dynamic/faq/1', ['headers' => ['Accept' => 'application/ld+json']]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            '@id' => '/dynamic/faq/1',
            '@type' => 'DynamicFaq',
            'id' => 1,
            'question' => 'What is API Platform?',
            'answer' => 'A framework.',
        ]);
    }

    public function testGetCollection(): void
    {
        self::createClient()->request('GET', '/dynamic/faq', ['headers' => ['Accept' => 'application/ld+json']]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            '@id' => '/dynamic/faq',
            'hydra:totalItems' => 2,
            'hydra:member' => [
                ['@id' => '/dynamic/faq/1', '@type' => 'DynamicFaq'],
                ['@id' => '/dynamic/faq/2', '@type' => 'DynamicFaq'],
            ],
        ]);
    }

    public function testGetRelation(): void
    {
        self::createClient()->request('GET', '/dynamic/faq_links/1', ['headers' => ['Accept' => 'application/ld+json']]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            '@id' => '/dynamic/faq_links/1',
            'faq' => '/dynamic/faq/1',
        ]);
    }

    public function testIriFromResourceAwareObject(): void
    {
        self::bootKernel();
        $iriConverter = static::getContainer()->get(IriConverterInterface::class);

        $this->assertSame('/dynamic/faq/1', $iriConverter->getIriFromResource(new DynamicResource('DynamicFaq', ['id' => 1])));
    }

    public function testOpenApi(): void
    {
        $response = self::createClient()->request('GET', '/docs', ['headers' => ['Accept' => 'application/vnd.openapi+json']]);

        $this->assertResponseIsSuccessful();
        $openApi = $response->toArray();
        $this->assertArrayHasKey('/dynamic/faq/{id}', $openApi['paths']);
        $this->assertArrayHasKey('/dynamic/faq', $openApi['paths']);
        $this->assertSame(['id', 'question', 'answer'], array_keys($openApi['components']['schemas']['DynamicFaq']['properties']));
    }

    public function testNamedResourceBackedByDoctrineOrmEntity(): void
    {
        if ($this->isMongoDB()) {
            $this->markTestSkipped();
        }

        $this->recreateSchema([NamedResourceFaqEntry::class]);
        $manager = $this->getManager();
        $entry = new NamedResourceFaqEntry();
        $entry->question = 'What is API Platform?';
        $entry->answer = 'A framework.';
        $manager->persist($entry);
        $manager->flush();

        $client = self::createClient();
        $client->request('GET', '/dynamic/orm_faq/1');
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['question' => 'What is API Platform?', 'answer' => 'A framework.']);

        $client->request('GET', '/dynamic/orm_faq');
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['hydra:member' => [['question' => 'What is API Platform?', 'answer' => 'A framework.']]]);
    }

    public function testPost(): void
    {
        self::createClient()->request('POST', '/dynamic/faq', ['headers' => ['Accept' => 'application/ld+json'], 'json' => ['question' => 'New?', 'answer' => 'Yes.']]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['@id' => '/dynamic/faq/3', '@type' => 'DynamicFaq', 'question' => 'New?', 'answer' => 'Yes.']);
    }

    public function testPatch(): void
    {
        self::createClient()->request('PATCH', '/dynamic/faq/1', ['headers' => ['Accept' => 'application/ld+json', 'Content-Type' => 'application/merge-patch+json'], 'json' => ['answer' => 'A PHP framework.']]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['@id' => '/dynamic/faq/1', 'question' => 'What is API Platform?', 'answer' => 'A PHP framework.']);
    }

    public function testPut(): void
    {
        self::createClient()->request('PUT', '/dynamic/faq/1', ['headers' => ['Accept' => 'application/ld+json'], 'json' => ['question' => 'Q?', 'answer' => 'A.']]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['@id' => '/dynamic/faq/1', 'question' => 'Q?', 'answer' => 'A.']);
    }

    public function testPostWithoutOptionalProperty(): void
    {
        self::createClient()->request('POST', '/dynamic/faq', ['headers' => ['Accept' => 'application/ld+json'], 'json' => ['question' => 'Q?']]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['question' => 'Q?']);
    }

    public function testPostMissingRequiredProperty(): void
    {
        self::createClient()->request('POST', '/dynamic/faq', ['headers' => ['Accept' => 'application/ld+json'], 'json' => ['answer' => 'Yes.']]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains(['violations' => [['propertyPath' => 'question']]]);
    }

    public function testPostInvalidDeclaredConstraint(): void
    {
        self::createClient()->request('POST', '/dynamic/faq', ['headers' => ['Accept' => 'application/ld+json'], 'json' => ['question' => 'Q?', 'answer' => str_repeat('a', 21)]]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains(['violations' => [['propertyPath' => 'answer']]]);
    }
}
