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

use ApiPlatform\Doctrine\Common\Filter\FilterDecoratorTrait;
use ApiPlatform\Doctrine\Common\Filter\FreeTextQueryFilterTrait;
use ApiPlatform\Doctrine\Common\Filter\LoggerAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\LoggerAwareTrait;
use ApiPlatform\Doctrine\Common\Filter\ManagerRegistryAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\ManagerRegistryAwareTrait;
use ApiPlatform\Doctrine\Orm\Util\QueryBuilderHelper;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\QueryBuilder;

final class FreeTextQueryFilter implements FilterInterface, ManagerRegistryAwareInterface, LoggerAwareInterface
{
    use BackwardCompatibleFilterDescriptionTrait;
    use FilterDecoratorTrait;
    use FreeTextQueryFilterTrait;
    use LoggerAwareTrait;
    use ManagerRegistryAwareTrait;

    /**
     * @param FilterInterface|array<string, FilterInterface> $filter     a filter applied to every property,
     *                                                                   or a map of `property => filter` to use a
     *                                                                   dedicated filter per property
     * @param list<string>|null                              $properties an array of properties, defaults to
     *                                                                   the map keys when `$filter` is a map,
     *                                                                   otherwise to `parameter->getProperties()`
     */
    public function __construct(private readonly FilterInterface|array $filter, private readonly ?array $properties = null)
    {
    }

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $qb = clone $queryBuilder;
        $qb->resetDQLPart('where');
        $qb->setParameters(new ArrayCollection());

        foreach ($this->getPropertyFilters($this->filter, $context['parameter']) as [$filter, $subParameter]) {
            $filter->apply(
                $qb,
                $queryNameGenerator,
                $resourceClass,
                $operation,
                ['parameter' => $subParameter] + $context
            );
        }

        if (null === $where = $qb->getDQLPart('where')) {
            return;
        }

        $queryBuilder->andWhere($where);

        foreach ($qb->getDQLPart('join') as $joins) {
            foreach ($joins as $join) {
                $joinString = $join->getJoin();
                if (str_contains($joinString, '.')) {
                    [$parentAlias, $association] = explode('.', $joinString, 2);
                    QueryBuilderHelper::addJoinOnce(
                        $queryBuilder,
                        $queryNameGenerator,
                        $parentAlias,
                        $association,
                        $join->getJoinType(),
                        $join->getConditionType(),
                        $join->getCondition(),
                        null,
                        $join->getAlias()
                    );
                }
            }
        }

        $parameters = $queryBuilder->getParameters();

        foreach ($qb->getParameters() as $p) {
            $parameters->add($p);
        }

        $queryBuilder->setParameters($parameters);
    }
}
