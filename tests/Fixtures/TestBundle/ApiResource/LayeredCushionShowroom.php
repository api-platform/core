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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;

#[Get(uriTemplate: '/layered_cushion_showrooms/{id}', provider: [self::class, 'provide'])]
class LayeredCushionShowroom
{
    public ?int $id = null;

    public ?CushionLayer $cushion = null;

    public static function provide(Operation $operation, array $uriVariables = [], array $context = []): ?self
    {
        return null;
    }
}
