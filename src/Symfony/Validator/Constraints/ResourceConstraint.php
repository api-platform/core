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

use Symfony\Component\Validator\Constraint;

/**
 * Validates the properties declared by the metadata of a resource identified by a name instead of a PHP class.
 *
 * @experimental
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class ResourceConstraint extends Constraint
{
    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
