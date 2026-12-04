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

use ApiPlatform\Metadata\Parameter;
use ApiPlatform\OpenApi\Model\Parameter as OpenApiParameter;

/**
 * The code shared by the ORM and ODM sort filters.
 *
 * @internal
 */
trait SortFilterTrait
{
    use OpenApiFilterTrait {
        getOpenApiParameters as private getOpenApiFilterParameters;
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

    /**
     * Gets the sort direction (ASC or DESC) of the parameter, null if its value is not one.
     */
    private function getSortDirection(Parameter $parameter): ?string
    {
        $value = $parameter->getValue(null);
        if (!\is_string($value)) {
            return null;
        }

        $direction = strtoupper($value);

        return \in_array($direction, ['ASC', 'DESC'], true) ? $direction : null;
    }
}
