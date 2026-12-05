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

use ApiPlatform\Metadata\HttpOperation;

/**
 * @internal
 */
final readonly class ResolvedPotentialAction
{
    /**
     * @param array<string, mixed>|bool|string $potentialAction
     */
    public function __construct(
        public HttpOperation $operation,
        public bool|string|array $potentialAction,
        public ?string $inputClass,
        public string $url,
        public bool $granted = true,
    ) {
    }
}
