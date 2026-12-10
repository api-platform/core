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
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerBook;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\ObjectMapper\Transform\MapCollection;

#[ApiResource(
    operations: [new GetCollection(uriTemplate: '/eager_books_with_review_iris', paginationItemsPerPage: 6)],
    stateOptions: new Options(entityClass: EagerBook::class),
)]
#[Map(source: EagerBook::class)]
class EagerBookWithReviewIris
{
    public int $id;
    public string $title;

    /** @var list<EagerReviewResource> */
    #[Map(transform: new MapCollection(targetClass: EagerReviewResource::class))]
    public array $reviews = [];
}
