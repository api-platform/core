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

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Parameter;

/**
 * @internal
 */
trait ParameterPropertyTrait
{
    /**
     * Gets the property filtered by the parameter.
     *
     * @throws InvalidArgumentException when the parameter has no property
     */
    private function getParameterProperty(Parameter $parameter): string
    {
        if (null === $property = $parameter->getProperty()) {
            throw new InvalidArgumentException(\sprintf('The filter parameter with key "%s" must specify a property. Please provide the property explicitly.', $parameter->getKey()));
        }

        return $property;
    }
}
