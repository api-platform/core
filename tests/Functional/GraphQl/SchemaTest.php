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

namespace ApiPlatform\Tests\Functional\GraphQl;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\GraphQlFilteredResource;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\GraphQlFilteredResourceColor;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class SchemaTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [GraphQlFilteredResource::class, GraphQlFilteredResourceColor::class];
    }

    public function testSchemaIsKeptBetweenRequests(): void
    {
        $client = self::createClient();
        $client->getKernelBrowser()->disableReboot();
        $schemaBuilder = static::getContainer()->get('api_platform.graphql.schema_builder');

        $client->request('POST', '/graphql', ['json' => ['query' => '{ __type(name: "GraphQlFilteredResource") { name } }']]);
        $this->assertResponseIsSuccessful();
        $schema = $schemaBuilder->getSchema();

        $client->request('POST', '/graphql', ['json' => ['query' => '{ __type(name: "GraphQlFilteredResourceColor") { name } }']]);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals(['data' => ['__type' => ['name' => 'GraphQlFilteredResourceColor']]]);
        $this->assertSame($schema, $schemaBuilder->getSchema());
    }
}
