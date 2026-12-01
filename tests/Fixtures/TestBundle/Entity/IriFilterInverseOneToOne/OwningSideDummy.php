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

#[ORM\Entity]
#[ORM\Table(name: 'iri_filter_owning_side_dummy')]
#[ApiResource(
    shortName: 'IriFilterOwningSideDummy',
    operations: [new Get()]
)]
class OwningSideDummy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    public ?int $id = null;

    #[ORM\OneToOne(targetEntity: FilteredDummy::class, inversedBy: 'owningSideDummy')]
    #[ORM\JoinColumn(nullable: false)]
    public ?FilteredDummy $filteredDummy = null;
}
