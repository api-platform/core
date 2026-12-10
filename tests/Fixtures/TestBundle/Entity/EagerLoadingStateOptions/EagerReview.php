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

use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerMappedReview;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\ObjectMapper\Attribute\Map;

#[ORM\Entity]
#[Map(target: EagerMappedReview::class)]
class EagerReview
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public int $rating = 0;

    #[ORM\ManyToOne(targetEntity: EagerBook::class, inversedBy: 'reviews')]
    #[Map(if: false)]
    public ?EagerBook $book = null;
}
