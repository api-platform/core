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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\ArmChairShowroom;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\Cushion;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\CushionCover;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\CushionLayer;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\FurnitureShowroom;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\LayeredCushionShowroom;
use ApiPlatform\Tests\Fixtures\TestBundle\Model\Chair;
use ApiPlatform\Tests\Fixtures\TestBundle\Model\Fork;
use ApiPlatform\Tests\Fixtures\TestBundle\Model\Spoon;
use ApiPlatform\Tests\Fixtures\TestBundle\Model\Table;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class NotExposedTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [Chair::class, Table::class, Fork::class, Spoon::class, FurnitureShowroom::class, Cushion::class, ArmChairShowroom::class, CushionLayer::class, CushionCover::class, LayeredCushionShowroom::class];
    }

    public function testChairsCollectionIsExposedWithGenIdIris(): void
    {
        $response = self::createClient()->request('GET', '/chairs', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertResponseHeaderSame('Content-Type', 'application/ld+json');
        $data = $response->toArray();
        $this->assertSame('/contexts/Chair', $data['@context']);
        $this->assertSame('/chairs', $data['@id']);
        $this->assertSame('hydra:Collection', $data['@type']);
        $this->assertSame(2, $data['hydra:totalItems']);
        $this->assertCount(2, $data['hydra:member']);
        foreach ($data['hydra:member'] as $member) {
            $this->assertMatchesRegularExpression('#^/.well-known/genid/.+$#', $member['@id']);
            $this->assertSame('Chair', $member['@type']);
        }
    }

    public function testBlankNodeRelationIsEmbedded(): void
    {
        $response = self::createClient()->request('GET', '/furniture_showrooms/1', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertIsArray($data['chair']);
        $this->assertSame('Chair', $data['chair']['@type']);
        $this->assertSame('alice', $data['chair']['owner']);
        $this->assertArrayNotHasKey('@id', $data['chair']);
        $this->assertIsArray($data['chairs'][0]);
        $this->assertSame('bob', $data['chairs'][0]['owner']);
    }

    public function testBlankNodeRelationIsEmbeddedInHal(): void
    {
        $response = self::createClient()->request('GET', '/furniture_showrooms/1', [
            'headers' => ['Accept' => 'application/hal+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayNotHasKey('chair', $data['_links']);
        $this->assertSame('alice', $data['_embedded']['chair']['owner']);
        $this->assertArrayNotHasKey('_links', $data['_embedded']['chair']);
        $this->assertArrayNotHasKey('chairs', $data['_links']);
        $this->assertSame('bob', $data['_embedded']['chairs'][0]['owner']);
        $this->assertArrayNotHasKey('_links', $data['_embedded']['chairs'][0]);
    }

    public function testBlankNodeRelationWithoutReadableLinkIsEmbeddedInHal(): void
    {
        $response = self::createClient()->request('GET', '/furniture_showrooms/1', [
            'headers' => ['Accept' => 'application/hal+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayNotHasKey('unlinkedChair', $data['_links']);
        $this->assertSame('ivan', $data['_embedded']['unlinkedChair']['owner']);
        $this->assertArrayNotHasKey('_links', $data['_embedded']['unlinkedChair']);
    }

    public function testGenIdFalseRelationKeepsItsSelfLinkInHal(): void
    {
        $response = self::createClient()->request('GET', '/furniture_showrooms/1', [
            'headers' => ['Accept' => 'application/hal+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame('/tables/t3', $response->toArray()['_embedded']['featuredTable']['_links']['self']['href']);
    }

    public function testBlankNodeRelationDoesNotEmbedItsOwnRelations(): void
    {
        $response = self::createClient()->request('GET', '/furniture_showrooms/1', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $cushion = $response->toArray()['cushion'];
        $this->assertArrayNotHasKey('@id', $cushion);
        $this->assertSame('/tables/t1', $cushion['table']);
        $this->assertSame('/tables/t2', $cushion['displayTable']['@id']);
    }

    public function testBlankNodeRelationIsInlinedInJsonApi(): void
    {
        $response = self::createClient()->request('GET', '/furniture_showrooms/1', [
            'headers' => ['Accept' => 'application/vnd.api+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayNotHasKey('chair', $data['data']['relationships'] ?? []);
        $this->assertSame('alice', $data['data']['attributes']['chair']['owner']);
        $this->assertArrayNotHasKey('chairs', $data['data']['relationships'] ?? []);
        $this->assertSame('bob', $data['data']['attributes']['chairs'][0]['owner']);
    }

    public function testRelationTypedAsABlankNodeSubclassIsEmbedded(): void
    {
        $client = self::createClient();
        $jsonLd = $client->request('GET', '/arm_chair_showrooms/1', ['headers' => ['Accept' => 'application/ld+json']])->toArray();
        $jsonApi = $client->request('GET', '/arm_chair_showrooms/1', ['headers' => ['Accept' => 'application/vnd.api+json']])->toArray();
        $hal = $client->request('GET', '/arm_chair_showrooms/1', ['headers' => ['Accept' => 'application/hal+json']])->toArray();

        $this->assertSame('judy', $jsonLd['armChair']['owner']);
        $this->assertArrayNotHasKey('@id', $jsonLd['armChair']);
        $this->assertArrayNotHasKey('armChair', $jsonApi['data']['relationships'] ?? []);
        $this->assertSame('judy', $jsonApi['data']['attributes']['armChair']['owner']);
        $this->assertArrayNotHasKey('armChair', $hal['_links']);
        $this->assertSame('judy', $hal['_embedded']['armChair']['owner']);
    }

    public function testBlankNodeCycleDoesNotCacheUndecoratedMetadata(): void
    {
        self::bootKernel();
        self::getContainer()->get('api_platform.cache.metadata.property')->clear();
        self::getContainer()->get('api_platform.cache.metadata.resource_collection')->clear();
        self::ensureKernelShutdown();
        self::bootKernel();
        $propertyMetadataFactory = self::getContainer()->get('api_platform.metadata.property.metadata_factory');

        $propertyMetadataFactory->create(LayeredCushionShowroom::class, 'cushion');

        $this->assertFalse($propertyMetadataFactory->create(CushionCover::class, 'layer')->getGenId());
        $this->assertFalse($propertyMetadataFactory->create(CushionLayer::class, 'cover')->getGenId());
    }

    public function testBlankNodeRelationKeepsItsRelationsInJsonApi(): void
    {
        $response = self::createClient()->request('GET', '/furniture_showrooms/1', [
            'headers' => ['Accept' => 'application/vnd.api+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $cushion = $response->toArray()['data']['attributes']['cushion'];
        $this->assertSame('velvet', $cushion['fabric']);
        $this->assertSame('/tables/t1', $cushion['table']);
        $this->assertSame('frank', $cushion['displayTable']['owner']);
    }

    public function testBlankNodeRelationRejectsIri(): void
    {
        self::createClient()->request('POST', '/furniture_showrooms', [
            'headers' => ['Accept' => 'application/ld+json', 'Content-Type' => 'application/ld+json'],
            'json' => ['id' => 2, 'chair' => '/.well-known/genid/abc', 'chairs' => []],
        ]);

        $this->assertResponseStatusCodeSame(400);
        $this->assertJsonContains(['detail' => 'Invalid IRI "/.well-known/genid/abc".']);
    }

    public function testBlankNodeRelationRejectsAnEmbeddedObjectWithAnIri(): void
    {
        self::createClient()->request('POST', '/furniture_showrooms', [
            'headers' => ['Accept' => 'application/ld+json', 'Content-Type' => 'application/ld+json'],
            'json' => ['id' => 2, 'chair' => ['@id' => '/.well-known/genid/abc', 'owner' => 'dan'], 'chairs' => []],
        ]);

        $this->assertResponseStatusCodeSame(400);
        $this->assertJsonContains(['detail' => 'No resource associated to "/.well-known/genid/abc".']);
    }

    public function testBlankNodeRelationIsDenormalizedFromJsonApiAttributes(): void
    {
        $response = self::createClient()->request('POST', '/furniture_showrooms', [
            'headers' => ['Accept' => 'application/vnd.api+json', 'Content-Type' => 'application/vnd.api+json'],
            'json' => ['data' => ['type' => 'FurnitureShowroom', 'attributes' => ['chair' => ['id' => 'c9', 'owner' => 'dan'], 'chairs' => [['id' => 'c10', 'owner' => 'eve']]]]],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $attributes = $response->toArray()['data']['attributes'];
        $this->assertSame('dan', $attributes['chair']['owner']);
        $this->assertSame('eve', $attributes['chairs'][0]['owner']);
    }

    public function testBlankNodeRelationIsDenormalizedFromJson(): void
    {
        $response = self::createClient()->request('POST', '/furniture_showrooms', [
            'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
            'json' => ['chair' => ['id' => 'c9', 'owner' => 'dan'], 'chairs' => []],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('dan', $response->toArray()['chair']['owner']);
    }

    public function testBlankNodeRelationIsDenormalizedFromAnEmbeddedObject(): void
    {
        $response = self::createClient()->request('POST', '/furniture_showrooms', [
            'headers' => ['Accept' => 'application/ld+json', 'Content-Type' => 'application/ld+json'],
            'json' => ['id' => 2, 'chair' => ['id' => 'c9', 'owner' => 'dan'], 'chairs' => []],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('dan', $response->toArray()['chair']['owner']);
    }

    public function testBlankNodeRelationIsASubschemaInOpenApi(): void
    {
        $data = self::createClient()->request('GET', '/docs.jsonopenapi', ['headers' => ['Accept' => 'application/vnd.openapi+json']])->toArray();

        $properties = $data['components']['schemas']['FurnitureShowroom']['properties'];
        $this->assertArrayNotHasKey('format', $properties['chair']);
        $this->assertArrayHasKey('$ref', $properties['chair']);
        $this->assertSame('array', $properties['chairs']['type']);
        $this->assertArrayHasKey('$ref', $properties['chairs']['items']);
        $this->assertArrayNotHasKey('format', $properties['chairs']['items']);

        $input = $data['paths']['/furniture_showrooms']['post']['requestBody']['content']['application/ld+json']['schema']['$ref'];
        $inputChair = $data['components']['schemas'][substr($input, \strlen('#/components/schemas/'))]['properties']['chair'];
        $this->assertArrayNotHasKey('format', $inputChair);
        $this->assertArrayHasKey('$ref', $inputChair);
    }

    public function testBlankNodeRelationHonoursAnExplicitGenIdInOpenApi(): void
    {
        $data = self::createClient()->request('GET', '/docs.jsonopenapi', ['headers' => ['Accept' => 'application/vnd.openapi+json']])->toArray();

        $this->assertSame('#/components/schemas/Chair.jsonld', $data['components']['schemas']['FurnitureShowroom.jsonld']['allOf'][1]['properties']['labelledChair']['anyOf'][0]['$ref']);
    }

    public function testBlankNodeSchemaExtendsTheItemSchemaWithoutId(): void
    {
        $data = self::createClient()->request('GET', '/docs.jsonopenapi', ['headers' => ['Accept' => 'application/vnd.openapi+json']])->toArray();

        $this->assertSame('#/components/schemas/HydraItemBaseSchemaWithoutId', $data['components']['schemas']['Chair.jsonld_noid']['allOf'][0]['$ref']);
    }

    public function testBlankNodeSchemaDoesNotEmbedItsOwnRelations(): void
    {
        $data = self::createClient()->request('GET', '/docs.jsonopenapi', ['headers' => ['Accept' => 'application/vnd.openapi+json']])->toArray();

        $cushion = $data['components']['schemas']['Cushion.jsonld_noid']['allOf'][1]['properties'];
        $this->assertSame('iri-reference', $cushion['table']['format']);
        $this->assertSame('#/components/schemas/Table.jsonld', $cushion['displayTable']['anyOf'][0]['$ref']);
    }

    public function testTablesCollectionExposesItemIris(): void
    {
        $response = self::createClient()->request('GET', '/tables', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertSame('/contexts/Table', $data['@context']);
        $this->assertSame(2, $data['hydra:totalItems']);
        foreach ($data['hydra:member'] as $member) {
            $this->assertMatchesRegularExpression('#^/tables/.+$#', $member['@id']);
            $this->assertSame('Table', $member['@type']);
        }
    }

    public static function forkUris(): iterable
    {
        yield ['/forks'];
        yield ['/fourchettes'];
    }

    #[DataProvider('forkUris')]
    public function testForkMultipleCollectionsExposed(string $uri): void
    {
        $response = self::createClient()->request('GET', $uri, [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertSame('/contexts/Fork', $data['@context']);
        $this->assertSame(2, $data['hydra:totalItems']);
        foreach ($data['hydra:member'] as $member) {
            $this->assertMatchesRegularExpression('#^/forks/.+$#', $member['@id']);
            $this->assertSame('Fork', $member['@type']);
        }
    }

    public static function spoonUris(): iterable
    {
        yield ['/spoons'];
        yield ['/cuillers'];
    }

    #[DataProvider('spoonUris')]
    public function testSpoonCollectionExposesCuillersAsItemIris(string $uri): void
    {
        $response = self::createClient()->request('GET', $uri, [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertSame('/contexts/Spoon', $data['@context']);
        $this->assertSame(2, $data['hydra:totalItems']);
        foreach ($data['hydra:member'] as $member) {
            $this->assertMatchesRegularExpression('#^/cuillers/.+$#', $member['@id']);
            $this->assertSame('Spoon', $member['@type']);
        }
    }

    public static function notExposedItemUris(): iterable
    {
        yield ['/tables/12345'];
        yield ['/forks/12345'];
    }

    #[DataProvider('notExposedItemUris')]
    public function testNotExposedItemReturns404(string $uri): void
    {
        self::createClient()->request('GET', $uri, [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(404);
        $this->assertJsonContains(['detail' => 'This route does not aim to be called.']);
    }

    public function testGenidNotExposedReturns404WithExplanation(): void
    {
        self::createClient()->request('GET', '/.well-known/genid/12345', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(404);
        $this->assertJsonContains([
            'detail' => 'This route is not exposed on purpose. It generates an IRI for a collection resource without identifier nor item operation.',
        ]);
    }

    public function testSpoonItemViaCuillersIsExposed(): void
    {
        self::createClient()->request('GET', '/cuillers/12345', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertResponseHeaderSame('Content-Type', 'application/ld+json');
        $this->assertJsonEquals([
            '@context' => '/contexts/Spoon',
            '@id' => '/cuillers/12345',
            '@type' => 'Spoon',
            'id' => '12345',
            'owner' => 'Vincent',
        ]);
    }
}
