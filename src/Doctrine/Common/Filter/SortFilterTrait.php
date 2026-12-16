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

    /**
     * The sort parameters sharing a key, such as `order[name]` and `order[size]`, are applied by the first one in the order of the request.
     *
     * @param array<string, mixed> $context
     *
     * @return list<Parameter>
     */
    private function getSortParameters(Parameter $parameter, ?Operation $operation, array $context): array
    {
        if (!preg_match('/^([^\[\]]+)\[([^\[\]]+)\]$/', $parameter->getKey() ?? '', $matches)) {
            return [$parameter];
        }

        $parameters = [];
        foreach ($operation?->getParameters() ?? [] as $other) {
            $value = $other->getValue();
            if (
                null === $value
                || $value instanceof ParameterNotFound
                || $other->getFilter() !== $parameter->getFilter()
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
        $positions = [];
        foreach (\is_array($value) && array_is_list($value) ? $value : [$value] as $item) {
            foreach (\is_array($item) ? $item : [] as $property => $_) {
                $positions[$property] ??= \count($positions);
            }
        }

        uksort($parameters, static fn (int|string $a, int|string $b): int => ($positions[$a] ?? \PHP_INT_MAX) <=> ($positions[$b] ?? \PHP_INT_MAX));

        return array_values($parameters);
    }

    private function getSortDirection(Parameter $parameter): ?string
    {
        $value = $parameter->getValue(null);
        if (\is_array($value) && array_is_list($value)) {
            $value = end($value);
        }

        if (!\is_string($value)) {
            return null;
        }

        $direction = strtoupper($value);

        return \in_array($direction, ['ASC', 'DESC'], true) ? $direction : null;
    }
}
