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

namespace ApiPlatform\Tests\Fixtures\TestBundle\Entity\ManyToManyInverseLink;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    shortName: 'ManyToManyInverseLinkBook',
    operations: [new Get(uriTemplate: '/many_to_many_inverse_link_books/{isbn}')],
)]
#[ORM\Entity]
#[ORM\Table(name: 'many_to_many_inverse_link_book')]
class Book
{
    #[ORM\Id]
    #[ORM\Column]
    public int $isbn;

    /**
     * @var Collection<int, Store>
     */
    #[ORM\ManyToMany(targetEntity: Store::class, mappedBy: 'books')]
    public Collection $stores;

    /**
     * @var Collection<int, Author>
     */
    #[ORM\ManyToMany(targetEntity: Author::class)]
    #[ORM\JoinTable(name: 'many_to_many_inverse_link_book_author')]
    #[ORM\JoinColumn(referencedColumnName: 'isbn')]
    public Collection $authors;

    public function __construct(int $isbn)
    {
        $this->isbn = $isbn;
        $this->stores = new ArrayCollection();
        $this->authors = new ArrayCollection();
    }
}
