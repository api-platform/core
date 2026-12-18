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

/**
 * @internal
 */
final readonly class DenormalizationTarget
{
    public function __construct(
        public string $class,
        public string $resourceClass,
        public ?object $objectToPopulate,
        public mixed $data,
        public array $context,
    ) {
    }
}
