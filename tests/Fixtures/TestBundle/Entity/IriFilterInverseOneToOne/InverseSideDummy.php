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

use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'iri_filter_inverse_side_dummy')]
#[ApiResource(
    shortName: 'IriFilterInverseSideDummy',
    operations: [
        new Get(),
        new GetCollection(
            parameters: [
                'filteredDummy.owningSideDummy' => new QueryParameter(filter: new IriFilter(), property: 'filteredDummy.owningSideDummy'),
                'filteredDummy.uuidOwningSideDummy' => new QueryParameter(filter: new IriFilter(), property: 'filteredDummy.uuidOwningSideDummy'),
            ]
        ),
    ]
)]
class InverseSideDummy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    public ?int $id = null;

    #[ORM\Column]
    public string $name = '';

    #[ORM\OneToOne(targetEntity: FilteredDummy::class, mappedBy: 'inverseSideDummy')]
    public ?FilteredDummy $filteredDummy = null;
}
