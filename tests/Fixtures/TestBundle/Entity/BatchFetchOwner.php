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

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    operations: [
        new GetCollection(parameters: ['items.name' => new QueryParameter(filter: new ExactFilter(), property: 'items.name')]),
        new Get(),
    ],
    normalizationContext: ['groups' => ['batch_fetch:read']],
)]
#[ORM\Entity]
class BatchFetchOwner
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    #[Groups(['batch_fetch:read'])]
    public ?int $id = null;

    /** @var Collection<int, BatchFetchItem> */
    #[ORM\OneToMany(targetEntity: BatchFetchItem::class, mappedBy: 'owner', fetch: 'LAZY')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    #[ApiProperty(fetchMode: 'batch')]
    #[Groups(['batch_fetch:read'])]
    public Collection $items;

    #[ORM\ManyToOne(targetEntity: BatchFetchManager::class, fetch: 'LAZY')]
    #[ApiProperty(fetchMode: 'batch', readableLink: true)]
    #[Groups(['batch_fetch:read'])]
    public ?BatchFetchManager $manager = null;

    #[ORM\ManyToOne(targetEntity: BatchFetchReviewer::class, fetch: 'LAZY')]
    #[ApiProperty(fetchMode: 'batch', readableLink: false)]
    #[Groups(['batch_fetch:read'])]
    public ?BatchFetchReviewer $reviewer = null;

    #[ORM\ManyToOne(targetEntity: BatchFetchPerson::class, fetch: 'LAZY')]
    #[ApiProperty(fetchMode: 'batch', readableLink: true)]
    #[Groups(['batch_fetch:read'])]
    public ?BatchFetchPerson $lead = null;

    public function __construct()
    {
        $this->items = new ArrayCollection();
    }
}
