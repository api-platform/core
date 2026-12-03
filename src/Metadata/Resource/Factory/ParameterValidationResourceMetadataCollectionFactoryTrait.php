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

namespace ApiPlatform\Metadata\Resource\Factory;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\Metadata\Parameters;

/**
 * @internal
 *
 * This trait shares the common logic between the Symfony and Laravel parameter validation factories
 */
trait ParameterValidationResourceMetadataCollectionFactoryTrait
{
    abstract private function addSchemaValidation(Parameter $parameter): Parameter;

    private function addParametersValidation(ApiResource $resource): ApiResource
    {
        $operations = $resource->getOperations();

        foreach ($operations as $operationName => $operation) {
            $parameters = $operation->getParameters() ?? new Parameters();
            foreach ($operation->getParameters() ?? [] as $key => $parameter) {
                $parameters = $parameters->with($key, $this->addParameterValidation($parameter));
            }

            if (\count($parameters) > 0) {
                $operations->add($operationName, $operation->withParameters($parameters));
            }
        }

        $resource = $resource->withOperations($operations->sort());

        if (!$graphQlOperations = $resource->getGraphQlOperations()) {
            return $resource;
        }

        foreach ($graphQlOperations as $operationName => $operation) {
            $parameters = $operation->getParameters() ?? new Parameters();
            foreach ($operation->getParameters() ?? [] as $key => $parameter) {
                $parameters = $parameters->with($key, $this->addParameterValidation($parameter));
            }

            if (\count($parameters) > 0) {
                $graphQlOperations[$operationName] = $operation->withParameters($parameters);
            }
        }

        return $resource->withGraphQlOperations($graphQlOperations);
    }

    /**
     * Parameters that declare their own constraints keep them.
     */
    private function addParameterValidation(Parameter $parameter): Parameter
    {
        return null === $parameter->getConstraints() ? $this->addSchemaValidation($parameter) : $parameter;
    }

    /**
     * @param array<mixed> $constraints
     */
    private function withConstraints(Parameter $parameter, array $constraints): Parameter
    {
        if (!$constraints) {
            return $parameter;
        }

        return $parameter->withConstraints(1 === \count($constraints) ? $constraints[0] : $constraints);
    }
}
