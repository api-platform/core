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
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerAuthor;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerBook;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerReview;
use Symfony\Component\ObjectMapper\Attribute\Map;

#[ApiResource(
    operations: [new GetCollection(uriTemplate: '/eager_transformed_books', paginationItemsPerPage: 6)],
    stateOptions: new Options(entityClass: EagerBook::class),
)]
#[Map(source: EagerBook::class)]
class EagerTransformedBook
{
    public int $id;

    public string $title;

    #[Map(transform: [self::class, 'mapAuthor'])]
    public EagerAuthorOutput $author;

    /** @var list<EagerReviewOutput> */
    #[Map(transform: [self::class, 'mapReviews'])]
    public array $reviews = [];

    public static function mapAuthor(EagerAuthor $author): EagerAuthorOutput
    {
        return new EagerAuthorOutput(
            $author->name,
            new EagerCountryOutput($author->country->name),
            array_map(static fn ($award): EagerAwardOutput => new EagerAwardOutput($award->name), $author->awards->getValues()),
        );
    }

    /**
     * @param iterable<EagerReview> $reviews
     *
     * @return list<EagerReviewOutput>
     */
    public static function mapReviews(iterable $reviews): array
    {
        $outputs = [];
        foreach ($reviews as $review) {
            $outputs[] = new EagerReviewOutput($review->rating);
        }

        return $outputs;
    }
}
