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

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\State\ParameterNotFound;
use ApiPlatform\State\Util\ParameterParserTrait;

/**
 * @internal
 */
trait SortFilterTrait
{
    use ParameterParserTrait;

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
