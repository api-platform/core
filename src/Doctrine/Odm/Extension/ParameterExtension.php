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

namespace ApiPlatform\Doctrine\Odm\Extension;

use ApiPlatform\Doctrine\Common\Filter\PropertyAwareFilterInterface;
use ApiPlatform\Doctrine\Common\ParameterExtensionTrait;
use ApiPlatform\Doctrine\Odm\Filter\FilterInterface; // Explicitly import PropertyAwareFilterInterface
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ParameterNotFound;
use ApiPlatform\State\Util\RequestParser;
use Doctrine\Bundle\MongoDBBundle\ManagerRegistry;
use Doctrine\ODM\MongoDB\Aggregation\Builder;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

/**
 * Reads operation parameters and execute its filter.
 *
 * @author Antoine Bluchet <soyuka@gmail.com>
 */
final class ParameterExtension implements AggregationCollectionExtensionInterface, AggregationItemExtensionInterface
{
    use ParameterExtensionTrait;

    public function __construct(
        ContainerInterface $filterLocator,
        ?ManagerRegistry $managerRegistry = null,
        ?LoggerInterface $logger = null,
        ?NameConverterInterface $nameConverter = null,
    ) {
        $this->filterLocator = $filterLocator;
        $this->managerRegistry = $managerRegistry;
        $this->logger = $logger;
        $this->nameConverter = $nameConverter;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function applyFilter(Builder $aggregationBuilder, ?string $resourceClass = null, ?Operation $operation = null, array &$context = []): void
    {
        foreach ($this->getParametersInRequestOrder($operation, $context) as $parameter) {
            if (null === ($v = $parameter->getValue()) || $v instanceof ParameterNotFound) {
                continue;
            }

            $values = $this->extractParameterValue($parameter, $v);
            if (null === ($filterId = $parameter->getFilter())) {
                continue;
            }

            $filter = match (true) {
                $filterId instanceof FilterInterface => $filterId,
                \is_string($filterId) && $this->filterLocator->has($filterId) => $this->filterLocator->get($filterId),
                default => null,
            };

            if (!$filter instanceof FilterInterface) {
                continue;
            }

            $this->configureFilter($filter, $parameter);

            $previousFilters = $context['filters'] ?? null;
            $context['filters'] = $values;
            $context['parameter'] = $parameter;

            $filter->apply($aggregationBuilder, $resourceClass, $operation, $context);

            unset($context['parameter']);
            if (null !== $previousFilters) {
                $context['filters'] = $previousFilters;
            } else {
                unset($context['filters']);
            }
        }

        if (isset($context['match'])) {
            $aggregationBuilder->match()->addAnd($context['match']);
        }
    }

    private function getParametersInRequestOrder(?Operation $operation, array $context): iterable
    {
        $parameters = $operation?->getParameters();
        if (null === $parameters) {
            return [];
        }

        $request = $context['request'] ?? null;
        $queryString = $request instanceof Request ? RequestParser::getQueryString($request) : null;
        if (null === $queryString) {
            return $parameters;
        }

        $positions = [];
        foreach (explode('&', $queryString) as $i => $pair) {
            $positions[urldecode(explode('=', $pair, 2)[0])] ??= $i;
        }

        $requested = [];
        $others = [];
        foreach ($parameters as $parameter) {
            $position = $positions[$parameter->getKey()] ?? null;
            if (null === $position) {
                $others[] = $parameter;
                continue;
            }

            $requested[$position][] = $parameter;
        }

        ksort($requested);

        $ordered = [];
        foreach ($requested as $group) {
            foreach ($group as $parameter) {
                $ordered[] = $parameter;
            }
        }

        foreach ($others as $parameter) {
            $ordered[] = $parameter;
        }

        return $ordered;
    }

    /**
     * {@inheritdoc}
     */
    public function applyToCollection(Builder $aggregationBuilder, string $resourceClass, ?Operation $operation = null, array &$context = []): void
    {
        $this->applyFilter($aggregationBuilder, $resourceClass, $operation, $context);
    }

    /**
     * {@inheritdoc}
     */
    public function applyToItem(Builder $aggregationBuilder, string $resourceClass, array $identifiers, ?Operation $operation = null, array &$context = []): void
    {
        $this->applyFilter($aggregationBuilder, $resourceClass, $operation, $context);
    }
}
