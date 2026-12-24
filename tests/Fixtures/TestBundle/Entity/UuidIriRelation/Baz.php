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

namespace ApiPlatform\Tests\Fixtures\TestBundle\Entity\UuidIriRelation;

use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity()]
#[ApiResource(
    shortName: 'UuidIriRelationBaz',
    operations: [
        new GetCollection(
            uriTemplate: '/uuid_iri_relation/baz',
            parameters: ['bars' => new QueryParameter(filter: new IriFilter())],
        ),
    ],
)]
#[ORM\Table(name: 'uuid_iri_relation_baz')]
class Baz
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    /** @var Collection<int, Bar> */
    #[ORM\ManyToMany(targetEntity: Bar::class)]
    #[ORM\JoinTable(name: 'uuid_iri_relation_baz_bar')]
    public Collection $bars;

    public function __construct(
        #[ORM\Column]
        public string $name,
    ) {
        $this->bars = new ArrayCollection();
    }
}
