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

use ApiPlatform\Metadata\OpenApiParameterFilterInterface;
use ApiPlatform\Metadata\Parameter;

/**
 * The code shared by the ORM and ODM chain filters.
 *
 * @internal
 */
trait ChainFilterTrait
{
    public function getOpenApiParameters(Parameter $parameter): array
    {
        $parameters = [];
        foreach ($this->filters as $filter) {
            if ($filter instanceof OpenApiParameterFilterInterface) {
                $parameters = [...$parameters, ...(array) $filter->getOpenApiParameters($parameter)];
            }
        }

        return $parameters;
    }
}
