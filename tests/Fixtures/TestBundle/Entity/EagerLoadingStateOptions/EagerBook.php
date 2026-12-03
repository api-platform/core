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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class EagerBook
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public string $title = '';

    #[ORM\ManyToOne(targetEntity: EagerAuthor::class)]
    public ?EagerAuthor $author = null;

    /** @var Collection<int, EagerReview> */
    #[ORM\OneToMany(targetEntity: EagerReview::class, mappedBy: 'book')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    public Collection $reviews;

    public function __construct()
    {
        $this->reviews = new ArrayCollection();
    }
}
