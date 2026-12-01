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

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\State\ParameterProvider\IriConverterParameterProvider;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'iri_filter_filtered_dummy')]
#[ApiResource(
    shortName: 'IriFilterFilteredDummy',
    operations: [
        new Get(),
        new GetCollection(
            paginationEnabled: false,
            parameters: [
                'name' => new QueryParameter(filter: new ExactFilter()),
                'owningSideDummy' => new QueryParameter(filter: new IriFilter(), property: 'owningSideDummy'),
                'uuidOwningSideDummy' => new QueryParameter(filter: new IriFilter(), property: 'uuidOwningSideDummy'),
                'orOwningSideDummy' => new QueryParameter(filter: new OrFilter(new IriFilter()), property: 'owningSideDummy', provider: IriConverterParameterProvider::class),
            ]
        ),
    ]
)]
class FilteredDummy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    public ?int $id = null;

    #[ORM\Column]
    public string $name = '';

    #[ORM\OneToOne(targetEntity: OwningSideDummy::class, mappedBy: 'filteredDummy')]
    public ?OwningSideDummy $owningSideDummy = null;

    #[ORM\OneToOne(targetEntity: UuidOwningSideDummy::class, mappedBy: 'filteredDummy')]
    public ?UuidOwningSideDummy $uuidOwningSideDummy = null;

    #[ORM\OneToOne(targetEntity: InverseSideDummy::class, inversedBy: 'filteredDummy')]
    public ?InverseSideDummy $inverseSideDummy = null;
}
