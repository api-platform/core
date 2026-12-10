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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\View;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;

#[ApiResource(operations: [
    new Get(uriTemplate: '/view_authors/{id}{._format}', provider: [self::class, 'provide']),
    new GetCollection(uriTemplate: '/view_author_book_cards{._format}', itemUriTemplate: '/view_books/{id}{._format}', output: ViewBookCard::class, provider: [self::class, 'provideBookCards']),
])]
final class ViewAuthor
{
    public int $id;
    public string $name;

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        $author = new self();
        $author->id = (int) $uriVariables['id'];
        $author->name = 'Frank Herbert';

        return $author;
    }

    /**
     * @return list<ViewBookCard>
     */
    public static function provideBookCards(Operation $operation, array $uriVariables = []): array
    {
        $card = new ViewBookCard();
        $card->id = 1;
        $card->cardTitle = 'Dune';

        return [$card];
    }
}
