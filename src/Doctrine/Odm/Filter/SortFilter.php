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

namespace ApiPlatform\Doctrine\Odm\Filter;

use ApiPlatform\Doctrine\Common\Filter\OpenApiFilterTrait;
use ApiPlatform\Doctrine\Common\Filter\OrderFilterInterface;
use ApiPlatform\Doctrine\Odm\NestedPropertyHelperTrait;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\JsonSchemaFilterInterface;
use ApiPlatform\Metadata\OpenApiParameterFilterInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\Metadata\SortFilterInterface;
use ApiPlatform\OpenApi\Model\Parameter as OpenApiParameter;
use ApiPlatform\State\ParameterNotFound;
use ApiPlatform\State\Util\ParameterParserTrait;
use Doctrine\ODM\MongoDB\Aggregation\Builder;

/**
 * Parameter-based order filter for sorting a collection by a property.
 *
 * Unlike {@see OrderFilter}, this filter does not extend AbstractFilter and is designed
 * exclusively for use with Parameters (QueryParameter).
 *
 * Usage: `new QueryParameter(filter: new SortFilter(), property: 'department.name')`.
 *
 * @author Antoine Bluchet <soyuka@gmail.com>
 */
final class SortFilter implements FilterInterface, JsonSchemaFilterInterface, OpenApiParameterFilterInterface, SortFilterInterface
{
    use BackwardCompatibleFilterDescriptionTrait;
    use NestedPropertyHelperTrait;
    use OpenApiFilterTrait {
        getOpenApiParameters as private getOpenApiFilterParameters;
    }
    use ParameterParserTrait;

    public function __construct(
        private readonly ?string $nullsComparison = null,
    ) {
    }

    public function apply(Builder $aggregationBuilder, string $resourceClass, ?Operation $operation = null, array &$context = []): void
    {
        $parameter = $context['parameter'] ?? null;
        if (null === $parameter) {
            return;
        }

        foreach ($this->getSortParameters($parameter, $operation, $context) as $sortParameter) {
            $filter = $sortParameter->getFilter();
            ($filter instanceof self ? $filter : $this)->addSort($aggregationBuilder, $sortParameter, $context);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function addSort(Builder $aggregationBuilder, Parameter $parameter, array &$context): void
    {
        $value = $parameter->getValue(null);
        if (!\is_string($value)) {
            return;
        }

        $direction = strtoupper($value);
        if (!\in_array($direction, ['ASC', 'DESC'], true)) {
            return;
        }

        if (null === $parameter->getProperty()) {
            throw new InvalidArgumentException(\sprintf('The filter parameter with key "%s" must specify a property. Please provide the property explicitly.', $parameter->getKey()));
        }

        $property = $parameter->getProperty();
        $matchField = $this->addNestedParameterLookups($property, $aggregationBuilder, $parameter, true, $context);

        $mongoDirection = 'ASC' === $direction ? 1 : -1;

        if (null !== $nullsComparison = $this->nullsComparison) {
            $nullsDirection = OrderFilterInterface::NULLS_DIRECTION_MAP[$nullsComparison][$direction] ?? null;
            if (null !== $nullsDirection) {
                $nullRankField = \sprintf('_null_rank_%s', str_replace('.', '_', $matchField));
                $mongoNullsDirection = 'ASC' === $nullsDirection ? 1 : -1;

                $aggregationBuilder->addFields()
                    ->field($nullRankField)
                    ->cond(
                        $aggregationBuilder->expr()->eq('$'.$matchField, null),
                        0,
                        1
                    );

                $context['mongodb_odm_sort_fields'] = ($context['mongodb_odm_sort_fields'] ?? []) + [$nullRankField => $mongoNullsDirection];
            }
        }

        $aggregationBuilder->sort(
            $context['mongodb_odm_sort_fields'] = ($context['mongodb_odm_sort_fields'] ?? []) + [$matchField => $mongoDirection]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getSchema(Parameter $parameter): array
    {
        return ['type' => 'string', 'enum' => ['asc', 'desc', 'ASC', 'DESC']];
    }

    /**
     * A sort direction is a single value, so the array form is only documented when castToArray is enabled explicitly.
     */
    public function getOpenApiParameters(Parameter $parameter): OpenApiParameter|array|null
    {
        return $this->getOpenApiFilterParameters($parameter->withCastToArray($parameter->getCastToArray() ?? false));
    }

    private function getSortParameters(Parameter $parameter, ?Operation $operation, array $context): array
    {
        if (!preg_match('/^([^\[\]]+)\[([^\[\]]+)\]$/', $parameter->getKey() ?? '', $matches)) {
            return [$parameter];
        }

        $filter = $parameter->getFilter();
        $filterClass = \is_object($filter) ? $filter::class : $filter;

        $parameters = [];
        foreach ($operation?->getParameters() ?? [] as $other) {
            $value = $other->getValue();
            $otherFilter = $other->getFilter();
            if (
                null === $value
                || $value instanceof ParameterNotFound
                || (\is_object($otherFilter) ? $otherFilter::class : $otherFilter) !== $filterClass
                || !preg_match('/^([^\[\]]+)\[([^\[\]]+)\]$/', $other->getKey() ?? '', $otherMatches)
                || $otherMatches[1] !== $matches[1]
            ) {
                continue;
            }

            $parameters[$otherMatches[2]] = $other;
        }

        if (!\in_array($parameter, $parameters, true)) {
            return [$parameter];
        }

        if (reset($parameters) !== $parameter) {
            return [];
        }

        $value = $this->getParameterValues($parameter, $context['request'] ?? null, $context)[$matches[1]] ?? null;
        $sortParameters = [];
        foreach (\is_array($value) && array_is_list($value) ? $value : [$value] as $item) {
            foreach (\is_array($item) ? $item : [] as $property => $_) {
                if (isset($parameters[$property])) {
                    $sortParameters[] = $parameters[$property];
                    unset($parameters[$property]);
                }
            }
        }

        return [...$sortParameters, ...array_values($parameters)];
    }
}
