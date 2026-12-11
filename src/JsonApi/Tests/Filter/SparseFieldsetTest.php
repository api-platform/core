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

namespace ApiPlatform\JsonApi\Tests\Filter;

use ApiPlatform\JsonApi\Filter\SparseFieldset;
use ApiPlatform\JsonApi\Filter\SparseFieldsetParameterProvider;
use ApiPlatform\Metadata\HeaderParameter;
use ApiPlatform\Metadata\QueryParameter;
use PHPUnit\Framework\TestCase;

final class SparseFieldsetTest extends TestCase
{
    public function testGetSchemaReturnsObjectWithStringValues(): void
    {
        $filter = new SparseFieldset();
        $parameter = new QueryParameter(key: 'fields');

        $this->assertSame(
            [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            $filter->getSchema($parameter)
        );
    }

    public function testGetOpenApiParametersForQueryParameterUsesDeepObjectStyle(): void
    {
        $filter = new SparseFieldset();
        $parameter = new QueryParameter(key: 'fields');

        $openApiParameter = $filter->getOpenApiParameters($parameter);

        $this->assertSame('fields', $openApiParameter->getName());
        $this->assertSame('query', $openApiParameter->getIn());
        $this->assertFalse($openApiParameter->getRequired());
        $this->assertSame('deepObject', $openApiParameter->getStyle());
        $this->assertTrue($openApiParameter->getExplode());
        $this->assertSame([], $openApiParameter->getSchema());
        $this->assertStringContainsString('fields[{resourceType}]={propertyName},{anotherPropertyName}', $openApiParameter->getDescription());
        $this->assertStringNotContainsString('fields[]', $openApiParameter->getDescription());
    }

    public function testGetOpenApiParametersPreservesCustomDescriptionAndRequired(): void
    {
        $filter = new SparseFieldset();
        $parameter = new QueryParameter(key: 'fields', description: 'Custom fieldset description', required: true);

        $openApiParameter = $filter->getOpenApiParameters($parameter);

        $this->assertSame('Custom fieldset description', $openApiParameter->getDescription());
        $this->assertTrue($openApiParameter->getRequired());
        $this->assertSame('deepObject', $openApiParameter->getStyle());
        $this->assertTrue($openApiParameter->getExplode());
    }

    public function testGetOpenApiParametersForHeaderParameterDoesNotUseDeepObject(): void
    {
        $filter = new SparseFieldset();
        $parameter = new HeaderParameter(key: 'X-Fields');

        $openApiParameter = $filter->getOpenApiParameters($parameter);

        $this->assertSame('X-Fields', $openApiParameter->getName());
        $this->assertSame('header', $openApiParameter->getIn());
        $this->assertFalse($openApiParameter->getRequired());
        $this->assertSame('simple', $openApiParameter->getStyle());
        $this->assertFalse($openApiParameter->getExplode());
        $this->assertSame([], $openApiParameter->getSchema());
        $this->assertStringContainsString('X-Fields[{resourceType}]={propertyName},{anotherPropertyName}', $openApiParameter->getDescription());
    }

    public function testGetOpenApiParametersHandlesNullKey(): void
    {
        $filter = new SparseFieldset();
        $parameter = new QueryParameter();

        $openApiParameter = $filter->getOpenApiParameters($parameter);

        $this->assertSame('', $openApiParameter->getName());
        $this->assertSame('query', $openApiParameter->getIn());
        $this->assertSame('deepObject', $openApiParameter->getStyle());
        $this->assertTrue($openApiParameter->getExplode());
    }

    public function testGetParameterProvider(): void
    {
        $this->assertSame(SparseFieldsetParameterProvider::class, SparseFieldset::getParameterProvider());
    }
}
