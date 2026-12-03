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
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerBook;
use ApiPlatform\Tests\Fixtures\TestBundle\State\EagerLoadingStateOptions\EagerBookProvider;

#[ApiResource(
    operations: [new GetCollection(uriTemplate: '/eager_provider_books', paginationItemsPerPage: 6)],
    provider: EagerBookProvider::class,
    stateOptions: new Options(entityClass: EagerBook::class),
)]
final readonly class EagerProviderBook
{
    /**
     * @param list<EagerReviewOutput> $reviews
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $title,
        #[ApiProperty(readableLink: true)]
        public EagerAuthorSummary $author,
        #[ApiProperty(readableLink: true)]
        public array $reviews,
    ) {
    }
}
