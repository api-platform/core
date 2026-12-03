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

namespace ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions;

use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerMappedAuthor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\ObjectMapper\Transform\MapCollection;

#[ORM\Entity]
#[Map(target: EagerMappedAuthor::class)]
class EagerAuthor
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public string $name = '';

    #[ORM\ManyToOne(targetEntity: EagerCountry::class)]
    public ?EagerCountry $country = null;

    /** @var Collection<int, EagerAward> */
    #[ORM\OneToMany(targetEntity: EagerAward::class, mappedBy: 'author')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Map(transform: new MapCollection())]
    public Collection $awards;

    public function __construct()
    {
        $this->awards = new ArrayCollection();
    }
}
