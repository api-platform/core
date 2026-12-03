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

namespace ApiPlatform\Doctrine\Common\Filter;

use ApiPlatform\Metadata\JsonSchemaFilterInterface;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Parameter as OpenApiParameter;

/**
 * The code shared by the ORM and ODM comparison filters.
 *
 * @internal
 */
trait ComparisonFilterTrait
{
    public function getOpenApiParameters(Parameter $parameter): array
    {
        $in = $parameter instanceof QueryParameter ? 'query' : 'header';
        $key = $parameter->getKey();
        $leafSchema = $this->filter instanceof JsonSchemaFilterInterface
            ? $this->filter->getSchema($parameter->withCastToArray(false))
            : ['type' => 'string'];

        return [
            new OpenApiParameter(name: "{$key}[gt]", in: $in, explode: false, schema: $leafSchema),
            new OpenApiParameter(name: "{$key}[gte]", in: $in, explode: false, schema: $leafSchema),
            new OpenApiParameter(name: "{$key}[lt]", in: $in, explode: false, schema: $leafSchema),
            new OpenApiParameter(name: "{$key}[lte]", in: $in, explode: false, schema: $leafSchema),
            new OpenApiParameter(name: "{$key}[ne]", in: $in, explode: false, schema: $leafSchema),
            new OpenApiParameter(name: "{$key}[between]", in: $in, explode: false, schema: ['type' => 'string']),
        ];
    }

    public function getSchema(Parameter $parameter): array
    {
        $innerSchema = ['type' => 'string'];
        if ($this->filter instanceof JsonSchemaFilterInterface) {
            $innerSchema = $this->filter->getSchema($parameter);
        }

        return [
            'type' => 'object',
            'properties' => [
                'gt' => $innerSchema,
                'gte' => $innerSchema,
                'lt' => $innerSchema,
                'lte' => $innerSchema,
                'ne' => $innerSchema,
                'between' => ['type' => 'string'],
            ],
        ];
    }

    /**
     * Yields the value of each operator to apply, the two bounds for `between`.
     *
     * @return iterable<string, mixed>
     */
    private function getComparisonValues(Parameter $parameter): iterable
    {
        $values = $parameter->getValue();

        if (!\is_array($values)) {
            return;
        }

        foreach ($values as $operator => $value) {
            if ('' === $value || null === $value) {
                continue;
            }

            if (self::OPERATOR_BETWEEN === $operator) {
                if (!\is_string($value)) {
                    continue;
                }

                $bounds = explode('..', $value, 2);
                if (2 !== \count($bounds) || !is_numeric($bounds[0]) || !is_numeric($bounds[1])) {
                    continue;
                }

                // coerce to int|float so the bound is bound as a number, not a string
                yield $operator => [$bounds[0] + 0, $bounds[1] + 0];

                continue;
            }

            if (isset(self::OPERATORS[$operator]) && (\is_string($value) || is_numeric($value) || $value instanceof \DateTimeInterface)) {
                yield $operator => $value;
            }
        }
    }
}
