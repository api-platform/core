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
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;

#[ApiResource(operations: [
    new Get(uriTemplate: '/view_shelves/{id}{._format}', provider: [self::class, 'provide']),
    new Post(uriTemplate: '/view_shelves{._format}', itemUriTemplate: '/view_shelves/{id}{._format}', deserialize: false, processor: [self::class, 'process']),
])]
final class ViewShelf
{
    /**
     * @param list<ViewShelfBook> $books
     */
    public function __construct(public int $id, public array $books)
    {
    }

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        return new self((int) $uriVariables['id'], [new ViewShelfBook(7, 'Dune')]);
    }

    public static function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): self
    {
        return new self(1, [new ViewShelfBook(7, 'Dune')]);
    }
}
