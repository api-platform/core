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

namespace ApiPlatform\Doctrine\Orm\Filter;

use ApiPlatform\Doctrine\Common\Filter\ComparisonFilterTrait;
use ApiPlatform\Doctrine\Common\Filter\FilterDecoratorTrait;
use ApiPlatform\Doctrine\Common\Filter\LoggerAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\LoggerAwareTrait;
use ApiPlatform\Doctrine\Common\Filter\ManagerRegistryAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\ManagerRegistryAwareTrait;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\JsonSchemaFilterInterface;
use ApiPlatform\Metadata\OpenApiParameterFilterInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;

/**
 * Decorates an equality filter (ExactFilter, UuidFilter) to add comparison operators (gt, gte, lt, lte).
 */
final class ComparisonFilter implements FilterInterface, OpenApiParameterFilterInterface, JsonSchemaFilterInterface, ManagerRegistryAwareInterface, LoggerAwareInterface
{
    use BackwardCompatibleFilterDescriptionTrait;
    use ComparisonFilterTrait;
    use FilterDecoratorTrait;
    use LoggerAwareTrait;
    use ManagerRegistryAwareTrait;

    private const OPERATORS = [
        'gt' => '>',
        'gte' => '>=',
        'lt' => '<',
        'lte' => '<=',
        'ne' => '!=',
    ];

    public const ALLOWED_DQL_OPERATORS = ['=', '>', '>=', '<', '<=', '!=', '<>'];

    /**
     * Friendly range syntax: `?price[between]=10..100`. Translates to a single BETWEEN clause
     * (or `=` when both bounds are equal), letting the SQL optimizer treat it as a bounded range.
     */
    public const OPERATOR_BETWEEN = 'between';

    public function __construct(private readonly FilterInterface $filter)
    {
    }

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->passDependenciesTo($this->filter);

        $parameter = $context['parameter'];

        foreach ($this->getComparisonValues($parameter) as $operator => $value) {
            $this->filter->apply(
                $queryBuilder,
                $queryNameGenerator,
                $resourceClass,
                $operation,
                ['operator' => self::OPERATORS[$operator] ?? $operator, 'parameter' => $parameter->withValue($value)] + $context
            );
        }
    }
}
