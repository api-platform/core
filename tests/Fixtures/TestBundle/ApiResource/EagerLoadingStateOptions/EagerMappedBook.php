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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions;

use ApiPlatform\Doctrine\Orm\State\Options;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerBook;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\ObjectMapper\Transform\MapCollection;

#[ApiResource(
    operations: [
        new GetCollection(uriTemplate: '/eager_mapped_books', paginationItemsPerPage: 6),
        new Get(uriTemplate: '/eager_mapped_books/{id}'),
    ],
    stateOptions: new Options(entityClass: EagerBook::class),
)]
#[Map(source: EagerBook::class)]
class EagerMappedBook
{
    public int $id;

    public string $title;

    #[Map(source: 'author')]
    public EagerMappedAuthor $writer;

    /** @var list<EagerMappedReview> */
    #[Map(source: 'reviews', transform: MapCollection::class)]
    public array $comments = [];
}
