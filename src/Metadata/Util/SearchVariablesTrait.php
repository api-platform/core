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

namespace ApiPlatform\Metadata\Util;

use ApiPlatform\Metadata\FilterInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameters;
use ApiPlatform\Metadata\QueryParameterInterface;

/**
 * @internal
 */
trait SearchVariablesTrait
{
    /**
     * @param FilterInterface[] $filters
     *
     * @return list<array{variable: string, property: ?string, required: bool}>
     */
    private function getSearchVariables(?Operation $operation = null, ?string $resourceClass = null, ?array $filters = [], ?Parameters $parameters = null, ?callable $getFilter = null): array
    {
        $variables = [];

        if ($filters) {
            foreach ($filters as $filter) {
                foreach ($filter->getDescription($resourceClass) as $variable => $data) {
                    $variables[] = ['variable' => $variable, 'property' => $data['property'] ?? null, 'required' => $data['required'] ?? false];
                }
            }
        }

        foreach ($parameters ?? $operation?->getParameters() ?? [] as $key => $parameter) {
            if (!$parameter instanceof QueryParameterInterface || false === $parameter->getHydra()) {
                continue;
            }

            if ($getFilter && ($filterId = $parameter->getFilter()) && \is_string($filterId) && ($filter = $getFilter($filterId))) {
                $filterDescription = $filter->getDescription($resourceClass);

                foreach ($filterDescription as $variable => $description) {
                    // This is a practice induced by PHP and is not necessary when implementing URI
                    if (str_ends_with((string) $variable, '[]')) {
                        continue;
                    }

                    if (!($descriptionProperty = $description['property'] ?? null)) {
                        continue;
                    }

                    if (($prop = $parameter->getProperty()) && $descriptionProperty !== $prop) {
                        continue;
                    }

                    $variableName = $variable;

                    if ($prop && str_starts_with($variable, $prop)) {
                        $variableName = substr_replace($variable, $key, 0, \strlen($prop));
                    }

                    $variables[] = [
                        'variable' => $variableName,
                        'property' => $descriptionProperty,
                        'required' => $parameter->getRequired() ?? $description['required'] ?? false,
                    ];
                }

                if ($filterDescription) {
                    continue;
                }
            }

            if (!($property = $parameter->getProperty())) {
                continue;
            }

            $variables[] = ['variable' => $key, 'property' => $property, 'required' => $parameter->getRequired() ?? false];
        }

        return $variables;
    }
}
