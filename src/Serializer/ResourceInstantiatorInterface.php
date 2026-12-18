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

namespace ApiPlatform\Serializer;

use ApiPlatform\Metadata\ResourceAwareInterface;

/**
 * Creates the record used to denormalize a resource identified by a name instead of a PHP class.
 *
 * @experimental
 */
interface ResourceInstantiatorInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function instantiate(string $resource, array $context = []): ResourceAwareInterface;
}
