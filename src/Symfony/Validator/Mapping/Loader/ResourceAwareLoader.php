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

namespace ApiPlatform\Symfony\Validator\Mapping\Loader;

use ApiPlatform\Metadata\ResourceAwareInterface;
use ApiPlatform\Symfony\Validator\Constraints\ResourceConstraint;
use Symfony\Component\Validator\Mapping\ClassMetadata;
use Symfony\Component\Validator\Mapping\Loader\LoaderInterface;

/**
 * @experimental
 */
final class ResourceAwareLoader implements LoaderInterface
{
    public function loadClassMetadata(ClassMetadata $metadata): bool
    {
        if (ResourceAwareInterface::class !== $metadata->getClassName()) {
            return false;
        }

        $metadata->addConstraint(new ResourceConstraint());

        return true;
    }
}
