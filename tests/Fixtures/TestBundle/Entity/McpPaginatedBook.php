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

namespace ApiPlatform\Tests\Fixtures\TestBundle\Entity;

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\State\CollectionProvider;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\McpToolCollection;
use ApiPlatform\Metadata\Parameters;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Tests\Fixtures\TestBundle\Dto\McpBookFilterDto;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(operations: [], mcp: [
    'list_paginated_books' => new McpToolCollection(
        input: McpBookFilterDto::class,
        provider: CollectionProvider::class,
        paginationItemsPerPage: 2,
        parameters: new Parameters([
            'status' => new QueryParameter(filter: new ExactFilter()),
            'isbn' => new QueryParameter(filter: new ExactFilter()),
        ]),
        structuredContent: true,
    ),
])]
#[ORM\Entity]
class McpPaginatedBook
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column] public string $title,
        #[ORM\Column] public string $isbn,
        #[ORM\Column] public string $status,
    ) {
    }
}
