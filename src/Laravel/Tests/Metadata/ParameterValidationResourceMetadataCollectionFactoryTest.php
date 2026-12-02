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

namespace ApiPlatform\Laravel\Tests\Metadata;

use ApiPlatform\Laravel\Metadata\ParameterValidationResourceMetadataCollectionFactory;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use PHPUnit\Framework\TestCase;

final class ParameterValidationResourceMetadataCollectionFactoryTest extends TestCase
{
    public function testAddsRulesFromSchema(): void
    {
        $decorated = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $decorated->method('create')->willReturn(new ResourceMetadataCollection(\stdClass::class, [
            new ApiResource(
                operations: [
                    'get_collection' => new GetCollection(parameters: [
                        'page' => new QueryParameter(key: 'page', schema: ['minimum' => 1]),
                        'name' => new QueryParameter(key: 'name', schema: ['minLength' => 2, 'maxLength' => 10], required: true),
                        'search' => new QueryParameter(key: 'search'),
                    ]),
                ],
                graphQlOperations: [
                    'collection_query' => new QueryCollection(parameters: [
                        'page' => new QueryParameter(key: 'page', schema: ['maximum' => 30]),
                    ]),
                ],
            ),
        ]));

        $resourceMetadataCollection = (new ParameterValidationResourceMetadataCollectionFactory($decorated))->create(\stdClass::class);

        $parameters = $resourceMetadataCollection->getOperation('get_collection')->getParameters();
        $this->assertNotNull($parameters);
        $this->assertSame('gte:1', $parameters->get('page')?->getConstraints());
        $this->assertSame(['required', 'between:2,10'], $parameters->get('name')?->getConstraints());
        $this->assertNull($parameters->get('search')?->getConstraints());

        $graphQlParameters = $resourceMetadataCollection->getOperation('collection_query')->getParameters();
        $this->assertNotNull($graphQlParameters);
        $this->assertSame('lte:30', $graphQlParameters->get('page')?->getConstraints());
    }

    public function testAddsNestedRulesFromClosedObjectSchema(): void
    {
        $decorated = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $decorated->method('create')->willReturn(new ResourceMetadataCollection(\stdClass::class, [
            new ApiResource(
                operations: [
                    'get_collection' => new GetCollection(parameters: [
                        'date' => new QueryParameter(key: 'date', schema: ['type' => 'object', 'properties' => ['gt' => ['type' => 'string'], 'lt' => ['type' => 'string']], 'additionalProperties' => false]),
                        'range' => new QueryParameter(key: 'range', schema: ['type' => 'object', 'properties' => ['gt' => ['type' => 'string']]]),
                    ]),
                ],
            ),
        ]));

        $parameters = (new ParameterValidationResourceMetadataCollectionFactory($decorated))->create(\stdClass::class)->getOperation('get_collection')->getParameters();

        $this->assertNotNull($parameters);
        $this->assertSame(['array:gt,lt', 'gt' => 'string', 'lt' => 'string'], $parameters->get('date')?->getConstraints());
        $this->assertNull($parameters->get('range')?->getConstraints());
    }
}
