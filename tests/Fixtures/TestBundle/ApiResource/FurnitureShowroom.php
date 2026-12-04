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
use ApiPlatform\Metadata\Post;
use ApiPlatform\Tests\Fixtures\TestBundle\Model\Chair;

#[Get(uriTemplate: '/furniture_showrooms/{id}', provider: [self::class, 'provide'])]
#[Post(uriTemplate: '/furniture_showrooms', processor: [self::class, 'process'])]
class FurnitureShowroom
{
    public int $id;

    public Chair $chair;

    /** @var Chair[] */
    public array $chairs = [];

    public static function provide(Operation $operation, array $uriVariables = [], array $context = []): self
    {
        $showroom = new self();
        $showroom->id = 1;
        $showroom->chair = new Chair('c1', 'alice');
        $showroom->chairs = [new Chair('c2', 'bob'), new Chair('c3', 'carol')];

        return $showroom;
    }

    public static function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): self
    {
        return $data;
    }
}
