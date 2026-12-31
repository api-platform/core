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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\LinkSecurityOrder;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;

#[Get(
    uriTemplate: '/link_security_order_projects/{id}',
    uriVariables: ['id'],
    provider: [self::class, 'provide'],
)]
final class Project
{
    public function __construct(
        public string $id,
        public bool $accessible,
    ) {
    }

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        return new self($uriVariables['id'], 'accessible' === $uriVariables['id']);
    }
}
