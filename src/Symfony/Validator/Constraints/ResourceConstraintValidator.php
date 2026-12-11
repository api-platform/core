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

namespace ApiPlatform\Symfony\Validator\Constraints;

use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceAwareInterface;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * @experimental
 */
final class ResourceConstraintValidator extends ConstraintValidator
{
    public function __construct(
        private readonly PropertyNameCollectionFactoryInterface $propertyNameCollectionFactory,
        private readonly PropertyMetadataFactoryInterface $propertyMetadataFactory,
        private readonly PropertyAccessorInterface $propertyAccessor,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$value instanceof ResourceAwareInterface) {
            return;
        }

        /** @var class-string $resource */
        $resource = $value->getResource();
        if (class_exists($resource) || interface_exists($resource)) {
            return;
        }

        foreach ($this->propertyNameCollectionFactory->create($resource) as $name) {
            $propertyMetadata = $this->propertyMetadataFactory->create($resource, $name);
            $constraints = [];
            if ($propertyMetadata->isRequired()) {
                $constraints[] = new NotNull();
            }

            foreach ($propertyMetadata->getConstraints() ?? [] as $propertyConstraint) {
                $constraints[] = $propertyConstraint;
            }

            if (!$constraints) {
                continue;
            }

            $this->context->getValidator()->inContext($this->context)->atPath($name)->validate($this->propertyAccessor->getValue($value, $name), $constraints, $this->context->getGroup());
        }
    }
}
