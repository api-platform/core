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

namespace Workbench\App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;

#[ApiResource(operations: [
    new Get(uriTemplate: '/view_books/{id}', provider: [self::class, 'provide']),
    new Get(uriTemplate: '/view_books/{id}/summary', canonicalUriTemplate: '/view_books/{id}', output: ViewBookSummary::class, provider: [self::class, 'provideSummary']),
])]
class ViewBook
{
    public int $id;
    public string $title;

    /**
     * @param array<string, mixed> $uriVariables
     */
    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        $book = new self();
        $book->id = (int) $uriVariables['id'];
        $book->title = 'Dune';

        return $book;
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    public static function provideSummary(Operation $operation, array $uriVariables = []): ViewBookSummary
    {
        $summary = new ViewBookSummary();
        $summary->id = (int) $uriVariables['id'];
        $summary->title = 'Dune';

        return $summary;
    }
}
