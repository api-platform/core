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

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity]
class BatchFetchItem
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    #[Groups(['batch_fetch:read'])]
    public ?int $id = null;

    #[ORM\Column]
    #[Groups(['batch_fetch:read'])]
    public string $name = '';

    #[ORM\ManyToOne(targetEntity: BatchFetchOwner::class, inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false)]
    public ?BatchFetchOwner $owner = null;

    #[ORM\ManyToOne(targetEntity: BatchFetchPerson::class)]
    #[Groups(['batch_fetch:read'])]
    public ?BatchFetchPerson $person = null;
}
