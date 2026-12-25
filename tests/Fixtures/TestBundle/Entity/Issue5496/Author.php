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

namespace ApiPlatform\Tests\Fixtures\TestBundle\Entity\Issue5496;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    shortName: 'Issue5496Author',
    operations: [
        new Get(uriTemplate: '/issue5496_authors/{id}'),
        new GetCollection(
            uriTemplate: '/issue5496_stores/{code}/books/{isbn}/authors',
            uriVariables: [
                'code' => new Link(fromClass: Store::class, fromProperty: 'books', toClass: Book::class),
                'isbn' => new Link(fromClass: Book::class, fromProperty: 'authors'),
            ],
        ),
    ],
)]
#[ORM\Entity]
#[ORM\Table(name: 'issue5496_author')]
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
