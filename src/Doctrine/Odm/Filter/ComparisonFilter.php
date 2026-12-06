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

use ApiPlatform\Doctrine\Common\Filter\ComparisonFilterTrait;
use ApiPlatform\Doctrine\Common\Filter\FilterDecoratorTrait;
use ApiPlatform\Doctrine\Common\Filter\LoggerAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\LoggerAwareTrait;
use ApiPlatform\Doctrine\Common\Filter\ManagerRegistryAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\ManagerRegistryAwareTrait;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\JsonSchemaFilterInterface;
use ApiPlatform\Metadata\OpenApiParameterFilterInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameter;
use Doctrine\ODM\MongoDB\Aggregation\Builder;

/**
 * Decorates an equality filter (ExactFilter) to add comparison operators (gt, gte, lt, lte).
 */
final class ComparisonFilter implements FilterInterface, OpenApiParameterFilterInterface, JsonSchemaFilterInterface, ManagerRegistryAwareInterface, LoggerAwareInterface
{
    use BackwardCompatibleFilterDescriptionTrait;
    use ComparisonFilterTrait;
    use FilterDecoratorTrait;
    use LoggerAwareTrait;
    use ManagerRegistryAwareTrait;

    private const OPERATORS = [
        'gt' => 'gt',
        'gte' => 'gte',
        'lt' => 'lt',
        'lte' => 'lte',
        'ne' => 'notEqual',
    ];

    /**
     * Friendly range syntax: `?price[between]=10..100`. MongoDB has no BETWEEN keyword, so a range
     * is expressed as the native `gte`/`lte` pair on the field.
     */
    public const OPERATOR_BETWEEN = 'between';

    public function __construct(private readonly FilterInterface $filter)
    {
    }

    /**
     * @param-out array<string, mixed> $context
     */
    public function apply(Builder $aggregationBuilder, string $resourceClass, ?Operation $operation = null, array &$context = []): void
    {
        $this->passDependenciesTo($this->filter);

        $parameter = $context['parameter'];

        foreach ($this->getComparisonValues($parameter) as $operator => $value) {
            if (self::OPERATOR_BETWEEN === $operator) {
                // MongoDB range = native gte/lte pair
                $this->applyOperator($aggregationBuilder, $resourceClass, $operation, $context, $parameter, 'gte', $value[0]);
                $this->applyOperator($aggregationBuilder, $resourceClass, $operation, $context, $parameter, 'lte', $value[1]);

                continue;
            }

            $this->applyOperator($aggregationBuilder, $resourceClass, $operation, $context, $parameter, self::OPERATORS[$operator], $value);
        }
    }

    /**
     * @param array<string, mixed> $context
     *
     * @param-out array<string, mixed> $context
     */
    private function applyOperator(Builder $aggregationBuilder, string $resourceClass, ?Operation $operation, array &$context, Parameter $parameter, string $comparisonMethod, mixed $value): void
    {
        $subParameter = $parameter->withValue($value);
        $newContext = ['comparisonMethod' => $comparisonMethod, 'parameter' => $subParameter] + $context;
        $this->filter->apply($aggregationBuilder, $resourceClass, $operation, $newContext);
        if (isset($newContext['match'])) {
            $context['match'] = $newContext['match'];
        }
    }
}
