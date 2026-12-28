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

namespace ApiPlatform\Tests\Fixtures\TestBundle\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\UuidIriRelation\Bar;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ApiResource(operations: [new GetCollection()])]
#[ORM\Entity]
class BatchFetchUuidOwner
{
    #[ORM\Id]
    #[ORM\Column(type: 'symfony_uuid', unique: true)]
    public Uuid $id;

    /** @var Collection<int, Bar> */
    #[ORM\ManyToMany(targetEntity: Bar::class)]
    #[ORM\JoinTable(name: 'batch_fetch_uuid_owner_bar')]
    #[ApiProperty(fetchMode: 'batch', readableLink: true)]
    public Collection $bars;

    #[ORM\ManyToOne(targetEntity: Bar::class)]
    #[ApiProperty(fetchMode: 'batch', readableLink: true)]
    public ?Bar $mainBar = null;

    #[ORM\ManyToOne(targetEntity: BatchFetchComposite::class)]
    #[ORM\JoinColumn(name: 'composite_year', referencedColumnName: 'year')]
    #[ORM\JoinColumn(name: 'composite_number', referencedColumnName: 'number')]
    #[ApiProperty(fetchMode: 'batch', readableLink: true)]
    public ?BatchFetchComposite $composite = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->bars = new ArrayCollection();
    }
}
