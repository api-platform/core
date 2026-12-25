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

namespace ApiPlatform\Tests\Functional\JsonApi;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi\NamedDefinitionResource;
use ApiPlatform\Tests\SetupClassResourcesTrait;

/**
 * The JSON:API schema is built from a JSON schema without serializer groups, it must not replace the JSON schema of the resource.
 */
final class NamedDefinitionOpenApiTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [NamedDefinitionResource::class];
    }

    public function testJsonDefinitionsHonorSerializerGroups(): void
    {
        $docs = self::createClient()->request('GET', '/docs', ['headers' => ['Accept' => 'application/vnd.openapi+json']])->toArray();
        $schemas = $docs['components']['schemas'];

        $content = $docs['paths']['/jsonapi_named_definitions/{id}']['get']['responses']['200']['content'];
        $this->assertSame('#/components/schemas/JsonApiNamedDefinition-Read', $content['application/json']['schema']['$ref']);
        $this->assertSame('#/components/schemas/JsonApiNamedDefinition.jsonapi-Read', $content['application/vnd.api+json']['schema']['$ref']);
        $this->assertSame(['id', 'name'], array_keys($schemas['JsonApiNamedDefinition-Read']['properties']));

        $content = $docs['paths']['/jsonapi_named_definitions']['post']['requestBody']['content'];
        $this->assertSame('#/components/schemas/JsonApiNamedDefinition-Write', $content['application/json']['schema']['$ref']);
        $this->assertSame(['name'], array_keys($schemas['JsonApiNamedDefinition-Write']['properties']));
    }
}
