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
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    shortName: 'ManyToManyInverseLinkAuthor',
    operations: [
        new Get(uriTemplate: '/many_to_many_inverse_link_authors/{id}'),
        new GetCollection(
            uriTemplate: '/many_to_many_inverse_link_stores/{code}/books/{isbn}/authors',
            uriVariables: [
                'code' => new Link(fromClass: Store::class, fromProperty: 'books', toClass: Book::class),
                'isbn' => new Link(fromClass: Book::class, fromProperty: 'authors'),
            ],
        ),
    ],
)]
#[ORM\Entity]
#[ORM\Table(name: 'many_to_many_inverse_link_author')]
class Author
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    public function __construct(int $id)
    {
        $this->id = $id;
    }
}
