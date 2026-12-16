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

namespace ApiPlatform\JsonApi\Filter;

use ApiPlatform\Metadata\HeaderParameterInterface;
use ApiPlatform\Metadata\JsonSchemaFilterInterface;
use ApiPlatform\Metadata\OpenApiParameterFilterInterface;
use ApiPlatform\Metadata\Parameter as MetadataParameter;
use ApiPlatform\Metadata\ParameterProviderFilterInterface;
use ApiPlatform\Metadata\PropertiesAwareInterface;
use ApiPlatform\OpenApi\Model\Parameter;

final class SparseFieldset implements OpenApiParameterFilterInterface, JsonSchemaFilterInterface, ParameterProviderFilterInterface, PropertiesAwareInterface
{
    public function getSchema(MetadataParameter $parameter): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => [
                'type' => 'string',
            ],
        ];
    }

    public function getOpenApiParameters(MetadataParameter $parameter): Parameter
    {
        $k = $parameter->getKey() ?? '';
        $in = $parameter instanceof HeaderParameterInterface ? 'header' : 'query';

        return new Parameter(
            name: $k,
            in: $in,
            description: $parameter->getDescription() ?? 'Allows you to reduce the response to contain only the properties you need, grouped by resource type as a comma-separated list of field names. Example: '.\sprintf(
                '%1$s[{resourceType}]={propertyName},{anotherPropertyName}',
                $k
            ),
            required: $parameter->getRequired() ?? false,
            style: 'query' === $in ? 'deepObject' : null,
            explode: 'query' === $in ? true : null,
        );
    }

    public static function getParameterProvider(): string
    {
        return SparseFieldsetParameterProvider::class;
    }
}
