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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi\SparseFieldsetNameConverted;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class SparseFieldsetOpenApiTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    public static function getResources(): array
    {
        return [SparseFieldsetNameConverted::class];
    }

    public function testSparseFieldsetOpenApiParameterUsesDeepObjectObjectSchema(): void
    {
        $response = self::createClient()->request('GET', '/docs', [
            'headers' => ['Accept' => 'application/vnd.openapi+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $json = $response->toArray();

        $parameters = $json['paths']['/sparse_fieldset_name_converted/{id}']['get']['parameters'];
        $fieldsParameters = array_values(array_filter(
            $parameters,
            static fn (array $parameter): bool => str_starts_with($parameter['name'], 'fields')
        ));

        $this->assertCount(1, $fieldsParameters);
        $fieldsParameter = $fieldsParameters[0];

        $this->assertSame('fields', $fieldsParameter['name']);
        $this->assertSame('query', $fieldsParameter['in']);
        $this->assertSame('deepObject', $fieldsParameter['style']);
        $this->assertTrue($fieldsParameter['explode']);
        $this->assertSame(
            [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            $fieldsParameter['schema']
        );
        $this->assertStringContainsString('fields[{resourceType}]={propertyName},{anotherPropertyName}', $fieldsParameter['description']);
        $this->assertStringNotContainsString('fields[]', $fieldsParameter['description']);
    }

    public function testScalarFieldsQueryParameterIsIgnoredWithoutError(): void
    {
        $response = self::createClient()->request(
            'GET',
            '/sparse_fieldset_name_converted/1?fields=title',
            ['headers' => ['Accept' => 'application/vnd.api+json']],
        );

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['_id' => 1, 'title' => 'Title #1', 'name_converted' => 'Converted #1'],
            $response->toArray()['data']['attributes'],
        );
    }
}
