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
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    shortName: 'ManyToManyInverseLinkStore',
    operations: [
        new Get(uriTemplate: '/many_to_many_inverse_link_stores/{code}'),
        new GetCollection(
            uriTemplate: '/many_to_many_inverse_link_books/{isbn}/stores',
            uriVariables: ['isbn' => new Link(fromClass: Book::class, fromProperty: 'stores')],
        ),
    ],
)]
#[ORM\Entity]
#[ORM\Table(name: 'many_to_many_inverse_link_store')]
class Store
{
    #[ORM\Id]
    #[ORM\Column(length: 30)]
    public string $code;

    /**
     * @var Collection<int, Book>
     */
    #[ORM\ManyToMany(targetEntity: Book::class, inversedBy: 'stores')]
    #[ORM\JoinTable(name: 'many_to_many_inverse_link_store_book')]
    #[ORM\JoinColumn(referencedColumnName: 'code')]
    #[ORM\InverseJoinColumn(referencedColumnName: 'isbn')]
    public Collection $books;

    public function __construct(string $code)
    {
        $this->code = $code;
        $this->books = new ArrayCollection();
    }
}
