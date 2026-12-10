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
use ApiPlatform\Tests\Fixtures\TestBundle\Model\ArmChair;

#[Get(uriTemplate: '/arm_chair_showrooms/{id}', provider: [self::class, 'provide'])]
class ArmChairShowroom
{
    public ?int $id = null;

    public ?ArmChair $armChair = null;

    public static function provide(Operation $operation, array $uriVariables = [], array $context = []): self
    {
        $showroom = new self();
        $showroom->id = 1;
        $showroom->armChair = new ArmChair('c6', 'judy');

        return $showroom;
    }
}
