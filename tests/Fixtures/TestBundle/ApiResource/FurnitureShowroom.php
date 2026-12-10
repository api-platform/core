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

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Tests\Fixtures\TestBundle\Model\Chair;
use ApiPlatform\Tests\Fixtures\TestBundle\Model\Table;

#[Get(uriTemplate: '/furniture_showrooms/{id}', provider: [self::class, 'provide'])]
#[Post(uriTemplate: '/furniture_showrooms', processor: [self::class, 'process'])]
class FurnitureShowroom
{
    public ?int $id = null;

    public Chair $chair;

    /** @var Chair[] */
    public array $chairs = [];

    public ?Cushion $cushion = null;

    #[ApiProperty(genId: true)]
    public ?Chair $labelledChair = null;

    #[ApiProperty(readableLink: true, genId: false)]
    public ?Table $featuredTable = null;

    #[ApiProperty(readableLink: false)]
    public ?Chair $unlinkedChair = null;

    public static function provide(Operation $operation, array $uriVariables = [], array $context = []): self
    {
        $showroom = new self();
        $showroom->id = 1;
        $showroom->chair = new Chair('c1', 'alice');
        $showroom->chairs = [new Chair('c2', 'bob'), new Chair('c3', 'carol')];
        $showroom->cushion = new Cushion();
        $showroom->cushion->fabric = 'velvet';
        $showroom->cushion->table = new Table('t1', 'erin');
        $showroom->cushion->displayTable = new Table('t2', 'frank');
        $showroom->labelledChair = new Chair('c4', 'gina');
        $showroom->featuredTable = new Table('t3', 'hugo');
        $showroom->unlinkedChair = new Chair('c5', 'ivan');

        return $showroom;
    }

    public static function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): self
    {
        $data->id ??= 2;

        return $data;
    }
}
