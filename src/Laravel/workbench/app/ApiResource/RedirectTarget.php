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

namespace Workbench\App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;

#[ApiResource(
    operations: [new Get(uriTemplate: '/redirect_targets/{id}')],
    provider: [self::class, 'provide'],
)]
#[ApiResource(
    operations: [
        new Get(uriTemplate: '/redirect_targets_301/{id}', status: 301),
        new Get(uriTemplate: '/redirect_targets_302/{id}', status: 302),
        new Get(uriTemplate: '/redirect_targets_307/{id}', status: 307),
        new Get(uriTemplate: '/redirect_targets_308/{id}', status: 308),
    ],
    provider: [self::class, 'provide'],
)]
class RedirectTarget
{
    public int $id;

    /**
     * @param array<string, mixed> $uriVariables
     */
    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        $target = new self();
        $target->id = (int) $uriVariables['id'];

        return $target;
    }
}
