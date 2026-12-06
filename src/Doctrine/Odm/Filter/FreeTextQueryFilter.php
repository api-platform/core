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

use ApiPlatform\Doctrine\Common\Filter\FilterDecoratorTrait;
use ApiPlatform\Doctrine\Common\Filter\FreeTextQueryFilterTrait;
use ApiPlatform\Doctrine\Common\Filter\LoggerAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\LoggerAwareTrait;
use ApiPlatform\Doctrine\Common\Filter\ManagerRegistryAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\ManagerRegistryAwareTrait;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use Doctrine\ODM\MongoDB\Aggregation\Builder;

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

    public function apply(Builder $aggregationBuilder, string $resourceClass, ?Operation $operation = null, array &$context = []): void
    {
        foreach ($this->getPropertyFilters($this->filter, $context['parameter']) as [$filter, $subParameter]) {
            $newContext = ['parameter' => $subParameter, 'match' => $context['match'] ?? $aggregationBuilder->match()->expr()] + $context;
            $filter->apply(
                $aggregationBuilder,
                $resourceClass,
                $operation,
                $newContext,
            );

            if (isset($newContext['match']) && [] !== $newContext['match']->getQuery()) {
                $context['match'] = $newContext['match'];
            }
        }
    }
}
