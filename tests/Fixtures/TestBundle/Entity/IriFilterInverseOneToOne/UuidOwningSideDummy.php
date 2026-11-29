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

namespace ApiPlatform\Tests\Fixtures\TestBundle\Entity\IriFilterInverseOneToOne;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'iri_filter_uuid_owning_side_dummy')]
#[ApiResource(
    shortName: 'IriFilterUuidOwningSideDummy',
    operations: [new Get()]
)]
class UuidOwningSideDummy
{
    #[ORM\Id]
    #[ORM\Column(type: 'symfony_uuid', unique: true)]
    public Uuid $id;

    #[ORM\OneToOne(targetEntity: FilteredDummy::class, inversedBy: 'uuidOwningSideDummy')]
    #[ORM\JoinColumn(nullable: false)]
    public ?FilteredDummy $filteredDummy = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }
}
